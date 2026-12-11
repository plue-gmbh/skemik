<?php

declare(strict_types=1);

namespace Feed;

use Profile\FieldDefinition;
use Profile\Profile;
use Profile\SchemaOrg;
use Profile\TypeDefinition;
use Storage\Collection;

/* A collection's table header, which `Csv` writes and `Ingest\Table` reads back: each field under the
   name the address filters by, a value object's keys their own columns, so a spreadsheet is filled under
   the names a filter asks by and no second spelling is learnt. A key the address cannot ask, an event's
   online `url` beside the event's own (`FeedRequest::meant`), stands under its path as a refusal spells
   it, `location.url`. A type with a record per language states the row's language and its translations
   last, as its document does, whatever field shares the name. */
final readonly class Columns
{
  public function __construct(private Profile $profile, private SchemaOrg $schema) {}

  /** @param Collection $read the collection carrying only the fields this reader reads
      @return array<string, string> each column's name to the key a row holds its value under */
  public function of(Collection $read): array
  {
    $type = $this->profile->byType($read->type);
    $keys = array_filter(array_column($read->fields, 'key'), fn (string $key): bool => $type->field($key) !== null);
    $columns = ['@id' => '@id'];
    foreach ($keys as $key) {
      $columns[$this->name($type, $key)] = $key;
    }
    assert(count($columns) === count($keys) + 1, 'two fields of ' . $type->name . ' share a column');
    $spine = $type->locale->forks() ? JsonLd::SPINE : [];

    return [...$columns, ...array_combine($spine, $spine)];
  }

  private function name(TypeDefinition $type, string $key): string
  {
    $name = (string) $this->schema->parameterName($key);
    $shared = array_any($type->fields(), fn (FieldDefinition $other): bool
      => $other->key !== $key && $this->schema->parameterName($other->key) === $name);

    return $shared && $type->field($key)?->valueObject !== null ? $this->schema->spelt($type, $key) : $name;
  }
}
