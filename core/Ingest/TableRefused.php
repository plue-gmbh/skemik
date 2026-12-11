<?php

declare(strict_types=1);

namespace Ingest;

use Domain\Violation;

/* A spreadsheet no row of which is read: its bytes or its header do not fit,
   each violation naming the header's column where one is at fault. */
final class TableRefused extends \RuntimeException
{
  /** @param list<Violation> $violations */
  public function __construct(public readonly array $violations)
  {
    parent::__construct('a table whose header does not fit its collection');
  }
}
