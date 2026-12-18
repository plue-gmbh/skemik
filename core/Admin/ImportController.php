<?php

declare(strict_types=1);

namespace Admin;

use Auth\Account;
use Auth\Authorizer;
use Auth\Capability;
use Auth\Session;
use Domain\Entity;
use Domain\EntityId;
use Domain\Exceptions\ForbiddenTransition;
use Domain\Exceptions\MalformedValue;
use Domain\Exceptions\ValueTaken;
use Domain\Locale;
use Domain\Props;
use Domain\Reason;
use Domain\Relation;
use Domain\Slug;
use Domain\Violation;
use Http\Csrf;
use Http\Request;
use Http\Response;
use Http\Upload;
use Ingest\Payload;
use Ingest\Table;
use Ingest\TableRefused;
use Ingest\TableRow;
use Ingest\Values;
use Profile\Profile;
use Profile\Validator;
use Storage\Collection;
use Storage\EntityRepository;
use Storage\SettingStore;
use Storage\Transaction;
use Support\Clock;
use Support\Uuid;
use Support\Words;

/* `POST /c/{collection}/import`, and the template under it: new records from a spreadsheet, for a colleague
   who writes the collection. The way in for an organisation whose members stand in a sheet and who writes no
   script. Each row lands as a draft and as nothing else, since custody never arrives with the values, and a
   row naming an address is refused, so an export sent back doubles nothing. A row is checked as a key's
   write is (`Ingest\Values`, `Profile\Validator`) and saved under the colleague's name. Every row is checked
   before one is written, and all are written in one transaction, so a sheet lands whole or not at all and
   one answer names every misfit. It is not beside Export, whose dump it could not take back. A sheet of new
   rows sent twice is every row twice: a draft is never matched to a record that stands. */
