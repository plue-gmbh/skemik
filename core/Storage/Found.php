<?php

declare(strict_types=1);

namespace Storage;

use Domain\EntityId;
use Domain\Exceptions\MalformedValue;
use Profile\Profile;

/* What the rows a query finds hold, for the query bar's choices: once a list is narrowed, a choice
   none of its rows holds would lead to an empty list. `Counts` reads the whole type down its indexes,
   which no narrowing follows, so these read the rows found, led from the word table under a search as
   the list is (`Query::from`). The rows are found once to a read, since finding them is the cost: a
   date's filter weighs every row of the type. The caller hands the query less a group's own field
   (`Query::beside`), since a second value of a field widens. */
final readonly class Found
{
  private const ROWS = 'found f cross join entity e on e.id = f.id';

  public function __construct(private \PDO $db, private Profile $profile, private EntityRepository $entities,
    private Counts $counts) {}

  /** The statuses for `status`, the languages for `locale`, else every token of a field key, a
      repeated one's each, every key asked in the one read.
      @param list<string> $keys
      @return array<string, list<string>> by key, the most held first; a key no row holds is absent */
  public function held(Query $query, array $keys): array
  {
    $arms = [];
    $paths = [];
    foreach ($keys as $at => $key) {
      $value = match (true) {
        $key === 'status' => StatusNow::STATUS . ' as value from ' . self::ROWS,
        $key === 'locale' => 'e.locale as value from ' . self::ROWS,
        Columns::holds($query->type, $key) => 'e.' . Columns::of($key) . ' as value from ' . self::ROWS,
        default => 'v.value from ' . self::ROWS . ", json_each(e.props, :held$at) v where v.type = 'text'",
      };
      $paths += str_contains($value, ":held$at") ? ["held$at" => '$.' . $key] : [];
      $arms[] = "select $at as at, value, count(*) as times from (select $value) where value is not null"
        . ' group by value';
    }
    $held = [];
    foreach ($this->read('select at, value from (' . implode(' union all ', $arms)
      . ') order by times desc, value', $query, $paths) as [$at, $value]) {
      $held[$keys[(int) $at]][] = (string) $value;
    }

    return $held;
  }

  /** The records the rows found point at through a predicate, as `Counts::targets` answers of the
      whole type: each with the rest of its translation group, and none where the works pass the bound.
      @return list<EntityId> */
  public function targets(Query $query, string $predicate, ?int $few): array
  {
    $works = array_column($this->read('select distinct coalesce(t.translation_of, t.id) from found f'
      . ' cross join relation p on p.subject_id = f.id and p.predicate = :pointing'
      . ' cross join entity t on t.id = p.object_id and t.deleted_at is null limit cast(:at_most as integer)',
      $query, ['pointing' => $predicate, 'at_most' => (string) ($few === null ? -1 : $few + 1)]), 0);

    return $works === [] || ($few !== null && count($works) > $few) ? [] : $this->counts->members($works);
  }

  /** Which of the ranges the query's filter on the key asks some row found meets, each by its place
      among those asked: a date's every choice in one read, where a count each read the rows per choice.
      @return list<int> */
  public function ranges(Query $query, string $key): array
  {
    $type = $this->profile->byType($query->type);
    $field = $type->field($key) ?? throw MalformedValue::named('field of ' . $type->name, $key);
    $index = (int) array_search($key, array_keys($query->filters), true);
    $computed = Computed::holds($field) ? Computed::value($field, ":k$index") : null;

    return array_map(intval(...), array_column($this->read('select distinct v.key from ' . self::ROWS . ', '
      . Range::met($field, $index, $computed), $query), 0));
  }

  /** The rows are found in a query of their own, read as `found`: their clauses name `locale` and
      `type` bare, which a second `entity` or a `json_each` beside them holds too.
      @param array<string, string> $more what the read names beside the query's own
      @return list<list<string|int|null>> */
  private function read(string $sql, Query $query, array $more = []): array
  {
    $type = $this->profile->byType($query->type);
    $statement = $this->db->prepare('with found as materialized (select e.id from ' . $query->from()
      . ' where ' . $query->where($type) . ') ' . $sql);
    $statement->execute([...$this->entities->bindings($query, $type), ...$more]);

    return $statement->fetchAll(\PDO::FETCH_NUM);
  }
}
