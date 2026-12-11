<?php

declare(strict_types=1);

namespace Ingest;

use Domain\EntityId;
use Domain\Exceptions\MalformedValue;
use Domain\Relation;
use Feed\Spelling;
use Feed\Targets;
use Profile\FieldDefinition;
use Profile\FieldKind;
use Profile\Profile;
use Profile\SchemaOrg;
use Profile\TypeDefinition;
use Storage\Collection;
use Storage\CollectionField;
use Support\Clock;
use Support\Markup;

/* What a write sent for its fields, by key, read to what is stored: a value in
   the spelling `props` holds, an edge field's as its relations. A document's
   nesting is read before it gets here (`PayloadMapper`) and a table's row
   arrives by key (`Table`), so a key's write and a spreadsheet's row are stored
   by the same lines. An instant with an offset is converted to UTC; one without
   is refused by the `Validator` rather than read in the install's zone, since
   an agent is not a person at the editor. */
final readonly class Values
{
  /** @param \Closure(\Domain\Entity): bool $reads whether the writer reads a target */
  public function __construct(
    private Profile $profile,
    private SchemaOrg $schema,
    private Targets $targets,
    private ObjectRows $rows,
    private Edges $edges,
    private string $origin,
    private \Closure $reads,
  ) {}

  /** @param array<string, mixed> $found by field key, each value as it was sent
      @return array<string, string|int|float|bool|array<array-key, mixed>|null> */
  public function stored(Collection $collection, array $found): array
  {
    $type = $this->profile->byType($collection->type);
    $values = [];
    foreach ($found as $key => $raw) {
      $field = $this->carried($collection, $type, $key);
      if (!$field->cardinality->isEdge()) {
        $values[$key] = $this->held($field, $raw);
      }
    }

    return $values;
  }

  /** @param array<string, mixed> $found
      @return array<string, list<Relation>> by predicate */
  public function relations(Collection $collection, EntityId $subject, array $found): array
  {
    $type = $this->profile->byType($collection->type);
    $relations = [];
    foreach ($found as $key => $raw) {
      $field = $this->carried($collection, $type, $key);
      if ($field->cardinality->isEdge()) {
        $relations[(string) $this->schema->propertyName($key)] = $this->edges->relations($field, $subject, $raw);
      }
    }

    return $relations;
  }

  /* A field the collection does not carry would be stored where no screen shows
     it. The refusal names it as the document spelt it, not as it is stored. */
  private function carried(Collection $collection, TypeDefinition $type, string $key): FieldDefinition
  {
    $held = array_any($collection->fields, fn (CollectionField $field): bool => $field->key === $key);
    $field = $held ? $type->field($key) : null;

    return $field ?? throw MalformedValue::named('field of ' . $collection->name,
      $this->schema->propertyName($key) ?? $key);
  }

  /** @return string|int|float|bool|array<array-key, mixed>|null */
  private function held(FieldDefinition $field, mixed $raw): string|int|float|bool|array|null
  {
    $single = $field->repeatable && $field->kind !== FieldKind::Objects
      && !(is_array($raw) && array_is_list($raw));

    return match (true) {
      $raw === '' || $raw === null => null,
      $single => [Spelling::held($field, $this->rows->held($field, $raw), $this->origin)],
      $field->kind === FieldKind::Objects && is_array($raw) => $this->rows->stored($field, $raw),
      $this->instant($field, $raw) => $this->utc((string) $raw),
      $field->kind === FieldKind::Markdown && is_string($raw) => $this->linked($raw),
      default => Spelling::held($field, $this->rows->held($field, $raw), $this->origin),
    };
  }

  /* A text's link to a record the key reads is held by its id, as the admin
     writes one, so a dump posted back links as it did and a slug change breaks
     nothing; one the key does not read stays the address it sent. */
  private function linked(string $markdown): string
  {
    return Markup::relinked($markdown, function (string $address): string {
      $record = $this->targets->at($address);

      return $record !== null && ($this->reads)($record) ? Markup::RECORD . $record->id->value : $address;
    });
  }

  /* A day is kept as the day it is, where the field takes one. */
  private function instant(FieldDefinition $field, mixed $raw): bool
  {
    return is_string($raw) && ($field->kind === FieldKind::DateTime
      || ($field->kind === FieldKind::DateOrTime && str_contains($raw, 'T')));
  }

  /* A fraction of a second is dropped, since an instant is held to the second
     and JavaScript's `toISOString()` always sends one. */
  private function utc(string $sent): string
  {
    $whole = (string) preg_replace('/^(\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d)\.\d+(?=Z$|[+-]\d\d:\d\d$)/', '$1', $sent);
    $instant = \DateTimeImmutable::createFromFormat(\DATE_ATOM, $whole);

    return $instant === false || $instant->format(\DATE_ATOM) !== $whole
      ? $whole
      : $instant->setTimezone(new \DateTimeZone('UTC'))->format(Clock::STORED);
  }
}
