<?php

declare(strict_types=1);

namespace Feed;

use Domain\Entity;
use Storage\Collection;

/* A collection address as a table, a record address as one row, written from the rows `JsonLd` builds
   its documents of, so the gates run once. The header is `Columns`': the names the address filters by,
   so the file is the template a spreadsheet is filled in for `Ingest\Table`. An edge's cell is its
   address relative to the file's route, `organizations/acme`: the absolute `@id` costs 78 characters a
   cell its reader would strip, a bare slug is ambiguous, and a name goes stale. Edge qualifiers do not
   survive the flattening, which is said rather than discovered. A list stands in one cell with a comma
   between its values, as a filter asks for several, and a value holding one in quotes. A byte order mark,
   since Excel misreads a table without one, and a text cell starting like a formula takes a leading `'`,
   since a channel's `=HYPERLINK(…)` would run in the owner's sheet. */
final readonly class Csv
{
  public const BYTE_ORDER_MARK = "\u{FEFF}";
  /* A cell that starts with the mark already takes a second, so reading one off gives the cell back. */
  public const FORMULA = '/^\'?[=+\-@\t\r]/';
  private const WRAPPERS = ['ListItem', 'Role', 'ProgramMembership'];

  public function __construct(
    private JsonLd $document,
    private Address $address,
    private PublicFilter $filter,
    private Columns $columns,
  ) {}

  public function contentType(): string
  {
    return 'text/csv; charset=utf-8';
  }

  public function record(Entity $entity, Collection $collection): string
  {
    return $this->table([$entity], $collection);
  }

  /** @param list<Entity> $members */
  public function listing(array $members, Collection $collection, int $total, string $address): string
  {
    return $this->table($members, $collection);
  }

  /** @param list<Entity> $members
      @psalm-taint-escape html sent as `text/csv` with `nosniff`, so no browser reads it as a page
      @psalm-taint-escape has_quotes */
  private function table(array $members, Collection $collection): string
  {
    $columns = $this->columns->of($collection->carrying($this->filter->fields($collection)));
    $lines = [$this->line(array_keys($columns))];
    foreach ($members as $member) {
      $row = $this->document->row($member, $collection);
      $cells = fn (string $key): string => $key === '@id'
        ? $this->address->of((string) $row[$key])
        : $this->text($row[$key] ?? null);
      $lines[] = $this->line(array_map($cells, array_values($columns)));
    }

    return self::BYTE_ORDER_MARK . implode("\r\n", $lines) . "\r\n";
  }

  /* A number is never a formula, however it starts. */
  private function text(mixed $value): string
  {
    $cell = $this->cell($value);

    return !is_int($value) && !is_float($value) && preg_match(self::FORMULA, $cell) === 1
      ? "'" . $cell
      : $cell;
  }

  private function cell(mixed $value): string
  {
    if (is_array($value)) {
      return array_is_list($value)
        ? $this->line(array_map($this->cell(...), $value), ', ')
        : $this->flat($value);
    }

    return match (true) {
      is_bool($value) => $value ? 'true' : 'false',
      $value === null => '',
      default => (string) $value,
    };
  }

  /** A wrapper is unwrapped to what it wraps, which is the one array-valued key
      it has; everything else in it is the qualifiers that do not survive here.
      @param array<string, mixed> $object */
  private function flat(array $object): string
  {
    if (isset($object['@id'])) {
      return $this->address->of((string) $object['@id']);
    }
    $wrapped = in_array($object['@type'] ?? '', self::WRAPPERS, true);
    unset($object['@type']);
    $values = $wrapped ? array_filter($object, is_array(...)) : $object;

    $cells = array_map($this->cell(...), $values === [] ? $object : $values);

    return implode(' ', array_filter($cells, fn (string $cell): bool => $cell !== ''));
  }

  /** The file's row, and a list in one of its cells.
      @param list<string> $cells */
  private function line(array $cells, string $between = ','): string
  {
    $quoted = fn (string $cell): string => preg_match('/["\r\n,]/', $cell) === 1
      ? '"' . str_replace('"', '""', $cell) . '"'
      : $cell;

    return implode($between, array_map($quoted, $cells));
  }
}
