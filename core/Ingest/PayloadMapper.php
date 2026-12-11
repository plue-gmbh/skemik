<?php

declare(strict_types=1);

namespace Ingest;

use Domain\EntityId;
use Domain\Exceptions\MalformedValue;
use Domain\Locale;
use Domain\Slug;
use Domain\Violation;
use Feed\Targets;
use Http\Route;
use Profile\FieldDefinition;
use Profile\Profile;
use Profile\SchemaOrg;
use Profile\WrittenBy;
use Storage\Collection;
use Storage\CollectionStore;

/* Maps a JSON-LD or plain JSON body onto profile fields, as the exact inverse
   of `Feed\JsonLd`: a record from a dump posted straight back is an equal
   record, and where the two disagree one of them is a bug. The spine is read as
   the feed writes it, `@type` the collection's and a kind `additionalType`, the
   language the record's where the type forks (`Payload`) and the field it
   names on any other. What is computed at emit is dropped, since nothing stores
   it. A property no field of the type declares is refused by name: kept, it
   would be stored where no document and no screen shows it. What each field was
   sent is read to what is stored by `Values`. */
final readonly class PayloadMapper
{
  /* Read beside the fields, or passed over. */
  private const SPINE = ['@context', '@id', '@type', 'translationOfWork', 'workTranslation'];

  /** @param \Closure(\Domain\Entity): bool $reads whether the key reads a target */
  public function __construct(
    private Profile $profile,
    private SchemaOrg $schema,
    private Targets $targets,
    private CollectionStore $collections,
    private Values $values,
    private \Closure $reads,
  ) {}

  /** What a grant is asked about, read before anything is resolved: the fields the
      document writes, by the name it gave each, and the translation it names, which
      joins the record to another's group and is no field's, so only a rule on the
      collection whole covers it, as one does a document naming nothing else. What
      cannot be read is left to the refusal that names it once the grant has been asked.
      @param array<string, mixed> $document
      @return array<string, string> field key to the name the document spelt it by */
  public function fields(Collection $collection, array $document): array
  {
    $type = $this->profile->byType($collection->type);
    $fields = [];
    foreach ($document as $property => $value) {
      try {
        $keys = array_keys($this->fieldsOf($collection, (string) $property, $value));
      } catch (MalformedValue) {
        $keys = [];
      }
      foreach ($keys as $key) {
        $fields[$key] = $this->schema->spelt($type, $key);
      }
    }

    return array_key_exists('translationOfWork', $document)
      ? [...$fields, 'translationOfWork' => 'translationOfWork'] : $fields;
  }

  /** @param array<string, mixed> $document */
  public function map(Route $route, EntityId $subject, array $document): Payload
  {
    $collection = $this->collections->bySlug(new Slug($route->parameter('collection')))
      ?? throw MalformedValue::named('collection', $route->parameter('collection'));
    $locale = new Locale($route->parameter('locale'));
    $values = $relations = $refused = [];
    foreach ($document as $property => $raw) {
      try {
        $found = $this->fieldsOf($collection, (string) $property, $raw);
        $values = [...$values, ...$this->values->stored($collection, $found)];
        $relations = [...$relations, ...$this->values->relations($collection, $subject, $found)];
      } catch (MalformedValue $refusal) {
        $refused[] = Violation::stated((string) $property, $refusal->getMessage());
      }
    }
    [$original, $spine] = $this->original($document['translationOfWork'] ?? null);
    $type = $this->profile->byType($collection->type);
    $language = $type->locale->forks() ? $document['inLanguage'] ?? null : null;

    return new Payload($type, $locale, $values, $relations,
      [...$refused, ...$spine], $original, is_string($language) || $language === null ? $language : 'a list');
  }

  /** @return array{?EntityId, list<Violation>} the record translated, or why it names none */
  private function original(mixed $sent): array
  {
    if ($sent === null) {
      return [null, []];
    }
    $original = is_array($sent) && array_is_list($sent) && count($sent) === 1 ? $sent[0] : $sent;
    $address = is_array($original) ? $original['@id'] ?? null : $original;
    $record = is_string($address) ? $this->targets->at($address) : null;
    $read = $record !== null && ($this->reads)($record);

    return $read ? [$record->id, []]
      : [null, [Violation::stated('translationOfWork', 'not the address of one record')]];
  }

  /** @return array<string, mixed> field key to the value as sent: none for the spine
      or for what is computed at emit */
  private function fieldsOf(Collection $collection, string $property, mixed $value): array
  {
    $type = $this->profile->byType($collection->type);
    /* An asset is read back as the feed spells it, since the file decides. */
    if ($property === '@type' && !in_array($value, $this->schema->emittedAs($type->name), true)) {
      throw MalformedValue::named('@type of ' . $collection->name, is_string($value) ? $value : 'a list');
    }
    if (in_array($property, self::SPINE, true) || ($property === 'inLanguage' && $type->locale->forks())) {
      return [];
    }
    $own = $this->schema->belongsTo($property, $type->name);
    $direct = array_find($type->fields(), fn (FieldDefinition $field): bool =>
      ($field->valueObject === null || ($field->valueObjectOf === null && $own))
      && $this->schema->propertyName($field->key) === $property);
    $carried = array_values(array_filter($type->fields(),
      fn (FieldDefinition $field): bool => $field->valueObjectOf === $property));
    if ($direct !== null && $carried !== []) {
      return $this->beside($collection, $direct, $carried, $value);
    }
    if ($direct !== null) {
      return $direct->writtenBy === WrittenBy::Derived ? [] : [$direct->key => $value];
    }

    return $carried === [] ? throw MalformedValue::named('property of ' . $collection->name, $property)
      : $this->flattened($collection, $carried, $value);
  }

  /** A property an edge and an object share, an event's `location`, read as
      `Feed\Properties` joins it: the object by its `@type` and the rest the
      edge's, each half written where it is sent, as an object's keys are, and
      both cleared by `null` or `[]`.
      @param non-empty-list<FieldDefinition> $carried
      @return array<string, mixed> */
  private function beside(Collection $collection, FieldDefinition $edge, array $carried, mixed $value): array
  {
    if (in_array($value, [null, []], true)) {
      $held = in_array($edge->key, array_column($collection->fields, 'key'), true);

      return [...($held ? [$edge->key => null] : []), ...$this->flattened($collection, $carried, null)];
    }
    $sent = is_array($value) && array_is_list($value) ? $value : [$value];
    $objects = array_values(array_filter($sent, fn (mixed $each): bool
      => is_array($each) && ($each['@type'] ?? null) === $carried[0]->valueObject));
    $targets = array_values(array_filter($sent, fn (mixed $each): bool => !in_array($each, $objects, true)));
    $one = fn (array $values): mixed => count($values) === 1 ? $values[0] : $values;

    return [...($targets === [] ? [] : [$edge->key => $one($targets)]),
      ...($objects === [] ? [] : $this->flattened($collection, $carried, $one($objects)))];
  }

  /** `Feed\JsonLd`'s assembly in reverse: one nested object back into the fields it was assembled
      from, a key no field of this property carries being the one its object
      shares with the type's other amounts (an invoice's currency). A `null`
      clears the keys the collection carries, since a key it does not is no
      field of it, as sending one would be told.
      @param non-empty-list<FieldDefinition> $carried the type's fields of this property
      @return array<string, mixed> */
  private function flattened(Collection $collection, array $carried, mixed $value): array
  {
    if ($value === null) {
      return array_fill_keys(array_values(array_intersect(array_column($carried, 'key'),
        array_column($collection->fields, 'key'))), null);
    }
    /* Counters stand as a list, one per class, and each is computed, so none needs telling apart. */
    if (is_array($value) && array_is_list($value) && $carried[0]->fixed !== []) {
      return array_merge(...array_map(fn (mixed $one): array => $this->flattened($collection, $carried, $one), $value));
    }
    $object = (string) $carried[0]->valueObject;
    if (!is_array($value) || array_is_list($value)) {
      throw MalformedValue::notA('a ' . $object, (string) $carried[0]->valueObjectOf);
    }
    $shared = array_filter($this->profile->byType($collection->type)->fields(), fn (FieldDefinition $field): bool =>
      $field->valueObject === $object && $field->valueObjectOf === null);
    /* A fixed key reads as every document states it, a counter's `ViewAction`, and a count as nothing sent. */
    $fields = [];
    foreach (array_diff_key($value, ['@type' => true, ...$carried[0]->fixed]) as $key => $inner) {
      $field = array_find([...$carried, ...$shared],
        fn (FieldDefinition $field): bool => $field->valueObjectKey === $key)
        ?? throw MalformedValue::named('key of ' . $object, (string) $key);
      $fields += $field->writtenBy->isStored() ? [$field->key => $inner] : [];
    }

    return $fields;
  }
}
