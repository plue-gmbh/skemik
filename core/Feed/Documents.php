<?php

declare(strict_types=1);

namespace Feed;

use Domain\Entity;
use Domain\Locale;
use Profile\Profile;
use Profile\SchemaOrg;
use Storage\CollectionStore;
use Storage\EntityRepository;
use Storage\RelationRepository;
use Support\Clock;
use Support\Markup;
use Support\Words;

/* The document every format is written from, for one caller's reading in one language: the address, the
   dump and a list taken from its screen each build theirs here, so none of them can read past the gates
   another keeps. What differs is how a format writes its links (`Address`), which each chooses itself. */
final readonly class Documents
{
  public function __construct(
    private Profile $profile,
    private SchemaOrg $schema,
    private EntityRepository $entities,
    private RelationRepository $relations,
    private CollectionStore $collections,
    private Words $words,
    private Clock $clock,
    private string $origin,
  ) {}

  public function in(Locale $locale, PublicFilter $filter, ?Markup $markup = null): JsonLd
  {
    $held = $this->collections->all();
    $addresses = new Addresses($this->profile, $this->entities, $filter, $locale, $this->origin, $held);
    $derived = new Derivations($this->profile, $this->schema, $this->entities, $this->relations,
      fn (Entity $row): bool => $addresses->collectionOf($row) !== null, $filter->readings($held), $this->clock);

    return new JsonLd($this->profile->worded($this->words->fields($locale->tag)), $this->schema, $this->entities,
      $this->relations, $filter, $locale, $this->origin, $addresses, $derived, markup: $markup);
  }

  /* What an address of this language starts with. */
  public function prefix(Locale $locale): string
  {
    return $this->origin . '/feed/' . $locale->tag . '/';
  }
}
