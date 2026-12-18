<?php

declare(strict_types=1);

namespace Admin;

use Auth\Account;
use Auth\Authorizer;
use Auth\Capability;
use Auth\Session;
use Domain\ActionType;
use Domain\Entity;
use Domain\Props;
use Feed\DumpSize;
use Feed\Export;
use Http\Csrf;
use Http\Request;
use Http\Response;
use Storage\ActivityLog;
use Storage\Collection;
use Storage\CollectionStore;
use Storage\InstallItem;
use Storage\InstallObject;
use Storage\RateLimit;
use Support\Clock;
use Support\Template;
use Support\Uuid;
use Support\Words;
use Support\Zip;

/* `GET /export` and `POST` to take one, `exportHoldings`, from the sidebar's foot for every role, since a
   dump is the reader's own screen serialised (`Feed\Export`). The screen says which types come out complete
   and which as the public reads them, since a scoped colleague assumes Export means all of it. Asked at
   `?size`, it says how large the box will be, uploads included; weighing is most of its wait, so it opens
   without. The box leaves as it is written: built first, a large one outlasted the host's gateway, filled
   the data folder and held every other tab of its colleague. One that PHP stops on the way does not open,
   since its directory stands at its end. Backup is a row of the Settings card and this is not: Backup is the
   holdings, Export a reading of them, and the manifest keeps the second from being mistaken for the first. */
final readonly class ExportController
{
  private const LOCK = 'export.lock';

  public function __construct(
    private Authorizer $authorizer,
    private Export $export,
    private string $data,
    private ActivityLog $log,
    private CollectionStore $collections,
    private Frame $frame,
    private Sidebar $sidebar,
    private Session $session,
    private Csrf $csrf,
    private RateLimit $runs,
    private Uuid $uuid,
    private Clock $clock,
    private Template $template,
    private Words $words,
  ) {}

  public function show(Account $account, Entity $person, Request $request): Response
  {
    $this->authorizer->requireHuman(Capability::ExportHoldings);
    $size = $this->export->measure($request->query('size') !== null);
    $entries = $this->sidebar->entries($account);
    $main = $this->template->render('pages/export', ['words' => $this->words, 'size' => $size,
      'about' => $size->bytes === null ? null : $this->words->size($size->bytes),
      'complete' => $this->names($account, $entries, false), 'public' => $this->names($account, $entries, true),
      'notice' => $this->session->take('export'), 'csrf' => $this->csrf->token()]);

    return $this->frame->around($account, $person, new Screen($this->words->get('export.title'), $main,
      FeedPanel::at($request, '/feed'), 'export', entries: $entries));
  }

  /* Every role may take one and each costs the install a full read of itself, so an account starts ten an
     hour and one box leaves at a time. It is logged before it leaves, so one given up is no quiet read. */
  public function take(Entity $person, Request $request): Response
  {
    $this->csrf->require($request);
    $account = $this->authorizer->requireHuman(Capability::ExportHoldings);
    if (!$this->runs->hit('export:' . $account->id)) {
      return $this->refused($this->words->get('export.too_many'));
    }
    /* Held until the box has left, and let go by PHP where the download is given up. In the data folder, not
       `staging/`, which an update leaves empty. */
    $lock = fopen($this->data . '/' . self::LOCK, 'c');
    if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
      return $this->refused($this->words->get('export.busy'));
    }
    $this->record($account, $person, $this->export->measure(false));
    $now = $this->clock->wall();

    return Response::box('skemik-export-' . $now->format('Y-m-d'), $now, function (Zip $box) use ($lock): void {
      $this->export->write($box);
      fclose($lock);
    });
  }

  private function refused(string $sentence): Response
  {
    $this->session->keep('export', $sentence);

    return Response::redirect('/export');
  }

  /** The collections with something to dump, as the sidebar counts them for this
      reader: those within the read scope, or those outside it as the public
      reads them; one with nothing in it is no line to read.
      @param list<SidebarEntry> $entries
      @return list<string> */
  private function names(Account $account, array $entries, bool $outside): array
  {
    $names = [];
    $all = $this->collections->all();
    foreach ($entries as $entry) {
      $held = array_find($all, fn (Collection $each): bool => $each->slug->value === $entry->slug);
      if ($entry->count > 0 && $held !== null && $this->authorizer->readsAsPublic($account, $held->type) === $outside) {
        $names[] = $entry->name;
      }
    }

    return $names;
  }

  private function record(Account $account, Entity $person, DumpSize $size): void
  {
    $scope = $account->read->stored();
    $this->log->record(ActionType::Create, new InstallObject(InstallItem::Dump, $this->uuid->generate()),
      new Props(['person' => $person->id->value, 'records' => $size->records, 'files' => $size->files,
        'formats' => Export::FORMATS, ...($scope === null ? [] : ['scope' => $scope])]));
  }
}
