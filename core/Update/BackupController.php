<?php

declare(strict_types=1);

namespace Update;

use Admin\ConfigFile;
use Admin\FeedPanel;
use Admin\Frame;
use Admin\Moments;
use Admin\Screen;
use Auth\Account;
use Auth\Authorizer;
use Auth\Capability;
use Auth\Session;
use Domain\Entity;
use Http\Csrf;
use Http\Request;
use Http\Response;
use Http\RouteNotFound;
use Support\Clock;
use Support\Template;
use Support\Words;
use Support\Zip;

/* `/settings/backups`, `runBackup`: the snapshots newest first, each with when
   it was taken, what for, its size and its path, since an operator whose next
   move is to fetch one over SFTP should not have to guess where it went;
   above them whether the daily ones run and what the last daily run left where
   it went wrong, and the switch for the daily ones, which is `config.php`'s,
   disabled where PHP may not write that. A snapshot taken here is thinned like a daily one, and the
   restore stands behind a dialog saying what one is. The download is the one
   copy off the server an install without SFTP has: a zip that unpacked into
   `backups/` is the snapshot again. From a gigabyte the screen says to use SFTP,
   since a zip the host cut short does not open, its index standing at its end.
   Here beside the two files it drives and not in `core/Admin`. */
final readonly class BackupController
{
  private const LARGE_BYTES = 1_000_000_000;

  public function __construct(
    private Authorizer $authorizer,
    private Backup $backup,
    private Restore $restore,
    private ConfigFile $config,
    private Frame $frame,
    private Session $session,
    private Csrf $csrf,
    private Moments $moments,
    private Clock $clock,
    private Template $template,
    private Words $words,
  ) {}

  public function show(Account $account, Entity $person, Request $request): Response
  {
    $this->authorizer->requireHuman(Capability::RunBackup);
    $main = $this->template->render('pages/backups', ['words' => $this->words, 'daily' => $this->backup->daily,
      'report' => $this->backup->report(), 'rows' => array_map($this->row(...), $this->backup->list()),
      'notice' => $this->session->take('backups'), 'refusal' => $this->session->take('backups-refused'),
      'switchable' => $this->config->writable(), 'csrf' => $this->csrf->token()]);

    return $this->frame->around($account, $person,
      new Screen($this->words->get('backups.title'), $main, FeedPanel::at($request, '/feed')));
  }

  public function take(Request $request): Response
  {
    $this->csrf->require($request);
    $this->authorizer->requireHuman(Capability::RunBackup);
    try {
      $taken = $this->backup->take(Occasion::Manual);
      $this->session->keep('backups', $this->words->get('backups.taken', ['name' => $taken->name]));
    } catch (SnapshotFailed $failure) {
      return $this->refused($this->words->get('backups.refused', ['reason' => $failure->cause->worded($this->words)]));
    }

    return Response::redirect('/settings/backups');
  }

  /* Read on the next request, which builds `Backup` from the file again. */
  public function daily(Request $request): Response
  {
    $this->csrf->require($request);
    $this->authorizer->requireHuman(Capability::RunBackup);
    $this->config->change(['daily_backups' => $request->form('daily') === 'on']);

    return Response::redirect('/settings/backups');
  }

  /* Under the lock the daily snapshot and the update hold, since either would
     read holdings swapped under it, and the daily take a failure for want of
     room. A refused restore left the install as it was and is said like a refused
     snapshot. The answer carries work after it that does nothing, so neither a
     check nor a daily snapshot runs on the handle this request opened: that is
     the displaced database. */
  public function restore(Account $account, Request $request, string $name): Response
  {
    $this->csrf->require($request);
    $this->authorizer->requireHuman(Capability::RunBackup);
    $snapshot = $this->backup->named($name) ?? throw RouteNotFound::for($request->method, $request->path);
    try {
      $notice = $this->backup->locked(fn () => $this->restore->put($snapshot, $account->id)) ? null
        : $this->words->get('backups.busy');
    } catch (SnapshotFailed $failure) {
      $notice = $this->words->get('backups.unrestored', ['reason' => $failure->cause->worded($this->words)]);
    }
    if ($notice !== null) {
      return $this->refused($notice);
    }
    $this->session->logOut();

    return Response::redirect('/login')->after(static function (): void {});
  }

  /* Under the snapshot's own name, and `media/` written even empty, since a restore wants the folder. */
  public function download(Request $request, string $name): Response
  {
    $this->csrf->require($request);
    $this->authorizer->requireHuman(Capability::RunBackup);
    $missing = RouteNotFound::for($request->method, $request->path);
    $snapshot = $this->backup->named($name) ?? throw $missing;
    $lock = $this->backup->downloading();
    is_dir($snapshot->path) || throw $missing;

    return Response::box('skemik-' . $snapshot->name, $this->clock->wall(),
      function (Zip $box) use ($snapshot, $lock): void {
        $box->add($snapshot->name . '/holdings/media/', '');
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($snapshot->path . '/holdings',
          \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
          $box->addFile($snapshot->name . substr($file->getPathname(), strlen($snapshot->path)),
            $file->getPathname());
        }
        $box->close();
        fclose($lock);
      });
  }

  private function refused(string $notice): Response
  {
    $this->session->keep('backups-refused', $notice);

    return Response::redirect('/settings/backups');
  }

  private function row(Snapshot $snapshot): SnapshotRow
  {
    $bytes = $this->backup->size($snapshot);

    return new SnapshotRow($snapshot, $this->moments->time($snapshot->at),
      $this->words->tenths($bytes / 1_000_000, 1), $bytes >= self::LARGE_BYTES);
  }
}
