<?php

declare(strict_types=1);

namespace Admin;

use Auth\Account;
use Auth\Authorizer;
use Auth\MailKind;
use Auth\Session;
use Domain\Entity;
use Domain\Locale;
use Http\Csrf;
use Http\Response;
use Storage\Collection;
use Storage\CollectionStore;
use Storage\SettingStore;
use Support\Template;
use Support\Words;

/* The chrome around every admin screen (`view/partials/frame.php`), built in
   one place for every screen that has one, since no screen chooses it: the
   sidebar and the install's sites, the account menu, the probes' line and the
   install's locales, around what the screen brings (`Admin\Screen`). The
   menu's name opens the account's person where the account reads it, since its
   name and picture are that record's. A screen
   opening on the sentence that a record is unknown answers 404 with it, since
   the address named nothing. */
final readonly class Frame
{
  public function __construct(
    private Sidebar $sidebar,
    private Probes $probes,
    private Session $session,
    private Rows $rows,
    private CollectionStore $collections,
    private Authorizer $authorizer,
    private SettingStore $settings,
    private Csrf $csrf,
    private Template $template,
    private Words $words,
    private ?string $appName,
  ) {}

  public function around(Account $account, Entity $person, Screen $screen): Response
  {
    $collections = $this->collections->all();

    return Response::html($this->template->render('partials/frame', ['words' => $this->words,
      'account' => $account, 'title' => $screen->title,
      'menu' => new AccountMenu($account, $person, $this->rows, $this->session,
        $this->mails($account, $collections)),
      'own' => $this->rows->opened($account, $person, $collections),
      'notice' => $screen->notice, 'space' => $this->probes->space(),
      'sites' => $this->sidebar->sites(), 'csrf' => $this->csrf->token(),
      'entries' => $screen->entries ?? $this->sidebar->entries($account), 'open' => $screen->open,
      'locale' => $this->settings->locales()[0]->tag, 'main' => $screen->main,
      'locales' => array_map(fn (Locale $each): string => $each->tag, $this->settings->locales()),
      'islands' => $screen->islands, 'feed' => $screen->feed, 'app' => $this->appName]),
      $screen->notice === '' ? 200 : 404);
  }

  /** A line's mail under its collection's name, the other two under their screen's.
      @param list<Collection> $collections
      @return list<MailSwitch> one for each kind of mail the account is sent */
  private function mails(Account $account, array $collections): array
  {
    $switches = [];
    foreach (MailKind::cases() as $kind) {
      $label = match ($kind) {
        MailKind::Failures => $this->words->get('errors.title'),
        MailKind::Updates => $this->words->get('update.title'),
        default => array_find($collections, fn (Collection $held): bool
          => basename($held->type) === $kind->type())?->name,
      };
      if ($label !== null && $this->authorizer->mailed($account, $kind)) {
        $switches[] = new MailSwitch($kind, $label, !$account->switchedOff($kind));
      }
    }

    return $switches;
  }
}
