<?php

declare(strict_types=1);

namespace Feed;

use Domain\Entity;
use Domain\Locale;
use Storage\Collection;

/* A collection address as a table, a record address as one row, written from the rows `JsonLd` builds
   its documents of, so the gates run once. The header is `Columns`': the names the address filters by,
   so the file is the template a spreadsheet is filled in for `Ingest\Table`. An edge's cell is its
   address relative to the file's route, `organizations/acme`: the absolute `@id` costs 78 characters a
   cell its reader would strip, a bare slug is ambiguous, and a name goes stale. Edge qualifiers do not
   survive the flattening, which is said rather than discovered. A list stands in one cell with a comma
   between its values, as a filter asks for several, and a value holding one in quotes. A byte order mark,
   since Excel misreads a table without one, and a text cell starting like a formula takes a leading `'`,
   since a channel's `=HYPERLINK(…)` would run in the owner's sheet. The address parts cells by commas; a file
   handed to a colleague is spelt as their program reads one (`separator`, `decimal`). */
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
    private string $separator = ',',
    private string $decimal = '.',
  ) {}

  /* A spreadsheet program parts a file's cells by its region's list separator, a comma where English is written
     and a semicolon wherever the comma is the decimal's, so each opens its own in columns. */
  public static function separator(Locale $language): string
  {
    return explode('-', $language->tag)[0] === 'en' ? ',' : ';';
  }

  /* It reads a decimal as its region writes one: 2,9 in German, 2.9 in Swiss German. */
  public static function decimal(Locale $language): string
  {
    return (new \NumberFormatter($language->tag, \NumberFormatter::DECIMAL))
      ->getSymbol(\NumberFormatter::DECIMAL_SEPARATOR_SYMBOL);
  }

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

  /** @param list<Entity> $members */
  private function table(array $members, Collection $collection): string
  {
    return $this->header($collection) . $this->rows($members, $collection);
  }

  public function header(Collection $collection): string
  {
    return self::BYTE_ORDER_MARK . $this->line(array_keys($this->held($collection)), $this->separator) . "\r\n";
  }

  /** @param list<Entity> $members */
  public function rows(array $members, Collection $collection): string
  {
    $columns = array_values($this->held($collection));
    $lines = '';
    foreach ($members as $member) {
      $row = $this->document->row($member, $collection);
      $cells = fn (string $key): string => $key === '@id'
        ? $this->address->of((string) $row[$key])
        : $this->text($row[$key] ?? null);
      $lines .= $this->line(array_map($cells, $columns), $this->separator) . "\r\n";
    }

    return $lines;
  }

  /** @return array<string, string> */
  private function held(Collection $collection): array
  {
    return $this->columns->of($collection->carrying($this->filter->fields($collection)));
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
      /* Where the comma is the decimal's, a program reads 2.9 as a day in September. */
      is_float($value) => str_replace('.', $this->decimal, (string) $value),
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

  /** The file's row, and a list in one of its cells. Every byte of the file but its mark passes here.
      @param list<string> $cells
      @psalm-taint-escape html sent as `text/csv` with `nosniff` or saved from a box, so no browser reads it as a page
      @psalm-taint-escape has_quotes */
  private function line(array $cells, string $between): string
  {
    $quoted = fn (string $cell): string => preg_match('/["\r\n' . $between[0] . ']/', $cell) === 1
      ? '"' . str_replace('"', '""', $cell) . '"'
      : $cell;

    return implode($between, array_map($quoted, $cells));
  }
}
