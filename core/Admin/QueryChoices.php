<?php

declare(strict_types=1);

namespace Admin;

use Auth\Account;
use Auth\Authorizer;
use Domain\Entity;
use Domain\Locale;
use Domain\Status;
use Feed\FeedRequest;
use Http\Request;
use Profile\Cardinality;
use Profile\FieldKind;
use Profile\MediaKind;
use Profile\Profile;
use Profile\Seed\Terms;
use Storage\Collection;
use Storage\CollectionStore;
use Storage\Found;
use Storage\Range;
use Storage\SettingStore;
use Support\Words;

/* The choices the query bar offers, each spelled as the address takes it (`QueryBar`).
   Only what the rows hold is offered, within what narrows already (`Asked`), so no choice shows an
   empty view: a status, a language, a select's options, the countries, currencies or languages most
   held, the library's files by kind, through a term field every term, and through any other reference
   its targets while they stay few, since a select of every customer is no select. Language leaves the
   labelled things, since one answers on every locale route, and on works first offers every record as
   its own row. Nothing says a group was left out: the address still filters, and the search reaches a
   target's name (`Storage\Search`). A date offers the days around today that rows hold. A choice adds
   to what narrows already (`offered`). */
final readonly class QueryChoices
{
  public function __construct(
    private Authorizer $authorizer,
    private CollectionStore $collections,
    private ChoicesHeld $held,
    private Found $found,
    private SettingStore $settings,
    private Rows $rows,
    private Profile $profile,
    private Terms $terms,
    private Words $words,
    private QueryBar $bar,
  ) {}

  /**
   * @param list<Column> $columns
   * @return list<Filter> in the order the select groups them
   */
  public function filters(Account $account, Collection $collection, array $columns, Asked $asked): array
  {
    $outside = $this->authorizer->readsAsPublic($account, $collection->type);
    $held = $this->held->tokens($account, $collection, $columns, $asked);
    $filters = $outside ? [] : $this->statuses($collection, $held['status'] ?? []);
    $mode = $this->profile->byType($collection->type)->locale;
    $locales = $mode->narrowsByLanguage() ? $held['locale'] ?? [] : [];
    sort($locales);
    $group = $this->words->get('query.locale_group');
    foreach (count($locales) > 1 ? [...($mode->forks() ? [QueryBar::EACH] : []), ...$locales] : [] as $tag) {
      $filters[] = new Filter($group, 'locale', $tag,
        $tag === QueryBar::EACH ? $this->words->get('query.locale_each') : $tag);
    }
    $pointed = $this->held->targets($account, $collection, $columns, $asked);
    foreach ($columns as $column) {
      $filters = [...$filters, ...match (true) {
        $column->field->list !== null => $this->listed($collection, $column, $held[$column->field->key] ?? []),
        $column->field->kind === FieldKind::Select => $this->options($collection, $column,
          $held[$column->field->key] ?? []),
        isset($pointed[$column->parameter]) => $this->targets($collection, $column, $pointed[$column->parameter]),
        $column->field->key === ChoicesHeld::FORMAT => $this->kinds($column, $held[ChoicesHeld::FORMAT] ?? []),
        in_array($column->field->kind, Range::DATES, true) => $this->days($account, $collection, $column, $asked),
        default => [],
      }];
    }

    return $filters;
  }

  /** The whole type's choices of what narrows, which a chip takes its word from: read within the
      narrowing, a kind of file chosen fell apart into its formats wherever the list came out empty.
      A date's are left out, its chip being worded by the address alone (`QueryBar::SAID`), as a status's is.
      @param list<Column> $columns
      @return list<Filter> */
  public function chosen(Account $account, Collection $collection, array $columns, Asked $asked): array
  {
    $narrowing = array_values(array_filter($columns, fn (Column $column): bool
      => $asked->narrows($column->parameter) && !in_array($column->field->kind, Range::DATES, true)));

    return $narrowing === [] && !$asked->narrows('locale') ? []
      : $this->filters($account, $collection, $narrowing, Asked::nothing());
  }

  /** The choices still to make, each spelled with the values its field is narrowed to already, since a
      second value of a field finds either, as the feed reads a comma, and another field narrows further. A
      language stands alone, a collection being listed in one or in each. A choice made is not offered
      again, nor one past the values an address takes.
      @param list<Filter> $filters
      @return list<Filter> */
  public function offered(Request $request, array $filters): array
  {
    $offered = [];
    foreach ($filters as $filter) {
      $held = array_filter(explode(',', (string) $request->query($filter->parameter)), strlen(...));
      $values = explode(',', $filter->value);
      $joined = $filter->parameter === 'locale' ? $values : array_values(array_unique([...$held, ...$values]));
      if (array_diff($values, $held) !== [] && count($joined) <= FeedRequest::VALUES) {
        $offered[] = new Filter($filter->group, $filter->parameter, implode(',', $joined), $filter->word);
      }
    }

    return $offered;
  }

  /** Each target worded as its chip is, in the install's first language and ordered by that word,
      and where two in a group share a word, two runs of one course, each with its slug beside it,
      so the two choices differ.
      @param list<Entity> $targets
      @return list<Filter> */
  private function targets(Collection $collection, Column $column, array $targets): array
  {
    $group = $this->group($collection, $column);
    $locale = $this->settings->locales()[0];
    $collator = new \Collator($locale->tag);
    $collections = $this->collections->all();
    $words = array_map(fn (Entity $target): string => $this->rows->named($target, $locale), $targets);
    $repeated = array_filter(array_count_values($words), fn (int $times): bool => $times > 1);
    $filters = [];
    foreach ($targets as $index => $target) {
      $value = $this->spelt($column, $target, $collections);
      if ($value !== null) {
        $filters[] = new Filter($group, $column->parameter, $value,
          $words[$index] . (isset($repeated[$words[$index]]) ? ' · ' . $target->slug->value : ''));
      }
    }
    usort($filters, fn (Filter $one, Filter $other): int => (int) $collator->compare($one->word, $other->word));

    return $filters;
  }

  /** A target as the feed spells it and `Feed\Targets` reads it back: a term by its code and a
      record by its address; null for one of a type no collection holds, which has no address.
      @param list<Collection> $collections */
  private function spelt(Column $column, Entity $target, array $collections): ?string
  {
    if ($column->field->cardinality === Cardinality::T) {
      return $target->props->string('term_code');
    }
    $holder = array_find($collections, fn (Collection $each): bool => $each->type === $target->type);

    return $holder === null ? null : $holder->slug->value . '/' . $target->slug->value;
  }

  /** @param list<string> $held the statuses rows show, as a filter reads them
      @return list<Filter> */
  private function statuses(Collection $collection, array $held): array
  {
    $group = $this->words->get('query.status_group');
    $statuses = array_filter(Status::heldBy($this->profile->byType($collection->type)),
      fn (Status $status): bool => in_array($status->value, $held, true));

    return array_values(array_map(fn (Status $status): Filter => new Filter($group, 'status', $status->value,
      $this->words->get('status.' . $status->value)), $statuses));
  }

  /** The profile's options that rows hold, in the profile's order.
      @param list<string> $held
      @return list<Filter> */
  private function options(Collection $collection, Column $column, array $held): array
  {
    $group = $this->group($collection, $column);
    $options = array_intersect($column->field->options, $held);

    return array_values(array_map(fn (string $token): Filter => new Filter($group, $column->parameter, $token,
      $this->terms->word($column->field, $token, new Locale($this->words->language))), $options));
  }

  /** A country, currency or language the rows hold, named as a cell names it and ordered by that name.
      Past `MOST` only the most held are offered, since forty countries are no select and
      `?addressCountry=DE` filters as well.
      @param list<string> $held the most held first where there are more (`held`)
      @return list<Filter> */
  private function listed(Collection $collection, Column $column, array $held): array
  {
    $field = $column->field;
    $tokens = array_slice($held, 0, ChoicesHeld::MOST);
    $group = $this->group($collection, $column);
    $locale = new Locale($this->words->language);
    $filters = array_map(fn (string $token): Filter => new Filter($group, $column->parameter, $token,
      $this->terms->word($field, $token, $locale)), array_values(array_intersect($tokens, $field->choices())));
    $collator = new \Collator($locale->tag);
    usort($filters, fn (Filter $one, Filter $other): int => (int) $collator->compare($one->word, $other->word));

    return $filters;
  }

  /** A date's days and weeks around today that this reader's rows hold, spelled relative (`Storage\Range`),
      so the address keeps meaning the day it is read on and a question saved from it moves with the days.
      Every choice is asked as the date's one filter, in place of what the address asks of it, so one read
      says which of them rows meet.
      @return list<Filter> */
  private function days(Account $account, Collection $collection, Column $column, Asked $asked): array
  {
    $every = array_keys(QueryBar::DAYS);
    $query = $this->bar->query($account, $asked->request->with($column->parameter, implode(',', $every)),
      $collection);
    $met = $query === null ? [] : $this->found->ranges($query->beside(), $column->field->key);
    $held = array_intersect_key(QueryBar::DAYS, array_flip(array_map(fn (int $at): string => $every[$at], $met)));
    $group = $this->group($collection, $column);

    return array_map(fn (string $asked, string $word): Filter => new Filter($group, $column->parameter, $asked,
      $this->words->get($word)), array_keys($held), $held);
  }

  /** Each kind of the library's files its rows hold, as an organisation asks for its images and never its
      PNGs, spelled as the formats the kind's filter takes (`Profile\MediaKind`), under a group of its
      own, since the field's name says MIME type and the choices are none.
      @param list<string> $held
      @return list<Filter> */
  private function kinds(Column $column, array $held): array
  {
    $group = $this->words->get('media.kind');

    return array_map(fn (MediaKind $kind): Filter => new Filter($group, $column->parameter,
      implode(',', $kind->formats()), $this->words->get('media.kind.' . $kind->value)), MediaKind::finding($held));
  }

  /* A field called what the Status or Language group is called, as four types call
     theirs, names its collection beside it, so the two groups differ. */
  private function group(Collection $collection, Column $column): string
  {
    $own = [$this->words->get('query.status_group'), $this->words->get('query.locale_group')];

    return in_array($column->label, $own, true)
      ? $this->words->get('query.group', ['field' => $column->label, 'of' => $collection->name])
      : $column->label;
  }
}
