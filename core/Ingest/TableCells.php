<?php

declare(strict_types=1);

namespace Ingest;

use Domain\Entity;
use Domain\Locale;
use Domain\Reason;
use Domain\Violation;
use Feed\JsonLd;
use Feed\Targets;
use Profile\Cardinality;
use Profile\FieldDefinition;
use Profile\FieldKind;
use Profile\Profile;
use Profile\Qualifier;
use Profile\SchemaOrg;
use Profile\TypeDefinition;

/* One record's lines of cells read to what a document would send, `Table`'s other half. An empty cell
   sends nothing, and a computed column is passed over, as a key's write passes it. A reference's own
   words are written as the wrapper a document carries them in, for a cell naming one record, since one
   cell of words cannot say which of two it means. A field of rows is a row per line, each key from its
   own column: its one cell, as the collection's table writes it for reading, names no key and is refused.
   A reference is the record's address or what the record is called, and a term its code or its name,
   where the name means one record the colleague reads: two called alike are told apart by address. */
final readonly class TableCells
{
  /** @param \Closure(Entity): bool $reads whether the colleague reads a target */
  public function __construct(
    private Profile $profile,
    private SchemaOrg $schema,
    private Cell $cell,
    private Targets $targets,
    private \Closure $reads,
  ) {}

  /** @param array<int, list<array{?string, string}>> $lines the record's line and those continuing it, by the
        number their sheet gives each, every cell under its column's key, null where the header names none */
  public function record(TypeDefinition $type, array $lines, Locale $locale): TableRow
  {
    $number = (int) array_key_first($lines);
    [$values, $misfits, $beside] = $this->first($type, $lines[$number], $locale);
    $refused = array_column($misfits, 'field');
    /* A reference its cell refused is said there, and not again for each of its words. */
    $words = array_filter($beside, fn (string $key): bool => !in_array(explode('.', $key)[0], $refused, true)
      && $type->field(explode('.', $key)[0])?->cardinality === Cardinality::E, ARRAY_FILTER_USE_KEY);
    [$values, $unowned] = $this->worded($type, $values, $words);
    $rows = $this->rows($type, $lines, $this->targets->prefix($locale));

    return new TableRow($number, [...$values, ...array_map(array_values(...), $rows)], [...$misfits, ...$unowned],
      $beside[JsonLd::SPINE[0]] ?? null, array_map(array_keys(...), $rows));
  }

  /** The record's own line, cell by cell.
      @param list<array{?string, string}> $cells
      @return array{array<string, mixed>, list<Violation>, array<string, string>} the values by field key,
        the cells refused, and the filled cells no field of the type owns, by their column's key */
  private function first(TypeDefinition $type, array $cells, Locale $locale): array
  {
    $values = [];
    $misfits = [];
    $beside = [];
    foreach (array_filter($cells, fn (array $under): bool => $under[1] !== '') as $index => [$key, $cell]) {
      $field = $type->field((string) $key);
      try {
        $reason = str_contains((string) $key, '.') ? null : $this->misfit($key, $field);
        $reason === null || throw new CellRefused($reason);
        if ($field === null) {
          $beside[(string) $key] = $cell;
        } elseif ($field->writtenBy->isStored()) {
          $values[$field->key] = $this->sent($field, $cell, $locale);
        }
      } catch (CellRefused $refused) {
        $misfits[] = new Violation($key ?? $this->letter($index), $refused->reason, $refused->values);
      }
    }

    return [$values, $misfits, $beside];
  }

  /** @param array<int, list<array{?string, string}>> $lines
      @return array<string, array<int, array<string, mixed>>> each field of rows to the rows the lines hold,
        each under its line's number */
  private function rows(TypeDefinition $type, array $lines, string $prefix): array
  {
    $rows = [];
    foreach ($lines as $line => $cells) {
      foreach ($cells as [$key, $cell]) {
        $parts = explode('.', (string) $key, 2);
        $field = $type->field($parts[0]);
        if ($cell !== '' && isset($parts[1]) && $field?->kind === FieldKind::Objects) {
          $rows[$field->key][$line] ??= ['@type' => (string) $field->ref];
          $rows[$field->key][$line][$parts[1]] = $this->keyed($field, $parts[1], $cell, $prefix);
        }
      }
    }

    return $rows;
  }

  /* A row's key as its kind is spelt, and the key that refers by the record's address where the cell
     holds one, `products/till`, and as the word typed where it does not. */
  private function keyed(FieldDefinition $field, string $key, string $cell, string $prefix): mixed
  {
    $object = $this->profile->valueObject((string) $field->ref);

    return match (true) {
      $object === null => $cell,
      $key === $object->reference && preg_match('#^[a-z0-9-]+/[a-z0-9-]+$#', $cell) === 1
        => ['@id' => $prefix . $cell],
      in_array($key, $object->dialled, true) => $this->cell->dialled($cell),
      isset($object->options[$key]) => $this->cell->coded($field, $object->options[$key], $cell),
      default => $this->cell->of($object->kinds[$key] ?? FieldKind::Text, $cell),
    };
  }

  /** A reference written as the wrapper a document carries its words in, a `Role` naming its property.
      @param array<string, mixed> $values
      @param array<string, string> $words each filled cell of words under its field's key, a point and the word
      @return array{array<string, mixed>, list<Violation>} the values, and the words no one reference owns */
  private function worded(TypeDefinition $type, array $values, array $words): array
  {
    $unowned = [];
    foreach ($words as $key => $cell) {
      [$owner, $word] = explode('.', $key, 2);
      $held = $values[$owner] ?? [];
      $targets = is_array($held) && array_is_list($held) ? $held : [$held];
      if (count($targets) !== 1) {
        $unowned[] = new Violation($key, Reason::OneEdge);
        continue;
      }
      $wrapped = is_array($targets[0]) ? $targets[0]
        : ['@type' => 'Role', (string) $this->schema->propertyName($owner) => $targets[0]];
      $wrapped[$word] = $this->cell->of(Qualifier::from($word)->kind(), $cell);
      $values[$owner] = $type->field($owner)?->holdsMany() === true ? [$wrapped] : $wrapped;
    }

    return [$values, $unowned];
  }

  /* A column nobody named, as a spreadsheet letters it, `G` and then `AB`. */
  private function letter(int $index): string
  {
    return ($index < 26 ? '' : $this->letter(intdiv($index, 26) - 1)) . chr(65 + $index % 26);
  }

  /* Why a filled cell is no value of its column, null where it is one: a row naming an address is a
     record that stands, rows stand in their keys' columns, and a translation's link is made on its record. */
  private function misfit(?string $key, ?FieldDefinition $field): ?Reason
  {
    return match (true) {
      $key === null => Reason::NotNamed,
      $key === '@id' => Reason::Stands,
      $field?->kind === FieldKind::Objects => Reason::RowsApart,
      $field === null && $key !== JsonLd::SPINE[0] => Reason::NoCell,
      default => null,
    };
  }

  /* A cell as a document would send its value: a list where the field holds several, a comma between
     them and a value holding one in quotes, as `Csv` writes it, and an edge by its address. */
  private function sent(FieldDefinition $field, string $cell, Locale $locale): mixed
  {
    $one = fn (string $text): string|int|float|bool => $field->cardinality->isEdge()
      ? $this->pointed($field, $text, $locale) : $this->cell->read($field, $text);
    if (!$field->holdsMany()) {
      return $one($cell);
    }

    return array_map($one, array_values(array_filter(array_map(trim(...), str_getcsv($cell, ',', '"', '')),
      fn (string $value): bool => $value !== '')));
  }

  /* What a reference's cell names, as a document would send it: an address as it stands, a term's code,
     and else the one record called so, by its address, or the one term of the field's set, by its code.
     A code counts where the colleague reads its term, or its refusal would tell a draft's code from none. */
  private function pointed(FieldDefinition $field, string $text, Locale $locale): string
  {
    $term = $field->cardinality === Cardinality::T;
    $set = $term ? $this->schema->termSet($field) : '';
    $coded = $term ? $this->targets->term($set, $text) : null;
    if (str_contains($text, '://') || ($coded !== null && ($this->reads)($coded))) {
      return $text;
    }
    if (!$term && preg_match('#^[a-z0-9-]+/[a-z0-9-]+$#', $text) === 1) {
      return $this->targets->prefix($locale) . $text;
    }
    $called = array_filter($this->targets->called($field, $text, $locale), fn (Entity $record): bool
      => ($this->reads)($record) && $this->targets->misfit($field, $record) === null);
    if (count($called) !== 1) {
      throw new CellRefused($called === [] ? Reason::NotCalled : Reason::CalledAlike, ['name' => $text]);
    }

    return $term ? (string) current($called)->props->string('term_code')
      : $this->targets->prefix($locale) . array_key_first($called);
  }
}
