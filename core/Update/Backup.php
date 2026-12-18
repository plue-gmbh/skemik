<?php

declare(strict_types=1);

namespace Update;

use Support\Cause;
use Support\Clock;
use Support\Fault;
use Support\Json;
use Support\JsonFailed;

/* Writes a snapshot of `holdings/` into `backups/{stamp}-{occasion}/holdings/`,
   the same shape as the original: the database through `vacuum into`, one
   settled file and never a copy of the live WAL, the media tree by hardlink
   where the filesystem allows it and by copy where not. Whether it fits is
   learnt by writing it, since the free space PHP reports is the disk's and not
   a host's quota: a write that fails leaves nothing behind. Written under a
   `.part` name and renamed, so a listing never shows one half written; what
   the ladder has passed leaves after a new one and never before. The daily
   run's report lives beside the snapshots and outside `holdings/`, so a
   restore does not bring an old one back, and the copy holds no `rate_limit`
   row, so an install restored or moved after a burst of logins does not refuse
   its owner's for the window that burst opened. */
final readonly class Backup
{
  public const FOLDER = 'backups';
  private const STAMP = 'Y-m-d\TH-i-s\Z';
  private const NAME = '/^(\d{4}-\d{2}-\d{2}T\d{2}-\d{2}-\d{2})Z-(daily|manual|restore|update)$/';
  private const REPORT = 'daily.json';
  private const LOCK = 'daily.lock';
  private const DOWNLOADS = 'download.lock';
  private const STALE_SECONDS = 3600;

  public function __construct(
    private string $data,
    private \PDO $db,
    private Clock $clock,
    public bool $daily,
    private Json $json = new Json(),
  ) {}

  public function folder(): string
  {
    return $this->data . '/' . self::FOLDER;
  }

  public function take(Occasion $occasion): Snapshot
  {
    /* As long as the database is large, and a limit met mid-copy meets no `catch`: what `sweep` clears. */
    function_exists('set_time_limit') && set_time_limit(0);
    $this->sweep();
    $at = $this->free($occasion);
    $name = $at->format(self::STAMP) . '-' . $occasion->value;
    $part = $this->folder() . '/' . $name . '.part';
    $folder = $this->folder() . '/' . $name;
    /* Outside the cleanup below, so a take racing this one for the second leaves the other's folder alone. */
    mkdir($part, 0700, true) || throw SnapshotFailed::because(Fault::Unwritten, $part);
    try {
      $this->copy($part . '/holdings');
      rename($part, $folder) || throw SnapshotFailed::because(Fault::Unwritten, $folder);
    } catch (\Throwable $failure) {
      $this->remove($part);
      throw $failure instanceof SnapshotFailed ? $failure
        : SnapshotFailed::because(Fault::Reported, $failure->getMessage());
    }
    $this->thin(new Ladder());

    return new Snapshot($name, $occasion, $at, $folder);
  }

  /** @return list<Snapshot> newest first */
  public function list(): array
  {
    $names = is_dir($this->folder()) ? scandir($this->folder(), SCANDIR_SORT_DESCENDING) ?: [] : [];

    return array_values(array_filter(array_map($this->snapshot(...), $names)));
  }

  public function named(string $name): ?Snapshot
  {
    $snapshot = $this->snapshot($name);

    return $snapshot !== null && is_dir($snapshot->path) ? $snapshot : null;
  }

  /* As `du` counts them: a hardlinked file counts in every snapshot holding it. */
  public function size(Snapshot $snapshot): int
  {
    $bytes = 0;
    foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($snapshot->path,
      \FilesystemIterator::SKIP_DOTS)) as $file) {
      $bytes += $file->getSize();
    }

    return $bytes;
  }

  /* Not while a snapshot is downloaded, since its box would be cut short: the next snapshot thins instead. */
  public function thin(Ladder $ladder): void
  {
    $lock = fopen($this->folder() . '/' . self::DOWNLOADS, 'c');
    if ($lock !== false && !flock($lock, LOCK_EX | LOCK_NB)) {
      fclose($lock);

      return;
    }
    foreach ($ladder->passed($this->list(), $this->clock->zone) as $snapshot) {
      $this->remove($snapshot->path);
    }
    $lock === false || fclose($lock);
  }

  /** Held by every download at once until its box has left. A thinning that held it first may have removed
      the snapshot asked for, so it is asked again once this is held.
      @return resource */
  public function downloading()
  {
    $lock = fopen($this->folder() . '/' . self::DOWNLOADS, 'c')
      ?: throw SnapshotFailed::because(Fault::Unwritten, $this->folder() . '/' . self::DOWNLOADS);
    flock($lock, LOCK_SH);

    return $lock;
  }

  /* One that cannot be read is none, so the day's run writes a whole one again: it is read while every answer
     is built, and a failure page on every address is no price for a lost line of the backups screen. */
  public function report(): ?DailyReport
  {
    $path = $this->folder() . '/' . self::REPORT;
    try {
      $read = is_file($path) ? $this->json->readFile($path) : [];
    } catch (JsonFailed) {
      return null;
    }

    return is_string($read['day'] ?? null) ? new DailyReport($read['day'],
      is_string($read['failed'] ?? null) ? Cause::read($read['failed']) : null, ($read['shrunk'] ?? false) === true)
      : null;
  }

  public function record(DailyReport $report): void
  {
    is_dir($this->folder()) || mkdir($this->folder(), 0700);
    try {
      $this->json->writeFile($this->folder() . '/' . self::REPORT, ['day' => $report->day,
        'failed' => $report->failed?->said(), 'shrunk' => $report->shrunk]);
    } catch (JsonFailed) {
      throw SnapshotFailed::because(Fault::Unwritten, $this->folder() . '/' . self::REPORT);
    }
  }

  /* Runs the work while holding the lock, or not at all while another request holds it. */
  public function locked(\Closure $work): bool
  {
    is_dir($this->folder()) || mkdir($this->folder(), 0700);
    $handle = fopen($this->folder() . '/' . self::LOCK, 'c');
    if ($handle === false || !flock($handle, LOCK_EX | LOCK_NB)) {
      return false;
    }
    try {
      $work();
    } finally {
      flock($handle, LOCK_UN);
      fclose($handle);
    }

    return true;
  }

  /* The media tree, each file linked to the original and copied where the
     filesystem refuses links: an upload is never changed in place, so a link is
     a copy that costs nothing. An install without an upload yet has no tree. */
  public function linkTree(string $from, string $to): void
  {
    mkdir($to, 0700, true) || throw SnapshotFailed::because(Fault::Unwritten, $to);
    foreach (is_dir($from) ? scandir($from) ?: [] : [] as $name) {
      $source = $from . '/' . $name;
      $target = $to . '/' . $name;
      if ($name === '.' || $name === '..') {
        continue;
      }
      if (is_dir($source)) {
        $this->linkTree($source, $target);
      } elseif (!$this->linked($source, $target) && !copy($source, $target)) {
        throw SnapshotFailed::because(Fault::Unwritten, $target);
      }
    }
  }

  public function remove(string $path): void
  {
    if (!is_dir($path)) {
      return;
    }
    $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
      \RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) {
      $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }
    rmdir($path);
  }

  /* A refused link is the filesystem's answer and not a warning for the host's log,
     and a host that disables the function has answered for every file. */
  private function linked(string $from, string $to): bool
  {
    if (!function_exists('link')) {
      return false;
    }
    set_error_handler(fn (): bool => true);
    try {
      return link($from, $to);
    } finally {
      restore_error_handler();
    }
  }

  private function copy(string $to): void
  {
    $this->linkTree($this->data . '/holdings/media', $to . '/media');
    $this->db->prepare('vacuum into ?')->execute([$to . '/data.sqlite']);
    $this->forgetRates($to . '/data.sqlite');
  }

  /* The folder of a take the host cut off, an hour on: a younger one may be a take running beside this one. */
  private function sweep(): void
  {
    $stale = $this->clock->now()->getTimestamp() - self::STALE_SECONDS;
    foreach (glob($this->folder() . '/*.part', GLOB_ONLYDIR) ?: [] as $left) {
      if ((int) filemtime($left) < $stale) {
        $this->remove($left);
      }
    }
  }

  /* The second it is taken in, or the next one no snapshot of the occasion holds:
     a name is to the second, and a double press, or an update's snapshot in the
     second of the one before it, would otherwise find its folder taken. */
  private function free(Occasion $occasion): \DateTimeImmutable
  {
    $now = $this->clock->now();
    $at = $now->setTime((int) $now->format('G'), (int) $now->format('i'), (int) $now->format('s'));
    $path = fn (\DateTimeImmutable $at): string => $this->folder() . '/' . $at->format(self::STAMP) . '-'
      . $occasion->value;
    while (file_exists($path($at)) || file_exists($path($at) . '.part')) {
      $at = $at->modify('+1 second');
    }

    return $at;
  }

  private function snapshot(string $name): ?Snapshot
  {
    if (preg_match(self::NAME, $name, $parts) !== 1) {
      return null;
    }
    $at = \DateTimeImmutable::createFromFormat('!Y-m-d\TH-i-s', $parts[1], new \DateTimeZone('UTC'));

    return $at === false ? null
      : new Snapshot($name, Occasion::from($parts[2]), $at, $this->folder() . '/' . $name);
  }

  /* Through a connection of its own, closed before the rename, so nothing beside the file stays. */
  private function forgetRates(string $database): void
  {
    $copy = new \PDO('sqlite:' . $database, options: [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
    $copy->exec('delete from rate_limit');
  }
}
