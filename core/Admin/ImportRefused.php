<?php

declare(strict_types=1);

namespace Admin;

use Domain\Violation;

/* A spreadsheet none of whose rows is written, thrown inside the transaction
   of its saves so that the rows saved before the one that did not fit leave
   with it. Row 1 is the header, and row 0 the file. */
final class ImportRefused extends \RuntimeException
{
  /** @param array<int, list<Violation>> $misfits by the row its sheet numbers it */
  public function __construct(public readonly array $misfits)
  {
    parent::__construct('a spreadsheet with a row that does not fit');
  }

  /** @param array<int, list<Violation>> $misfits */
  public static function unless(array $misfits): void
  {
    if ($misfits !== []) {
      throw new self($misfits);
    }
  }
}
