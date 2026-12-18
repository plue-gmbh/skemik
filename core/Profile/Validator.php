<?php

declare(strict_types=1);

namespace Profile;

use Domain\Exceptions\MalformedValue;
use Domain\Locale;
use Domain\LocalisedText;
use Domain\Reason;
use Domain\Relation;
use Domain\Violation;
use Support\Uuid;

/* Returns what failed and never a bool, and never throws for invalid content —
   that is an answer to give a person, not an exceptional condition.
   There is no draft exemption: a record missing a required field cannot be
   saved, which is what makes † worth having and why a mark is placed strictly:
   every mark is a wall. The one row that fails its own
   definition arrives the other way, from a type gaining a † after the fact,
   and it is Storage\HoldingsCheck's to report.
   A record is its `props` and its outbound edges, and both are checked in one
   call, because a † on an edge is as much a wall as one on a scalar and a caller
   holding only half the record would pass half the rules. A `PATCH` carries only
   what changed, so the caller merges it with the stored record before asking. */
final readonly class Validator
{
  /* E.164, and the message names the writing, since it is what a person reads. */
  private const DIALLED = '/^\+[1-9][0-9]{6,14}$/';

  public function __construct(
    private Profile $profile,
    private EdgeValidator $edges,
    private Kinds $kinds = new Kinds(),
  ) {}

  /**
   * Anything outside the type's list is allowed and untouched: schema.org is
   * open, and a field this version does not know must survive a round trip.
   *
   * @param array<string, mixed> $props the JSON document, as stored
   * @param list<Relation> $edges every outbound edge of the record, as stored
   * @return list<Violation>
   */
  public function check(TypeDefinition $type, array $props, array $edges): array
  {
    $violations = [];
    foreach ($type->fields() as $field) {
      if ($field->writtenBy->isStored() && !$field->cardinality->isEdge()) {
        $violations = [...$violations, ...$this->checkField($field, $props)];
      }
    }

    return [
      ...$violations,
      ...$this->checkLocalised($type, $props[LocalisedText::KEY] ?? []),
      ...$this->edges->check($type, $props, $edges),
    ];
  }

  /** Checked here and not only in `Domain\LocalisedText`, which an ingested
      payload never passes through. @return list<Violation> */
  private function checkLocalised(TypeDefinition $type, mixed $translations): array
  {
    if ($translations === []) {
      return [];
    }
    if (!$type->locale->localises() || !is_array($translations) || array_is_list($translations)) {
      return [new Violation(LocalisedText::KEY, Reason::NotLocalising)];
    }
    $check = fn (int|string $tag, mixed $words): array => $this->checkLocale($type, (string) $tag, $words);

    return array_merge(...array_map($check, array_keys($translations), $translations));
  }

  /** @return list<Violation> */
  private function checkLocale(TypeDefinition $type, string $tag, mixed $words): array
  {
    $where = LocalisedText::KEY . '.' . $tag;
    if (!$this->isLocale($tag) || !is_array($words) || !$this->isMap($words)) {
      return [new Violation($where, Reason::NotALocale)];
    }
    $violations = [];
    foreach ($words as $key => $value) {
      $field = $type->field((string) $key);
      if (!$field?->holdsWords()) {
        $violations[] = new Violation($where, Reason::NotTranslatable, ['key' => (string) $key]);
        continue;
      }
      $fallsBack = in_array($value, [null, '', []], true);   /* empty reads the authored value */
      $found = $fallsBack ? [] : $this->checkField($field, $words);
      foreach ($found as $violation) {
        $violations[] = new Violation($where . '.' . $violation->field, $violation->reason, $violation->values);
      }
    }

    return $violations;
  }

  /** @return list<Violation> */
  private function checkField(FieldDefinition $field, array $props): array
  {
    $present = array_key_exists($field->key, $props) && $props[$field->key] !== null
      && $props[$field->key] !== '' && $props[$field->key] !== [];
    if (!$present) {
      return $field->required ? [new Violation($field->key, Reason::Required)] : [];
    }
    $value = $props[$field->key];
    if ($field->repeatable && (!is_array($value) || $this->isMap($value))) {
      $what = $field->kind === FieldKind::Objects ? Reason::NotAListOfObjects : Reason::NotAList;

      return [new Violation($field->key, $what)];   /* every reader reads a list */
    }
    if ($field->repeatable) {
      return $this->checkEach($field, $value);
    }

    return $this->checkValue($field, $value);
  }

  /** Each says which of the field's values it was met in, `row`, which no sentence names and a
      spreadsheet's screen finds the line by.
      @return list<Violation> */
  private function checkEach(FieldDefinition $field, array $values): array
  {
    $violations = [];
    foreach (array_values($values) as $place => $value) {
      foreach ($this->checkValue($field, $value) as $found) {
        $violations[] = new Violation($found->field, $found->reason, [...$found->values, 'row' => (string) $place]);
      }
    }

    return $violations;
  }

  /** @return list<Violation> */
  private function checkValue(FieldDefinition $field, mixed $value): array
  {
    if ($field->kind === FieldKind::Objects) {
      return $this->checkValueObject($field, $value);
    }
    if ($field->kind === FieldKind::Select && !in_array($value, $field->choices(), true)) {
      return [new Violation($field->key, Reason::NotAChoice)];
    }
    if ($this->profile->referring($field) !== null && $field->valueObject !== null) {
      return $this->refers($value) ? [] : [new Violation($field->key, Reason::NotAWordOrRecord)];
    }
    if ($this->schemed($field->key, $value)) {
      return [new Violation($field->key, Reason::Schemed)];
    }
    if (!$this->kinds->fits($field->kind, $value)) {
      return [new Violation($field->key, Reason::NotAKind, ['kind' => $field->kind->value])];
    }
    if ($field->whole && !is_int($value)) {
      return [new Violation($field->key, Reason::NotWhole)];
    }
    if ($field->dialled && preg_match(self::DIALLED, $value) !== 1) {
      return [new Violation($field->key, Reason::NotDialled)];
    }

    return [];
  }

  /** One entry of a repeatable value object: its keys are the object's own and its
      bearing keys are what make it a value at all — an opening-hours row with no
      day is not a row somebody left half-filled, it is not an entry. Which keys
      bear is the value object's unless the field names its own, never the type's: a
      special-hours row needs its first date, not its day. A row naming a record by `@id` is
      somebody who read a value object's name as a type's, and is told the shape
      once rather than that `@id` is no key.
      @return list<Violation> */
  private function checkValueObject(FieldDefinition $field, mixed $value): array
  {
    if (!is_array($value) || !$this->isMap($value)) {
      return [new Violation($field->key, Reason::NotAnObject)];
    }
    $object = $this->profile->valueObject((string) $field->ref)
      ?? throw MalformedValue::named('value object the profile declares', (string) $field->ref);
    if (isset($value['@id'])) {
      return [new Violation($field->key, Reason::Inline,
        ['object' => $object->name, 'keys' => implode(', ', $object->keys)])];
    }
    $violations = [];
    foreach ($value as $key => $held) {
      $found = $this->keyFails($field, $object, (string) $key, $held);
      if ($found !== null) {
        $violations[] = new Violation($field->key, $found->reason, $found->values);
      }
    }

    return [...$violations, ...$this->unborne($field, $object, $value)];
  }

  /** @param array<string, mixed> $value
      @return list<Violation> */
  private function unborne(FieldDefinition $field, ValueObject $object, array $value): array
  {
    $violations = [];
    foreach ($object->needed($field) as $key) {
      if (!isset($value[$key]) || $value[$key] === '') {
        $violations[] = new Violation($field->key, Reason::Unborne, ['object' => $this->named($object), 'key' => $key]);
      }
    }

    return $violations;
  }

  /* The article by the name's sound: the one U here is *Unit*, said with a consonant. */
  private function named(ValueObject $object): string
  {
    return (preg_match('/^[AEIO]/', $object->name) === 1 ? 'an ' : 'a ') . $object->name;
  }

  /* A key the field does not carry is refused as a property no field declares is: kept, it would be
     stored where no screen shows it. What fails is named by the key, and the caller names the field. */
  private function keyFails(FieldDefinition $field, ValueObject $object, string $key, mixed $held): ?Violation
  {
    if (!$object->has($key)) {
      return new Violation($key, Reason::NoSuchKey, ['object' => $object->name, 'key' => $key]);
    }
    if (!in_array($key, $field->carried($object), true)) {
      return new Violation($key, Reason::NotCarried, ['field' => $field->key, 'key' => $key]);
    }
    if ($key === $object->reference && !$this->refers($held)) {
      return new Violation($key, Reason::KeyNotAWordOrRecord, ['key' => $key]);
    }

    $record = $key === $object->reference && is_array($held);

    return in_array($held, [null, ''], true) || $record ? null : $this->heldFails($object, $key, $held);
  }

  /* A row's value is read as the same value in a field would be. */
  private function heldFails(ValueObject $object, string $key, mixed $held): ?Violation
  {
    $fails = fn (Reason $reason, array $values = []): Violation => new Violation($key, $reason, ['key' => $key,
      ...$values]);
    if ($this->schemed($key, $held)) {
      return $fails(Reason::KeySchemed);
    }
    if (in_array($key, $object->dialled, true)) {
      return is_string($held) && preg_match(self::DIALLED, $held) === 1 ? null : $fails(Reason::KeyNotDialled);
    }
    if (isset($object->options[$key])) {
      return in_array($held, $object->options[$key], true) ? null : $fails(Reason::KeyNotAChoice);
    }
    /* A key with no kind of its own is text, and is asked as text where it holds a string. */
    $kind = $object->kinds[$key] ?? (is_string($held) ? FieldKind::Text : null);
    if ($kind !== null && !$this->kinds->fits($kind, $held)) {
      return $fails(Reason::KeyNotAKind, ['kind' => $kind->value]);
    }

    return in_array($key, $object->whole, true) && !is_int($held) ? $fails(Reason::KeyNotWhole) : null;
  }

  private function schemed(string $key, mixed $value): bool
  {
    return $key === 'email' && is_string($value) && preg_match(Kinds::MAILTO, $value) === 1;
  }

  private function refers(mixed $held): bool
  {
    return $this->kinds->fits(FieldKind::Text, $held) || (is_array($held) && array_keys($held) === ['@id']
      && is_string($held['@id']) && preg_match(Uuid::SHAPE, $held['@id']) === 1);
  }

  private function isLocale(string $tag): bool
  {
    try {
      return (new Locale($tag))->tag !== '';
    } catch (MalformedValue) {
      return false;
    }
  }

  /* A value object, as against a list of them. */
  private function isMap(array $value): bool
  {
    return $value !== [] && !array_is_list($value);
  }
}
