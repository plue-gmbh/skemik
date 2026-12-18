<?php

declare(strict_types=1);

namespace Http;

/* A body past what the host takes (`Request::bodyLimit`): `413`, rather than a
   `500` at PHP's memory limit. It carries the limit, so a colleague's screen can word it. */
final class BodyTooLarge extends \RuntimeException
{
  private function __construct(string $message, public readonly int $limit)
  {
    parent::__construct($message);
  }

  public static function past(int $limit): self
  {
    return new self(sprintf('the body is past the %d bytes this host takes', $limit), $limit);
  }
}
