<?php

declare(strict_types=1);

namespace Ingest;

use Domain\Reason;
use Domain\Violation;
use Profile\FieldDefinition;
use Profile\Reach;
use Profile\SchemaOrg;
use Profile\TypeDefinition;
use Storage\CollectionField;

/* The arrangement a document sends, read into the fields a collection carries
   (`ArrangeController`): each entry of `variableMeasured` the type's own field
   of that name, or the value object arriving on that property, its keys named
   under `valueReference`, each a field of its own and let out where
   `isAccessibleForFree` says so. What no organisation arranges by hand is a violation
   naming the entry as the document spelt it: a required field left out, a name
   the type does not have, one named twice, a field let out of a type with no
   public state, a value object flagged whole or sent without its keys, since
   the flag is per key as the catalogue shows it and an organisation may let the town
   out and keep the street. */
final readonly class Arrangement
{
  public function __construct(private SchemaOrg $schema) {}

  /**
   * @param list<mixed> $variables
   * @return array{list<CollectionField>, list<Violation>}
   */
  public function fields(TypeDefinition $type, array $variables): array
  {
    $fields = [];
    $violations = [];
    foreach ($variables as $variable) {
      foreach ($this->entry($type, $variable) as $each) {
        $violations = $each instanceof Violation ? [...$violations, $each] : $violations;
        $fields = $each instanceof CollectionField ? [...$fields, $each] : $fields;
      }
    }

    return [$fields, [...$violations, ...$this->once($type, $fields), ...$this->required($type, $fields)]];
  }

  /** One entry sent: the value object arriving on that property where it names
      keys under `valueReference`, else the type's own field of that name, since
      both may share it: an event's venue and its online address are `location`.
      @return list<CollectionField|Violation> */
  private function entry(TypeDefinition $type, mixed $variable): array
  {
    $name = $this->named($variable);
    if ($name === null) {
      return [Violation::stated('variableMeasured', 'names each field by its propertyID')];
    }
    $keyed = array_any($this->keys($variable), fn (mixed $key): bool => $this->named($key) !== null);
    $own = $keyed ? null : $this->own($type, $name);

    return $own === null ? $this->object($type, $name, $variable)
      : $this->field($type, $own, $variable, $name);
  }

  /* The type's own field of that name, a value object's key never. */
  private function own(TypeDefinition $type, string $name): ?FieldDefinition
  {
    return array_find($type->fields(), fn (FieldDefinition $field): bool => $field->valueObjectOf === null
      && $this->schema->propertyName($field->key) === $name);
  }

  /**
   * @param array<array-key, mixed> $variable
   * @return list<CollectionField|Violation>
   */
  private function field(TypeDefinition $type, FieldDefinition $field, array $variable, string $spelt): array
  {
    $out = $variable['isAccessibleForFree'] ?? false;
    if (!is_bool($out)) {
      return [Violation::stated($spelt, 'says with true or false whether it is let out')];
    }
    if ($out && $type->reach !== Reach::Public) {
      return [Violation::stated($spelt, $type->name . ' has no public state, so nothing of it leaves')];
    }

    return [new CollectionField($field->key, $out)];
  }

  /** The keys of a value object the entry names under `valueReference`, each a field, as the Fields dialog
      adds them one by one, and in the order named, since the dialog places a key after its kin.
      @param array<array-key, mixed> $variable
      @return list<CollectionField|Violation> */
  private function object(TypeDefinition $type, string $name, array $variable): array
  {
    $keys = array_filter($type->fields(), fn (FieldDefinition $field): bool => $field->valueObjectOf === $name);
    if ($keys === []) {
      return [Violation::stated($name, 'is no field of ' . $type->name)];
    }
    $sent = $this->keys($variable);
    if (isset($variable['isAccessibleForFree']) || $sent === []) {
      return [Violation::stated($name, 'lets its keys out one by one, each named under valueReference')];
    }
    $entry = [];
    foreach ($sent as $each) {
      $spelt = $this->named($each);
      $key = array_find($keys, fn (FieldDefinition $field): bool => $this->schema->keyName($field->key) === $spelt);
      $entry = [...$entry, ...match (true) {
        $spelt === null => [Violation::stated($name, 'names each key by its propertyID')],
        $key === null => [Violation::stated($name . '.' . $spelt, 'is no key of ' . $name)],
        default => $this->field($type, $key, (array) $each, $name . '.' . $spelt),
      }];
    }

    return $entry;
  }

  /* The name an entry or a key states, none where it states none. */
  private function named(mixed $sent): ?string
  {
    return is_array($sent) && is_string($sent['propertyID'] ?? null) ? $sent['propertyID'] : null;
  }

  /** The keys sent under a value object's entry, one sent bare read as a list of one, and each kept, so a key
      named twice reaches `once` as two fields.
      @param array<array-key, mixed> $variable
      @return list<mixed> */
  private function keys(array $variable): array
  {
    $sent = $variable['valueReference'] ?? null;

    return match (true) {
      $sent === null => [],
      is_array($sent) && array_is_list($sent) => $sent,
      default => [$sent],
    };
  }

  /**
   * @param list<CollectionField> $fields
   * @return list<Violation>
   */
  private function once(TypeDefinition $type, array $fields): array
  {
    $keys = array_map(fn (CollectionField $field): string => $field->key, $fields);

    return array_map(fn (string $key): Violation => Violation::stated($this->schema->spelt($type, $key),
      'is named twice'), array_keys(array_filter(array_count_values($keys), fn (int $n): bool => $n > 1)));
  }

  /**
   * @param list<CollectionField> $fields
   * @return list<Violation>
   */
  private function required(TypeDefinition $type, array $fields): array
  {
    $keys = array_map(fn (CollectionField $field): string => $field->key, $fields);

    return array_map(fn (string $key): Violation => new Violation($this->schema->spelt($type, $key),
      Reason::Required), array_values(array_diff($type->requiredKeys(), $keys)));
  }
}
