<?php

declare(strict_types=1);

namespace Support;

/* The pixels a video states, as `getimagesize` says a picture's, so a page keeps the
   video's room before it loads. Read from the container, since a webspace has no tool
   to ask: an MP4's from its video track's header, turned where the track is, as a
   phone held upright records; a WebM's from its video track; an MPEG's from its first
   sequence header; an Ogg's from Theora's. A file that states none, or lies about a
   length, states nothing and is taken all the same. Each read is a few bytes at an
   offset the file names, and the boxes looked at on one level are counted, so no
   upload buys more work than its own size in headers. */
final readonly class VideoSize
{
  private const MOST = 10_000;
  /* The boxes of one type kept on a level, since each is walked on the next: a crafted file names thousands. */
  private const FEW = 8;
  private const LEAD = 262_144;
  /* The most an MP4 can state: a WebM or an Ogg stating more states nothing, as one lying about a length. */
  private const WIDEST = 65_535;
  /* A WebM's way to its video track: Segment, Tracks, TrackEntry, Video, and in it PixelWidth and PixelHeight. */
  private const VIDEO = ["\x18\x53\x80\x67", "\x16\x54\xAE\x6B", "\xAE", "\xE0"];
  private const WIDTH = "\xB0";
  private const HEIGHT = "\xBA";

  /** @return array<string, int> `width` and `height`, none where the file states none */
  public function of(string $path, string $mime): array
  {
    if (!str_starts_with($mime, 'video/')) {
      return [];
    }
    $file = new \SplFileObject($path, 'rb');
    [$width, $height] = match ($mime) {
      'video/mp4' => $this->mp4($file),
      'video/webm' => $this->webm($file),
      'video/mpeg' => $this->mpeg($file),
      'video/ogg' => $this->ogg($file),
      default => [0, 0],
    };

    $stated = $width > 0 && $height > 0 && max($width, $height) <= self::WIDEST;

    return $stated ? ['width' => $width, 'height' => $height] : [];
  }

  /** The first track whose handler is video, since a subtitle track states a size too.
      @return array{int, int} */
  private function mp4(\SplFileObject $file): array
  {
    $boxes = fn (string $type, array $within): array => $this->boxes($file, $type, $within);
    foreach ($this->found($boxes, ['moov', 'trak'], [0, $file->getSize()]) as $track) {
      $handler = $this->found($boxes, ['mdia', 'hdlr'], $track)[0] ?? [0, 0];
      $head = $this->found($boxes, ['tkhd'], $track)[0] ?? [0, 0];
      if ($this->bytes($file, $handler[0] + 8, 4) === 'vide') {
        return $this->tracked($this->bytes($file, $head[1] - 44, 44));
      }
    }

    return [0, 0];
  }

  /** A track header ends in its matrix, nine numbers, and its width and height as 16.16. A matrix
      whose first and fifth are zero is a quarter turn, which shows the height as the width.
      @return array{int, int} */
  private function tracked(string $end): array
  {
    $read = strlen($end) === 44 ? unpack('N9turn/Nwidth/Nheight', $end) : false;
    if ($read === false) {
      return [0, 0];
    }
    $width = $read['width'] >> 16;
    $height = $read['height'] >> 16;

    return $read['turn1'] === 0 && $read['turn5'] === 0 ? [$height, $width] : [$width, $height];
  }

  /** @return array{int, int} */
  private function webm(\SplFileObject $file): array
  {
    $elements = fn (string $id, array $within): array => $this->elements($file, $id, $within);
    $video = $this->found($elements, self::VIDEO, [0, $file->getSize()])[0] ?? [0, 0];
    $sizes = [];
    foreach ([self::WIDTH, self::HEIGHT] as $id) {
      [$from, $to] = $elements($id, $video)[0] ?? [0, 0];
      $sizes[] = $to - $from >= 1 && $to - $from <= 4 ? self::number($this->bytes($file, $from, $to - $from)) : 0;
    }

    return [$sizes[0], $sizes[1]];
  }

  /** Twelve bits of width and twelve of height follow the sequence header's start code.
      @return array{int, int} */
  private function mpeg(\SplFileObject $file): array
  {
    $lead = $this->bytes($file, 0, self::LEAD);
    $at = strpos($lead, "\x00\x00\x01\xB3");
    $both = $at === false ? 0 : self::number(substr($lead, $at + 4, 3));

    return [$both >> 12, $both & 0xFFF];
  }

  /** Theora's first header: its name, three bytes of version, the frame in macroblocks, then the
      picture's width and height in three bytes each.
      @return array{int, int} */
  private function ogg(\SplFileObject $file): array
  {
    $lead = $this->bytes($file, 0, self::LEAD);
    $at = strpos($lead, "\x80theora");
    $sizes = $at === false ? '' : substr($lead, $at + 14, 6);

    return strlen($sizes) === 6 ? [self::number(substr($sizes, 0, 3)), self::number(substr($sizes, 3))] : [0, 0];
  }

  /** Every range a path of nested types leads to, outermost first, read a level at a time.
      @param \Closure(string, array{int, int}): list<array{int, int}> $level one level's ranges of a type
      @param list<string> $path
      @param array{int, int} $within
      @return list<array{int, int}> */
  private function found(\Closure $level, array $path, array $within): array
  {
    $ranges = [$within];
    foreach ($path as $type) {
      $nested = array_merge(...array_map(fn (array $range): array => $level($type, $range), $ranges));
      $ranges = array_slice($nested, 0, self::FEW);
    }

    return $ranges;
  }

  /** An MP4 level's boxes of one type, as where each one's content starts and ends. A box says its
      length in four bytes, in eight more where those say one, and to the end where they say none.
      @param array{int, int} $within
      @return list<array{int, int}> */
  private function boxes(\SplFileObject $file, string $type, array $within): array
  {
    [$at, $end] = $within;
    $found = [];
    for ($seen = 0; $seen < self::MOST && count($found) < self::FEW && $at + 8 <= $end; $seen++) {
      $head = $this->bytes($file, $at, 16);
      $said = self::number(substr($head, 0, 4));
      $long = $said === 1 && strlen($head) === 16;
      $length = $long ? self::number(substr($head, 9, 7)) : ($said === 0 ? $end - $at : $said);
      $start = $at + ($long ? 16 : 8);
      if ($at + $length < $start || $at + $length > $end || ($long && $head[8] !== "\0")) {
        break;
      }
      $found = substr($head, 4, 4) === $type ? [...$found, [$start, $at + $length]] : $found;
      $at += $length;
    }

    return $found;
  }

  /** A WebM level's elements of one id. An id and a length each say in their first byte's leading
      zeros how many bytes they take, and a length of all ones is unknown: the rest of what holds it.
      @param array{int, int} $within
      @return list<array{int, int}> */
  private function elements(\SplFileObject $file, string $id, array $within): array
  {
    [$at, $end] = $within;
    $found = [];
    for ($seen = 0; $seen < self::MOST && count($found) < self::FEW && $at < $end; $seen++) {
      $head = $this->bytes($file, $at, 12);
      $named = self::taking($head, 0);
      $sized = self::taking($head, $named);
      if ($named > 4 || $named + $sized > strlen($head)) {
        break;
      }
      $start = $at + $named + $sized;
      $length = self::number(substr($head, $named, $sized)) & (1 << 7 * $sized) - 1;
      $stop = $length === (1 << 7 * $sized) - 1 ? $end : $start + $length;
      if ($stop > $end) {
        break;
      }
      $found = substr($head, 0, $named) === $id ? [...$found, [$start, $stop]] : $found;
      $at = $stop;
    }

    return $found;
  }

  /* How many bytes the number starting here takes, nine where its first byte says none. */
  private static function taking(string $bytes, int $at): int
  {
    $first = ord($bytes[$at] ?? "\0");

    return $first === 0 ? 9 : 9 - strlen(decbin($first));
  }

  /* Up to seven bytes read as one number, the first the highest. */
  private static function number(string $bytes): int
  {
    return (int) hexdec(bin2hex($bytes));
  }

  private function bytes(\SplFileObject $file, int $at, int $length): string
  {
    if ($at < 0 || $length < 1 || $file->fseek($at) !== 0) {
      return '';
    }

    return (string) $file->fread($length);
  }
}
