<?php

declare(strict_types=1);

namespace Ingest;

use Domain\Violation;

/* One row of a spreadsheet under the number its program gives it, the header
   being row 1: what its cells sent, by field key, and what `Table` could tell
   did not fit before any field was asked. A field of rows keeps the number of
   the line each of its rows stands on, so a misfit in one is named there. */
final readonly class TableRow
{
  /**
   * @param array<string, mixed> $values by field key, each as a document would send it
   * @param list<Violation> $misfits each naming its column
   * @param ?string $language the `inLanguage` the row states, where its type has a record per language
   * @param array<string, list<int>> $lines each field of rows to the lines its rows stand on, in order
   */
  public function __construct(
    public int $number,
    public array $values,
    public array $misfits = [],
    public ?string $language = null,
    public array $lines = [],
  ) {}

  /* The line a misfit stands on: its row's, where it names one of a field of rows, else the record's. */
  public function line(Violation $misfit): int
  {
    return $this->lines[$misfit->field][(int) ($misfit->values['row'] ?? 0)] ?? $this->number;
  }
}
