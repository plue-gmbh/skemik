<?php

declare(strict_types=1);

namespace Admin;

use Auth\Account;
use Auth\Authorizer;
use Domain\Entity;
use Domain\EntityId;
use Domain\TranslationGroup;
use Profile\Cardinality;
use Profile\FieldKind;
use Storage\Collection;
use Storage\Counts;
use Storage\EntityRepository;
use Storage\Found;
use Storage\SettingStore;

/* What a collection's rows hold of each group of choices the query bar offers (`QueryChoices`). A group
   nothing narrows beside is read of the whole type, down its indexes (`Storage\Counts`), as every group
   of an unnarrowed list is. Any other is read of the rows the list finds without the group's own field
   (`Asked`, `Storage\Found`): one read for the groups that count the same rows, one for each narrowed
   itself, and never one to a choice. Outside the reader's scope only what a public row holds, either way. */
final readonly class ChoicesHeld
{
  private const FEW = 20;
  public const MOST = 10;
  public const FORMAT = 'encoding_format';

  public function __construct(
    private Authorizer $authorizer,
    private EntityRepository $entities,
    private Counts $counts,
    private Found $found,
    private SettingStore $settings,
    private Rows $rows,
  ) {}

  /** What the rows hold of the status, the language, each select column and the library's formats: the
      whole type's where nothing narrows beside the group, a list's past `MOST` asked for the most held,
      else what the rows found hold, the most held first.
      @param list<Column> $columns
      @return array<string, list<string>> by `status`, `locale` and each asked field's key */
  public function tokens(Account $account, Collection $collection, array $columns, Asked $asked): array
  {
    $outside = $this->authorizer->readsAsPublic($account, $collection->type);
    /* Outside the scope the status is the reader's gate and no choice: counted beside it, a draft's values showed. */
    $parameters = [...($outside ? [] : ['status' => 'status']), 'locale' => 'locale', ...$this->selects($columns)];
    $whole = array_filter($parameters, $asked->whole(...));
    $held = $whole === [] ? [] : $this->counts->held($collection->type,
      array_values(array_diff(array_keys($whole), ['status', 'locale'])), $outside);
    foreach ($columns as $column) {
      $key = $column->field->key;
      if (isset($whole[$key]) && $column->field->list !== null && count($held[$key] ?? []) > self::MOST) {
        $held[$key] = $this->counts->most($collection->type, $key, $outside, self::MOST);
      }
    }

    return [...$held, ...$this->within(array_diff_key($parameters, $whole), $asked)];
  }

  /** What the rows found hold of each group: one read for the groups nothing narrows themselves, which
      count the same rows, and one for each that is narrowed, counted beside its own field.
      @param array<string, string> $parameters by key
      @return array<string, list<string>> every key, empty where no row holds one */
  private function within(array $parameters, Asked $asked): array
  {
    $own = array_keys(array_filter($parameters, $asked->narrows(...)));
    $shared = array_keys(array_diff_key($parameters, array_flip($own)));
    $held = array_fill_keys(array_keys($parameters), []);
    foreach (array_filter([...array_chunk($own, 1), $shared]) as $keys) {
      $query = $asked->beside(...$keys);
      $held = [...$held, ...($query === null ? [] : $this->found->held($query, $keys))];
    }

    return $held;
  }

  /** @param list<Column> $columns
      @return array<string, string> each select column's and the library's formats' key to its parameter */
  private function selects(array $columns): array
  {
    $selects = array_filter($columns, fn (Column $column): bool => $column->field->kind === FieldKind::Select
      || $column->field->key === self::FORMAT);

    return array_column(array_map(fn (Column $column): array => [$column->field->key, $column->parameter],
      $selects), 1, 0);
  }

  /** By the field's parameter, which is the edge's predicate: every term a term field holds, and any
      other reference's targets while they stay few, one record pointing at several as at one.
      @param list<Column> $columns
      @return array<string, list<EntityId>> a parameter no row points with is absent */
  private function pointing(Collection $collection, array $columns, bool $outside, Asked $asked): array
  {
    $edges = array_filter($columns, fn (Column $column): bool
      => in_array($column->field->kind, [FieldKind::Ref, FieldKind::Refs], true)
      && in_array($column->field->cardinality, [Cardinality::T, Cardinality::E], true));
    $whole = array_filter($edges, fn (Column $column): bool => $asked->whole($column->parameter));
    $predicates = fn (Cardinality $of): array => array_values(array_map(
      fn (Column $column): string => $column->parameter,
      array_filter($whole, fn (Column $column): bool => $column->field->cardinality === $of)));
    $ids = [...$this->counts->targets($collection->type, $predicates(Cardinality::T), $outside, null),
      ...$this->counts->targets($collection->type, $predicates(Cardinality::E), $outside, self::FEW)];
    foreach (array_diff_key($edges, $whole) as $column) {
      $query = $asked->beside($column->field->key);
      $ids[$column->parameter] = $query === null ? [] : $this->found->targets($query, $column->parameter,
        $column->field->cardinality === Cardinality::T ? null : self::FEW);
    }

    return array_filter($ids);
  }

  /** The records the rows point at, by the field's parameter, each in the reader's scope as a chip of it
      would be, and a work once for all its translations, since filtering by one finds edges to each
      (`Feed\Targets`).
      @param list<Column> $columns
      @return array<string, list<Entity>> */
  public function targets(Account $account, Collection $collection, array $columns, Asked $asked): array
  {
    $outside = $this->authorizer->readsAsPublic($account, $collection->type);
    $ids = $this->pointing($collection, $columns, $outside, $asked);
    $locales = $this->settings->locales();

    return array_map(fn (array $each): array => TranslationGroup::once(array_values(array_filter(
      $this->entities->byIds($each), fn (Entity $target): bool => $this->rows->readable($account, $target))),
      $locales), $ids);
  }
}
