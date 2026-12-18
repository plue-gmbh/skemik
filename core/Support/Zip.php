<?php

declare(strict_types=1);

namespace Support;

/* A zip archive written entry by entry into a stream, an answer's as it is sent, so a box of any size starts
   leaving at once and takes no room where the data lies. Stored and never compressed: a dump is photographs
   and video, which deflate would only warm the server for, and the format's few records are less than an
   extension *Requirements* would have to name. Nothing written is gone back to, so a file is read twice, for
   its checksum and for its bytes, and the directory, which grows with every entry, waits in a temporary
   stream PHP moves to disk. The ZIP64 fields are written only where a count or a size overflows the original
   ones, so a small box opens in every reader there is. Not readonly: a writer counts what it has written. */
final class Zip
{
  private const LIMIT = 0xFFFFFFFF;
  private const CHUNK = 1 << 20;
  private int $offset = 0;
  private int $count = 0;
  /** @var resource */
  private $out;
  /** @var resource */
  private $directory;

  /** @param resource $out */
  public function __construct($out, private readonly \DateTimeImmutable $at)
  {
    $this->out = $out;
    $this->directory = self::held();
  }

  /** What grows with the records of a box, held past PHP's memory until it is an entry.
      @return resource */
  public static function held()
  {
    return fopen('php://temp', 'w+b') ?: throw ZipFailed::because(Fault::Unwritten, 'php://temp');
  }

  /** Past two megabytes such a stream is a file, and a temporary folder that is full or gone takes
      less than it is handed, with a warning and no error.
      @param resource $held */
  public static function hold($held, string $bytes): void
  {
    fwrite($held, $bytes) === strlen($bytes) || throw ZipFailed::because(Fault::Unwritten, 'php://temp');
  }

  public function add(string $name, string $body): void
  {
    $this->entry($name, strlen($body), (int) hexdec(hash('crc32b', $body)));
    $this->write($body);
  }

  public function addFile(string $name, string $file): void
  {
    $in = fopen($file, 'rb') ?: throw ZipFailed::because(Fault::Unread, $file);
    $this->addStream($name, $in);
    fclose($in);
  }

  /** @param resource $in read from its start */
  public function addStream(string $name, $in): void
  {
    rewind($in);
    $sum = hash_init('crc32b');
    $size = hash_update_stream($sum, $in);
    $this->entry($name, $size, (int) hexdec(hash_final($sum)));
    rewind($in);
    for ($left = $size; $left > 0; $left -= strlen($chunk)) {
      $chunk = (string) fread($in, min($left, self::CHUNK));
      $chunk === '' && throw ZipFailed::because(Fault::Unread, $name);
      $this->write($chunk);
    }
  }

  /* What an entry takes in the box: its bytes and the name in its two headers. A ZIP64 extra past 4 GB is a few
     bytes more and left out, as is the directory's end. */
  public static function weight(string $name, int $size): int
  {
    return 76 + 2 * strlen($name) + $size;
  }

  public function close(): void
  {
    $start = $this->offset;
    rewind($this->directory);
    while (($chunk = (string) fread($this->directory, self::CHUNK)) !== '') {
      $this->write($chunk);
    }
    fclose($this->directory);
    $this->write($this->end($start, $this->offset - $start));
  }

  private function entry(string $name, int $size, int $sum): void
  {
    $listed = $this->listed($name, $size, $sum, $this->offset);
    self::hold($this->directory, $listed);
    $this->count++;
    $wide = $size >= self::LIMIT;
    $extra = $wide ? pack('vvPP', 1, 16, $size, $size) : '';
    $this->write(pack('VvvvvvVVVvv', 0x04034b50, $wide ? 45 : 20, 0x0800, 0, $this->time(), $this->date(), $sum,
      min($size, self::LIMIT), min($size, self::LIMIT), strlen($name), strlen($extra)) . $name . $extra);
  }

  /* One record of the central directory, the ZIP64 extra naming only the fields it stands in for. */
  private function listed(string $name, int $size, int $sum, int $offset): string
  {
    $wide = array_values(array_filter([$size, $size, $offset], fn (int $value): bool => $value >= self::LIMIT));
    $extra = $wide === [] ? '' : pack('vv', 1, 8 * count($wide)) . pack('P*', ...$wide);

    return pack('VvvvvvvVVVvvvvvVV', 0x02014b50, $wide === [] ? 20 : 45, $wide === [] ? 20 : 45, 0x0800, 0,
      $this->time(), $this->date(), $sum, min($size, self::LIMIT), min($size, self::LIMIT), strlen($name),
      strlen($extra), 0, 0, 0, 0, min($offset, self::LIMIT)) . $name . $extra;
  }

  private function end(int $start, int $size): string
  {
    $count = $this->count;
    $plain = pack('VvvvvVVv', 0x06054b50, 0, 0, min($count, 0xFFFF), min($count, 0xFFFF),
      min($size, self::LIMIT), min($start, self::LIMIT), 0);
    if ($count < 0xFFFF && $size < self::LIMIT && $start < self::LIMIT) {
      return $plain;
    }

    return pack('VPvvVVPPPP', 0x06064b50, 44, 45, 45, 0, 0, $count, $count, $size, $start)
      . pack('VVPV', 0x07064b50, 0, $start + $size, 1) . $plain;
  }

  private function time(): int
  {
    return ((int) $this->at->format('G') << 11) | ((int) $this->at->format('i') << 5)
      | ((int) $this->at->format('s') >> 1);
  }

  private function date(): int
  {
    return (((int) $this->at->format('Y') - 1980) << 9) | ((int) $this->at->format('n') << 5)
      | (int) $this->at->format('j');
  }

  private function write(string $bytes): void
  {
    if (fwrite($this->out, $bytes) !== strlen($bytes)) {
      throw ZipFailed::because(Fault::Unwritten, 'the box');
    }
    $this->offset += strlen($bytes);
  }
}
