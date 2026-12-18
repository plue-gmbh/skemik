<?php

declare(strict_types=1);

namespace Feed;

use Domain\Entity;
use Domain\Locale;
use Profile\Profile;
use Storage\Collection;
use Storage\EntityRepository;
use Storage\Query;
use Support\Markup;
use Support\Words;
use Support\Zip;

/* A collection's list as its screen narrows it, written into one box: every record as a row of one table,
   and each as the document, page and text its own address serves, since a list of links is of no use away
   from the install. The table is spelt as the taker's spreadsheet program opens it (`Csv`). A link goes to
   the install and not to a file beside it, as the dump's does (`Export`), since a narrowed box seldom holds
   what a record points at. What leaves is `PublicFilter`'s answer, under the taker's read scope. */
final readonly class ListExport
{
  public function __construct(
    private Documents $documents,
    private Columns $columns,
    private EntityRepository $entities,
    private PublicFilter $filter,
    private Profile $profile,
    private Words $words,
  ) {}

  /** The table waits outside memory until it is whole, and the serialisers are a page's, as the dump's are.
      @param Locale $locale the language a record answering in every one is written in; a work is in its own */
  public function write(Zip $box, Collection $held, Query $query, Locale $locale): void
  {
    $everywhere = $this->profile->byType($held->type)->locale->answersOnEveryLocale();
    $table = Zip::held();
    Zip::hold($table, $this->formats($locale)['csv']->header($held));
    $page = 0;
    do {
      $page++;
      $members = $this->entities->list($query->onPage($page));
      $formats = [];
      foreach ($members as $member) {
        $read = $everywhere ? $locale : $member->locale;
        $formats[$read->tag] ??= $this->formats($read);
        $this->put($box, $member, $held, $formats[$read->tag], $read);
        Zip::hold($table, $formats[$read->tag]['csv']->rows([$member], $held));
      }
    } while (count($members) === $query->perPage);
    $box->addStream($held->slug->value . '.csv', $table);
    $box->close();
  }

  /** @param array{jsonld: JsonLd, html: Html, md: Markdown, csv: Csv} $formats */
  private function put(Zip $box, Entity $member, Collection $held, array $formats, Locale $read): void
  {
    foreach (['jsonld', 'html', 'md'] as $format) {
      $box->add($format . '/' . $read->tag . '/' . $member->slug->value . '.' . $format,
        $formats[$format]->record($member, $held));
    }
  }

  /** @return array{jsonld: JsonLd, html: Html, md: Markdown, csv: Csv} */
  private function formats(Locale $locale): array
  {
    $document = $this->documents->in($locale, $this->filter)->remembering();
    $prefix = $this->documents->prefix($locale);
    $screen = new Locale($this->words->language);

    return ['jsonld' => $document,
      'html' => new Html($document, Address::linked($prefix, '.html'), $locale,
        new Markup(words: $this->words->in($locale->tag))),
      'md' => new Markdown($document, Address::linked($prefix, '.md')),
      'csv' => new Csv($document, Address::inTable($prefix), $this->filter, $this->columns,
        Csv::separator($screen), Csv::decimal($screen))];
  }
}
