<?php

declare(strict_types=1);

namespace Support;

/* A failure a screen tells its reader of, by its cause, which that screen words. The message is the log's. */
abstract class Failed extends \RuntimeException
{
  final public function __construct(public readonly Cause $cause)
  {
    parent::__construct($cause->said());
  }

  public static function because(Fault $fault, string $detail = ''): static
  {
    return new static(new Cause($fault, $detail));
  }
}
