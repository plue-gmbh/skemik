<?php

declare(strict_types=1);

namespace Admin;

use Auth\Account;
use Auth\Authorizer;
use Auth\Capability;
use Auth\Session;
use Domain\ActionType;
use Domain\Locale;
use Domain\Props;
use Feed\Export;
use Feed\ListExport;
use Http\Csrf;
use Http\Request;
use Http\Response;
use Storage\ActivityLog;
use Storage\Collection;
use Storage\EntityRepository;
use Storage\InstallItem;
use Storage\InstallObject;
use Storage\Query;
use Storage\RateLimit;
use Storage\SettingStore;
use Support\Clock;
use Support\Uuid;
use Support\Words;
use Support\Zip;

/* `POST /c/{collection}/export`, from under the list for every role: the records the screen counts there,
   narrowed or all, on every page of it. It runs the screen's own query (`QueryBar`) and not the feed's
   address, which cannot ask for each language of a work, so the box holds the number the link stands beside.
   A line of the owner's log as a dump is, since a whole collection must not leave quietly, written before
   the box is, so a download given up is logged too. */
final readonly class ListExportController
{
  private const SLOTS = 3;

  public function __construct(
    private CollectionController $collections,
    private Authorizer $authorizer,
    private QueryBar $bar,
    private ListExport $export,
    private EntityRepository $entities,
    private SettingStore $settings,
    private ActivityLog $log,
    private Uuid $uuid,
    private Clock $clock,
    private Csrf $csrf,
    private RateLimit $runs,
    private Session $session,
    private Words $words,
    private string $data,
  ) {}

  /* Every role may take one and a whole one reads its collection, so an account starts thirty an hour. */
  public function take(Account $account, Request $request, string $slug): Response
  {
    $this->csrf->require($request);
    $this->authorizer->requireHuman(Capability::ExportHoldings);
    $held = $this->collections->readable($account, $slug);
    if (!$this->runs->hit('list:' . $account->id)) {
      return $this->refused($held, 'sheet.export_too_many');
    }

    return $this->leave($account, $held, $request);
  }

  private function leave(Account $account, Collection $held, Request $request): Response
  {
    $query = $this->bar->query($account,
      $request->without('page')->with('per_page', (string) Query::MAX_PER_PAGE), $held);
    if ($query === null) {
      return Response::redirect('/c/' . $held->slug->value);
    }
    $lock = $this->slot();
    if ($lock === null) {
      return $this->refused($held, 'sheet.export_busy');
    }
    $this->record($account, $held, $this->entities->count($query));
    $locale = $this->locale($request->query('locale'));
    $now = $this->clock->wall();

    return Response::box('skemik-' . $held->slug->value . '-' . $now->format('Y-m-d'), $now,
      function (Zip $box) use ($held, $query, $locale, $lock): void {
        $this->export->write($box, $held, $query, $locale);
        fclose($lock);
      });
  }

  /** One of three across the install, held until the box has left and let go by PHP where the download is given
      up: a list holds a PHP worker while it is written, and every domain of a webspace shares the few it has.
      In the data folder, as the dump's lock is. Null where all three are held.
      @return resource|null */
  private function slot()
  {
    foreach (range(1, self::SLOTS) as $slot) {
      $lock = fopen($this->data . '/list-' . $slot . '.lock', 'c');
      if ($lock !== false && flock($lock, LOCK_EX | LOCK_NB)) {
        return $lock;
      }
      $lock === false || fclose($lock);
    }

    return null;
  }

  /* Said over the list, where the download was asked for. */
  private function refused(Collection $held, string $sentence): Response
  {
    $this->session->keep('misfits', $this->words->get($sentence));

    return Response::redirect('/c/' . $held->slug->value);
  }

  /* The language the view is narrowed to, else the install's first, as its feed panel reads it. */
  private function locale(?string $tag): Locale
  {
    $locales = $this->settings->locales();

    return array_find($locales, fn (Locale $each): bool => $each->tag === $tag) ?? $locales[0];
  }

  private function record(Account $account, Collection $held, int $records): void
  {
    $this->log->record(ActionType::Create, new InstallObject(InstallItem::Dump, $this->uuid->generate()),
      new Props(['person' => $account->person->value, 'records' => $records, 'files' => 0,
        'formats' => Export::FORMATS, 'scope' => basename($held->type), 'list' => $held->slug->value]));
  }
}
