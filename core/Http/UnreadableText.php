<?php

declare(strict_types=1);

namespace Http;

/* A request carrying text that is not UTF-8 or holds a NUL byte: `400`, the
   part named, before any route is asked, and the body when a route reads it. It
   carries the part, so a colleague's screen can word it. */
final class UnreadableText extends \RuntimeException
{
  private function __construct(string $message, public readonly RequestPart $part)
  {
    parent::__construct($message);
  }

  public static function in(RequestPart $part): self
  {
    return new self(sprintf('the %s is not UTF-8 text or holds a NUL byte', str_replace('_', ' ', $part->value)),
      $part);
  }
}