final readonly class ImportController
{
  /** @param Values $values a row's, read as the colleague sending it reads their targets */
  public function __construct(
    private CollectionController $collections,
    private Authorizer $authorizer,
    private Table $table,
    private Values $values,
    private Validator $validator,
    private Showing $showing,
    private EntityRepository $entities,
    private Profile $profile,
    private SettingStore $settings,
    private Session $session,
    private Uuid $uuid,
    private Clock $clock,
    private Csrf $csrf,
    private Words $words,
    private \PDO $db,
    private Transaction $transaction = new Transaction(),
  ) {}

  /* PHP's time limit is lifted, as for an export: stopped half-way, a long sheet would land nothing
     and say nothing. */
  public function take(Account $account, Request $request, string $slug): Response
  {
    $this->csrf->require($request);
    $collection = $this->collections->readable($account, $slug);
    $this->authorizer->requireHuman(Capability::WriteContent, $collection);
    function_exists('set_time_limit') && set_time_limit(0);
    $name = ['name' => $request->upload?->name ?? ''];
    try {
      $added = $this->added($collection, $this->locale($request->form('locale')), $this->text($request->upload));
      $this->session->keep('imported', $this->words->count('import', 'added', $added));
    } catch (UploadRefused $refused) {
      $this->session->keep('misfits', $refused->getMessage());
    } catch (ImportRefused $refused) {
      $this->session->keep('misfits', implode("\n", [$this->words->get('import.refused', $name),
        ...$this->said($collection, $refused->misfits)]));
    }

    return Response::redirect('/c/' . $collection->slug->value);
  }

  /* What a sheet is filled in under, which the collection's own table is not: that one names each
     record's address, and a row naming one is refused. */
  public function template(Account $account, string $slug): Response
  {
    $collection = $this->collections->readable($account, $slug);
    $this->authorizer->requireHuman(Capability::WriteContent, $collection);
    $template = $this->table->template($collection, new Locale($this->words->language));

    return new Response(200, $template, ['Content-Type' => 'text/csv; charset=utf-8',
      'Content-Disposition' => 'attachment; filename="' . $collection->slug->value . '.csv"']);
  }

  /* The locale the view is filtered by, else the install's first, as a record made on the screen takes it. */
  private function locale(?string $tag): Locale
  {
    $locales = $this->settings->locales();

    return $tag === null ? $locales[0] : array_find($locales, fn (Locale $locale): bool => $locale->tag === $tag)
      ?? throw MalformedValue::because(Reason::UnheldLocale, ['tag' => $tag]);
  }

  private function text(?Upload $upload): string
  {
    $said = ['name' => $upload?->name ?? '', 'limit' => $this->words->size(Upload::limit())];
    $refusal = match (true) {
      $upload === null, $upload->error === UPLOAD_ERR_NO_FILE => 'media.none',
      in_array($upload->error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) => 'media.too_large',
      $upload->error !== UPLOAD_ERR_OK, !is_uploaded_file($upload->path) => 'media.failed',
      default => null,
    };
    if ($refusal !== null || $upload === null) {
      throw UploadRefused::because($this->words->get((string) $refusal, $said));
    }

    return (string) file_get_contents($upload->path);
  }

  /** @return int the records added, all of the sheet's rows or none */
  private function added(Collection $collection, Locale $locale, string $text): int
  {
    try {
      $rows = $this->table->rows($collection, $locale, $text);
    } catch (TableRefused $refused) {
      throw new ImportRefused([$refused->violations[0]->field === '' ? 0 : 1 => $refused->violations]);
    }
    $drafts = [];
    $misfits = [];
    foreach ($rows as $row) {
      [$draft, $edges, $violations] = $this->drafted($collection, $locale, $row);
      $drafts[$row->number] = [$draft, $edges];
      foreach ($violations as $violation) {
        $misfits[$row->line($violation)][] = $violation;
      }
    }
    ImportRefused::unless($misfits);
    $this->transaction->run($this->db, fn () => ImportRefused::unless($this->taken($drafts)));

    return count($drafts);
  }

  /** A value already held is known only once the rows before it are written, a number two rows share
      among them, so each save is tried and the transaction decides.
      @param array<int, array{Entity, list<Relation>}> $drafts by row
      @return array<int, list<Violation>> the rows a held value refuses */
  private function taken(array $drafts): array
  {
    $misfits = [];
    foreach ($drafts as $number => [$draft, $edges]) {
      try {
        $this->entities->save($draft, $edges);
      } catch (ValueTaken $taken) {
        $misfits[$number] = [$taken->violation];
      }
    }

    return $misfits;
  }

  /** A row as the draft it lands as, named as a key's new record is, and what does not fit of it.
      @return array{Entity, list<Relation>, list<Violation>} */
  private function drafted(Collection $collection, Locale $locale, TableRow $row): array
  {
    $type = $this->profile->byType($collection->type);
    $now = $this->clock->now()->format(Clock::STORED);
    $draft = new Entity(new EntityId($this->uuid->generate()), $type->url(), $locale,
      Slug::unnamed($type->name, $now), new Props([]), $now, $now);
    [$stored, $relations, $unread] = $this->read($collection, $draft, $row);
    $payload = new Payload($type, $locale, $stored, $relations, $unread, language: $row->language);
    $written = $payload->onto($draft);
    $named = $written->withProps(new Props($type->named([], $written->props->document())));
    $edges = $payload->edges($draft, []);
    /* A cell refused or unread is said once, and not again as the value its record then lacks. */
    $unfit = array_column([...$row->misfits, ...$unread], 'field');
    $checked = array_filter($this->validator->check($type, $named->props->document(), $edges),
      fn (Violation $violation): bool => !in_array($violation->field, $unfit, true));
    $violations = [...$row->misfits, ...$payload->refusedOn($draft), ...$checked, ...$this->showing->kept($named)];
    $slug = Slug::from((string) $named->props->string($type->namedBy()), $named->slug->value);

    return [$named->withSlug($slug), $edges, $violations];
  }

  /** Cell by cell, so what cannot be read names its own column. A file of this install's own is refused
      here, in its cell, since only an upload writes its address.
      @return array{array<string, string|int|float|bool|array<array-key, mixed>|null>,
        array<string, list<Relation>>, list<Violation>} the values, the edges by predicate, and what was not read */
  private function read(Collection $collection, Entity $draft, TableRow $row): array
  {
    $stored = [];
    $relations = [];
    $unread = [];
    foreach ($row->values as $key => $sent) {
      try {
        $held = $this->values->stored($collection, [$key => $sent]);
        $draft->withProps(new Props($held));
        $stored += $held;
        $relations += $this->values->relations($collection, $draft->id, [$key => $sent]);
      } catch (MalformedValue $refusal) {
        $unread[] = $this->unread($key, $refusal, $this->table->prefix($draft->locale));
      } catch (ForbiddenTransition) {
        $unread[] = Violation::stated($key, $this->words->get('failure.file_kept',
          ['field' => (string) array_search($key, $this->table->columns($collection), true)]));
      }
    }

    return [$stored, $relations, $unread];
  }

  /* A refusal as its reason, which the screen words, and an address in it as its cell spelt it. One
     without a reason is a sentence no sheet is known to raise, kept as it was said. */
  private function unread(string $key, MalformedValue $refusal, string $prefix): Violation
  {
    return $refusal->reason === null ? Violation::stated($key, str_replace($prefix, '', $refusal->getMessage()))
      : new Violation($key, $refusal->reason, str_replace($prefix, '', $refusal->values));
  }

  /** Each misfit once, with every row it stands in, since a date written the German way is the same
      misfit three hundred times. One in a row's key or an edge's word names that part's column. A line
      break a cell held is a space here, since each misfit is one line.
      @param array<int, list<Violation>> $misfits by row
      @return list<string> */
  private function said(Collection $collection, array $misfits): array
  {
    $names = array_flip($this->table->columns($collection));
    $rows = [];
    foreach ($misfits as $number => $violations) {
      foreach ($violations as $violation) {
        $part = $violation->field . '.' . ($violation->values['key'] ?? '');
        $column = $names[$part] ?? $names[$violation->field] ?? $violation->field;
        $rows[$column][Reasons::worded($this->words, $violation)][$number] = $number;
      }
    }
    $lines = [];
    foreach ($rows as $column => $reasons) {
      foreach ($reasons as $reason => $numbers) {
        ksort($numbers);
        $line = isset($numbers[0]) ? (string) $reason : $this->words->get('import.misfit',
          ['rows' => $this->ranges($numbers), 'column' => (string) $column, 'reason' => (string) $reason]);
        $lines[] = (string) preg_replace('/\s+/u', ' ', $line);
      }
    }

    return $lines;
  }

  /** Rows that follow each other as one span, `2–301`.
      @param array<int, int> $numbers ascending */
  private function ranges(array $numbers): string
  {
    $spans = [];
    foreach ($numbers as $number) {
      $last = array_key_last($spans);
      $follows = $last !== null && $spans[$last][1] === $number - 1;
      $spans[$follows ? $last : count($spans)] = [$follows ? $spans[$last][0] : $number, $number];
    }

    return implode(', ', array_map(fn (array $span): string => $span[0] === $span[1] ? (string) $span[0]
      : $span[0] . '–' . $span[1], $spans));
  }
}
