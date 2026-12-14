<?php

declare(strict_types=1);

namespace Ingest;

use Domain\Locale;
use Domain\Reason;
use Domain\Violation;
use Feed\Columns;
use Feed\Csv;
use Profile\Cardinality;
use Profile\FieldDefinition;
use Profile\FieldKind;
use Profile\Profile;
use Profile\Qualifier;
use Profile\SchemaOrg;
use Profile\TypeDefinition;
use Storage\Collection;

/* A spreadsheet's CSV read back to rows, the inverse of `Feed\Csv` under the
   header `Feed\Columns` names, so a sheet is filled in under the names a table goes out with.
   UTF-8 alone, since a guessed code page lands names nobody typed; the comma or
   the semicolon a German Excel writes, told by the header, whose names hold
   neither. A header naming no field is refused and never mapped, since a guess
   would file a column under a field its sheet did not mean. What the export adds
   for a spreadsheet program is taken off, the byte order mark and the `'` before
   a formula. Beside a reference stand its own words, `worksFor.roleName`, and a
   field of rows has a column per key, `step.text`: a line filling only such
   columns adds its rows to the record above, as a sheet holds an order's lines.
   A sheet of more records than `MOST` is refused whole and added in parts. */
final readonly class Table
{
  /* What one request checks and writes on a shared host before its gateway gives up, with room to spare. */
  public const MOST = 1000;
  /* What `fgetcsv` passes over before a cell's opening quote, and what may follow its closing one. */
  private const BLANK = " \t\v\f\r";

  public function __construct(
    private Profile $profile,
    private SchemaOrg $schema,
    private Columns $columns,
    private TableCells $cells,
    private string $origin,
  ) {}

  /** @param Locale $locale the route an edge's address is read on, `organizations/acme`
      @return list<TableRow> */
  public function rows(Collection $collection, Locale $locale, string $text): array
  {
    if (!mb_check_encoding($text, 'UTF-8') || str_contains($text, "\0")) {
      throw new TableRefused([new Violation('', Reason::NotUtf8)]);
    }
    $lines = $this->lines(substr($text, str_starts_with($text, Csv::BYTE_ORDER_MARK) ? 3 : 0));
    $keys = $this->keys($collection, $lines->current() ?? []);
    $lines->next();
    $type = $this->profile->byType($collection->type);

    return array_map(fn (array $record): TableRow => $this->cells->record($type, $record, $locale),
      array_values($this->records($type, $keys, $lines)));
  }

  /** The lines gathered to records, each line under the number its sheet gives it and each record under
      its first line's: a line filling only the columns of rows continues the record above.
      @param list<?string> $keys
      @param \Generator<int, list<string>> $lines read past the header, each line under its place in the file from 0
      @return array<int, array<int, list<array{?string, string}>>> */
  private function records(TypeDefinition $type, array $keys, \Generator $lines): array
  {
    $records = [];
    /* Stepped by hand, since `foreach` rewinds, and a generator that has run refuses that. */
    for (; $lines->valid(); $lines->next()) {
      $cells = $lines->current();
      $row = $lines->key() + 1;
      $under = array_map(fn (int $column, string $cell): array => [$keys[$column] ?? null, $cell],
        array_keys($cells), $cells);
      $above = array_key_last($records);
      /* A line left empty is no record, and the lines after it keep the numbers their sheet gives them. */
      if (implode('', $cells) !== '') {
        $continues = $above !== null && $this->continues($type, $under);
        $records[$continues ? $above : $row][$row] = $under;
      }
      /* Refused as the record past the most begins: counted once all were held, a long sheet met PHP's memory. */
      if (count($records) > self::MOST) {
        throw new TableRefused([new Violation('', Reason::TooMany, ['most' => (string) self::MOST])]);
      }
    }

    return $records;
  }

  /** @param list<array{?string, string}> $under a line's cells, each under its column's key */
  private function continues(TypeDefinition $type, array $under): bool
  {
    return array_all(array_filter($under, fn (array $cell): bool => $cell[1] !== ''), fn (array $cell): bool
      => str_contains((string) $cell[0], '.')
        && $type->field(explode('.', (string) $cell[0])[0])?->kind === FieldKind::Objects);
  }

  /** The header alone, of the columns a line may fill: no address, nothing computed, and a field of rows by
      its keys' columns. Of a reference's words it lists a membership's own, which a club's sheet holds, and
      leaves the rest to a header that names them, or every reference would bring five columns.
      @psalm-taint-escape html sent as `text/csv` with `nosniff`, so no browser reads it as a page
      @psalm-taint-escape has_quotes */
  public function template(Collection $collection, Locale $language): string
  {
    /* A spreadsheet program parts a file's cells by its region's list separator, a comma where English
       is written and a semicolon wherever the comma is the decimal's, so each opens its own in columns. */
    $separator = explode('-', $language->tag)[0] === 'en' ? ',' : ';';
    $type = $this->profile->byType($collection->type);
    $fills = function (string $key) use ($type): bool {
      $parts = explode('.', $key, 2);
      $field = $type->field($parts[0]);

      return match (true) {
        $field === null || !$field->writtenBy->isStored() => false,
        $field->kind === FieldKind::Objects => isset($parts[1]),
        default => !isset($parts[1]) || Qualifier::from($parts[1])->ofMembership(),
      };
    };

    return Csv::BYTE_ORDER_MARK
      . implode($separator, array_keys(array_filter($this->columns($collection), $fills))) . "\r\n";
  }

  /** Every name a header may hold: the table's own columns, and after each reference its words and after
      each field of rows its keys.
      @return array<string, string> each name to its key, a part's being the field's key, a point and the part */
  public function columns(Collection $collection): array
  {
    $type = $this->profile->byType($collection->type);
    $own = $this->columns->of($collection);
    $columns = [];
    foreach ($own as $name => $key) {
      $columns[$name] = $key;
      foreach ($this->parts($type->field($key)) as $part) {
        assert(!isset($own[$name . '.' . $part]), 'a part of ' . $name . ' is spelt as a column of ' . $type->name);
        $columns[$name . '.' . $part] = $key . '.' . $part;
      }
    }

    return $columns;
  }

  /** @return list<string> the words an edge of this field may carry, a membership's only where it may be
        one, or the keys its rows hold */
  private function parts(?FieldDefinition $field): array
  {
    $object = $this->profile->valueObject((string) $field?->ref);

    return match (true) {
      $field === null || !$field->writtenBy->isStored() => [],
      $field->kind === FieldKind::Objects => $object === null ? [] : $field->carried($object),
      $field->cardinality === Cardinality::E
        => array_keys(Qualifier::lines((string) $this->schema->propertyName($field->key), 'MemberProgram')),
      default => [],
    };
  }

  /* What `Csv` leaves off an edge's address, and a cell is read with again. */
  public function prefix(Locale $locale): string
  {
    return $this->origin . '/feed/' . $locale->tag . '/';
  }

  /** The file's rows in order, an empty one among them, handed on one at a time and never held together.
      @return \Generator<int, list<string>> */
  private function lines(string $text): \Generator
  {
    $separator = str_contains((string) strtok($text, "\r\n"), ';') ? ';' : ',';
    $open = $this->leftOpen($text, $separator);
    if ($open !== null) {
      throw new TableRefused([new Violation('', Reason::QuoteOpen, ['line' => (string) $open])]);
    }
    $file = fopen('php://memory', 'r+');
    if ($file === false) {
      throw new \RuntimeException('no memory to read a table in');
    }
    fwrite($file, $text);
    rewind($file);
    while (($cells = fgetcsv($file, null, $separator, '"', '')) !== false) {
      yield array_map(fn (?string $cell): string => $this->cell((string) $cell), $cells);
    }
    fclose($file);
  }

  /* The row whose cell starts with a quote that does not end it, null where every such cell is closed
     before its separator or its line's end. `fgetcsv` reads a cell left open on to the file's next quote,
     the rows between as its text, and drops the quotes of one closed early, so neither is read at all.
     A quote inside a cell that starts with none is the cell's own, an inch sign, and stays. */
  private function leftOpen(string $text, string $separator): ?int
  {
    $row = 1;
    $at = 0;
    while ($at < strlen($text)) {
      $first = $at + strspn($text, self::BLANK, $at);
      $at = ($text[$first] ?? '') === '"' ? $this->closed($text, $first, $separator) : $at;
      if ($at === null) {
        return $row;
      }
      $at += strcspn($text, $separator . "\n", $at);
      $row += ($text[$at] ?? '') === "\n" ? 1 : 0;
      $at++;
    }

    return null;
  }

  /* Where the cell this quote opens is over, past its closing quote and the blanks after it, a doubled
     quote being the cell's own: null where none closes it there. */
  private function closed(string $text, int $quote, string $separator): ?int
  {
    $at = strpos($text, '"', $quote + 1);
    while ($at !== false && ($text[$at + 1] ?? '') === '"') {
      $at = strpos($text, '"', $at + 2);
    }
    if ($at === false) {
      return null;
    }
    $after = $at + 1 + strspn($text, self::BLANK, $at + 1);

    return $after === strlen($text) || str_contains($separator . "\n", $text[$after]) ? $after : null;
  }

  private function cell(string $cell): string
  {
    $cell = trim($cell);

    return str_starts_with($cell, "'") && preg_match(Csv::FORMULA, substr($cell, 1)) === 1 ? substr($cell, 1) : $cell;
  }

  /** @param list<string> $header
      @return list<?string> each column's key, null under a name left empty */
  private function keys(Collection $collection, array $header): array
  {
    $columns = $this->columns($collection);
    $refused = [];
    foreach (array_filter($header, fn (string $name): bool => $name !== '') as $index => $name) {
      $reason = match (true) {
        !isset($columns[$name]) => Reason::NoSuchColumn,
        array_search($name, $header, true) !== $index => Reason::ColumnTwice,
        default => null,
      };
      $refused = $reason === null ? $refused
        : [...$refused, new Violation($name, $reason, ['type' => basename($collection->type)])];
    }
    if ($refused !== [] || implode('', $header) === '') {
      throw new TableRefused($refused === [] ? [new Violation('', Reason::NoHeader)] : $refused);
    }

    return array_map(fn (string $name): ?string => $columns[$name] ?? null, $header);
  }
}
