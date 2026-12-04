<?php

declare(strict_types=1);

namespace Admin;

use Http\Request;
use Storage\Query;

/* What a collection's list was asked, as the query bar's offer reads it (`QueryChoices`). A choice is
   offered where a row holds it within what narrows already, the search among that, less the choice's
   own parameter, since a second value of a field widens. Where nothing else narrows, the rows are the
   whole type's, which `Storage\Counts` reads down its indexes as for an unnarrowed list. */
final readonly class Asked
{
  /** @var array<string, string> what narrows, by parameter */
  private array $narrowing;

  /** @param array<string, string> $narrowing by parameter (`QueryBar::narrowing`)
      @param ?Query $query the list's, null where nothing asked passes the reader's filter */
  public function __construct(public Request $request, private ?Query $query, array $narrowing)
  {
    /* Each language's row is every row, and a search narrows as a filter does. */
    $this->narrowing = array_filter([...array_diff_assoc($narrowing, ['locale' => QueryBar::EACH]),
      'q' => (string) $request->query('q')], fn (string $value): bool => $value !== '');
  }

  /* An unnarrowed list, whose choices are the whole type's: the ones a chip takes its word from. */
  public static function nothing(): self
  {
    return new self(new Request('GET', ''), null, []);
  }

  public function narrows(string $parameter): bool
  {
    return isset($this->narrowing[$parameter]);
  }

  public function whole(string $parameter): bool
  {
    return array_diff_key($this->narrowing, [$parameter => true]) === [];
  }

  /* The rows a choice of these keys is counted in; null where there are none to count. */
  public function beside(string ...$keys): ?Query
  {
    return $this->query?->beside(...$keys);
  }
}
