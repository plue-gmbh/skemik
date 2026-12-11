<?php

declare(strict_types=1);

namespace Ingest;

use Domain\Reason;

/* A filled cell that is no value of its column, said by its reason so the screen words it. */
final class CellRefused extends \RuntimeException
{
  /** @param array<string, string> $values what the reason's names stand for */
  public function __construct(public readonly Reason $reason, public readonly array $values = [])
  {
    parent::__construct($reason->value);
  }
}
