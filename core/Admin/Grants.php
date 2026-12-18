<?php

declare(strict_types=1);

namespace Admin;

use Auth\Account;
use Auth\Grant;
use Auth\GrantCapability;
use Auth\GrantRepository;
use Auth\Token;
use Domain\Entity;
use Domain\EntityId;
use Domain\Status;
use Domain\Exceptions\EntityNotFound;
use Profile\Profile;
use Storage\Collection;
use Storage\CollectionField;
use Storage\CollectionStore;
use Storage\EntityRepository;
use Storage\Query;
use Support\Words;

/* The grants a collection's badges draw, each reviewed, and every rule in
   words. Only live tokens mark: an expired or revoked one draws nothing, or the
   badge would keep reporting an integration that has already stopped. A rule
   for a field the collection no longer carries has no column to stand on, so it
   is drawn on the collection's badge, marked stale. A rule's subject is named
   as a chip names its target: by its label where the reader reads it, else as
   missing, since the badge is drawn for every colleague who opens the
   collection and a name is the disclosure a record was not. A record's own
   badge reviews the rules bound to it alone and offers `set` and `read` on it,
   never `create`, which no record can bind. */
final readonly class Grants
{
  /* The marker the issue form writes the typed name over. */
  public const NAME = '{name}';

  public function __construct(
    private GrantRepository $grants,
    private LiveKeys $keys,
    private EntityRepository $entities,
    private CollectionStore $collections,
    private Rows $rows,
    private Profile $profile,
    private KeyFacts $facts,
    private Words $words,
    private Label $label = new Label(),
  ) {}

  /** @return array<string, list<GrantReview>> by field key, '' for the collection's own */
  public function reviews(Account $account, Collection $collection): array
  {
    $live = $this->keys->live();
    $carried = array_map(fn (CollectionField $field): string => $field->key, $collection->fields);
    $reviews = [];
    foreach ($this->grants->forCollection($collection->slug) as $rule) {
      $token = $live[$rule->tokenId] ?? null;
      if ($token !== null) {
        $anchor = in_array($rule->field, $carried, true) ? (string) $rule->field : '';
        $reviews[$anchor][] = $this->review($token, $rule, $this->short($rule, $account), $live);
      }
    }

    return $reviews;
  }

  /* The badge on one record's screen, for whoever issues: the rules bound to it. */
  public function record(Account $account, Collection $collection, Entity $record): Badge
  {
    $live = $this->keys->live();
    $reviews = [];
    foreach ($this->grants->forCollection($collection->slug) as $rule) {
      $token = $live[$rule->tokenId] ?? null;
      if ($token !== null && $rule->subject?->value === $record->id->value) {
        $reviews[] = $this->review($token, $rule, $this->short($rule, $account, '_record'), $live);
      }
    }

    return new Badge(null, $this->label->of($record, $this->profile->byType($record->type)), $reviews,
      $this->offers($account, $collection, null, $record->id), $record->id->value);
  }

  /**
   * Every anchor that draws a badge: the collection's own and those with grants
   * for everyone, and for an account that may issue, every anchor.
   *
   * @param list<Column> $columns
   * @return array<string, Badge> by field key, '' for the collection
   */
  public function badges(Account $account, Collection $collection, array $columns, bool $issues): array
  {
    $reviews = $this->reviews($account, $collection);
    $anchors = ['' => $collection->name];
    foreach ($columns as $column) {
      $anchors[$column->field->key] = $column->label;
    }
    $fielded = array_map(fn (GrantReview $review): string => $review->token->label,
      array_merge(...array_values(array_diff_key($reviews, ['' => true]))));
    $badges = [];
    foreach ($anchors as $key => $title) {
      $field = $key === '' ? null : (string) $key;
      if ($issues || $key === '' || isset($reviews[$key])) {
        $badges[$key] = new Badge($field, $title, $reviews[$key] ?? [],
          $issues ? $this->offers($account, $collection, $field) : [], fielded: $key === '' ? $fielded : []);
      }
    }

    return $badges;
  }

  /** @return list<GrantOffer> */
  private function offers(Account $account, Collection $collection, ?string $field,
    ?EntityId $subject = null): array
  {
    $public = in_array(Status::Published, Status::heldBy($this->profile->byType($collection->type)), true);
    /* A collection offers set whole, since a channel that creates its records
       corrects them too, and arranging, which is the collection's;
       a field or a record offers set on itself alone. */
    $offered = $field === null && $subject === null ? [GrantCapability::Create, GrantCapability::Set,
      GrantCapability::Read, GrantCapability::Arrange] : [GrantCapability::Set, GrantCapability::Read];

    $offers = [];
    foreach ($offered as $capability) {
      $read = $capability === GrantCapability::Read;
      $note = match (true) {
        $read && !$public && $subject === null => $this->words->get('grant.ungated',
          ['collection' => $collection->name]),
        $capability === GrantCapability::Create => $this->words->get('grant.graph'),
        $capability === GrantCapability::Arrange => $this->words->get('grant.arrange_note'),
        default => null,
      };
      $offers[] = new GrantOffer($capability, $subject === null ? $this->reaches($capability, $collection, $field)
        : $this->words->get('grant.offer_' . $capability->value . '_record'), $note,
        $read && $public ? $this->words->get('grant.unpublished_offer') : null);
    }

    return $offers;
  }

  /* A rule after its key's name and naming its collection, for where a key's rules on several stand together. */
  public function rule(Grant $rule, Account $account): string
  {
    return implode(' · ', [$this->does($rule, $account), ...$this->qualifiers($rule, $account)]);
  }

  /* An offer stands after its verb, so it names only what the verb reaches; a record's reaches the record alone. */
  private function reaches(GrantCapability $capability, Collection $collection, ?string $field): string
  {
    return $this->words->get('grant.offer_' . $capability->value . ($field === null ? '' : '_field'),
      ['collection' => $collection->name, 'field' => $field === null ? '' : $this->fieldLabel($collection, $field)]);
  }

  private function does(Grant $rule, Account $account): string
  {
    $collection = $this->collections->bySlug($rule->collection);

    return $this->words->get('grant.may_' . $this->verb($rule),
      ['collection' => $collection?->name ?? $rule->collection->value, ...$this->named($rule, $account)]);
  }

  /* A rule where its collection is named already, `_record` on the screen of the record it is bound to. */
  private function short(Grant $rule, Account $account, string $whole = '_subject'): string
  {
    $does = $this->words->get('grant.does_' . $this->verb($rule, $whole), $this->named($rule, $account));

    return implode(', ', [$does, ...$this->qualifiers($rule, $account)]);
  }

  /* A rule bound to one whole record names it in the sentence; one on a field of it names it after, as a
     qualifier, so a field and a record never need a sentence of their own. */
  private function verb(Grant $rule, string $whole = '_subject'): string
  {
    return $rule->capability->value . match (true) {
      $rule->field !== null => '_field',
      $rule->subject !== null => $whole,
      default => '',
    };
  }

  /** @return array{field: string, subject: string} */
  private function named(Grant $rule, Account $account): array
  {
    return ['field' => $rule->field === null ? ''
      : $this->fieldLabel($this->collections->bySlug($rule->collection), $rule->field),
      'subject' => $rule->subject === null ? '' : $this->subject($account, $rule->subject)];
  }

  /** @param array<string, Token> $live */
  private function review(Token $token, Grant $rule, string $does, array $live): GrantReview
  {
    $newer = array_find($live, fn (Token $other): bool => $this->keys->alike($other->label, $token->label)
      && strcmp($other->id, $token->id) > 0);

    return new GrantReview($token, $rule, $does,
      [$this->facts->issued($token), $this->facts->expiry($token), ...$this->facts->uses($token)],
      count($this->grants->forToken($token)) === 1,
      $newer === null ? null : $this->facts->replaced($token, $newer), $this->stale($rule));
  }

  /** A key's rules, one line per set of collections allowed the same, since a
      setup key holds four rules on every collection and a sentence each hides
      which collections it reaches, as a line each hides that they are all.
      @param list<Grant> $rules
      @return list<string> */
  public function lines(array $rules, Account $account): array
  {
    $lines = [];
    foreach ($rules as $rule) {
      $collection = $this->collections->bySlug($rule->collection);
      $lines[$collection?->name ?? $rule->collection->value][] = $this->short($rule, $account);
    }
    $alike = [];
    foreach ($lines as $name => $parts) {
      $alike[implode(' · ', $parts)][] = (string) $name;
    }

    return array_map(fn (string $does, array $names): string => $this->reach($names) . ': ' . $does,
      array_keys($alike), $alike);
  }

  /** @param list<string> $names */
  private function reach(array $names): string
  {
    $every = array_map(fn (Collection $collection): string => $collection->name, $this->collections->all());

    return array_diff($every, $names) === [] ? $this->words->get('grant.every_collection')
      : implode(', ', $names);
  }

  /** @return list<string> what narrows a rule: reading past the published, or one subject of a field's rule */
  private function qualifiers(Grant $rule, Account $account): array
  {
    return array_values(array_filter([$rule->unpublished ? $this->words->get('grant.unpublished') : '',
      $rule->subject === null || $rule->field === null ? '' : $this->words->get('grant.subject',
        ['subject' => $this->subject($account, $rule->subject)])]));
  }

  public function stale(Grant $rule): ?string
  {
    $collection = $this->collections->bySlug($rule->collection);
    $carried = $collection !== null && ($rule->field === null
      || array_any($collection->fields, fn (CollectionField $field): bool => $field->key === $rule->field));

    return $carried ? null
      : $this->words->get('grant.stale', ['what' => $rule->field ?? $rule->collection->value]);
  }

  private function fieldLabel(?Collection $collection, string $key): string
  {
    $defined = $collection === null ? null : $this->profile->byType($collection->type)->field($key);

    return $defined?->label ?? $key;
  }

  private function subject(Account $account, EntityId $id): string
  {
    try {
      $record = $this->entities->find($id);
    } catch (EntityNotFound) {
      $record = null;
    }
    if ($record === null || $record->deletedAt !== null || !$this->rows->readable($account, $record)) {
      return $this->words->get('cell.gone');
    }
    $type = $this->profile->byType($record->type);
    $label = $this->label->of($record, $type);
    /* Two courses of one name are told apart by their addresses, as a spreadsheet's cell is. Only what the
       reader reads counts, or the address would tell of a record they cannot see. */
    $called = $this->entities->list(new Query($type->name, [$type->namedBy() => [$label]], locale: $record->locale,
      perPage: Query::MAX_PER_PAGE));
    $alike = count(array_filter($called, fn (Entity $one): bool => $this->rows->readable($account, $one)));

    return $alike > 1 ? $label . ' (' . $record->slug->value . ')' : $label;
  }
}
