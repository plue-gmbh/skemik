<?php

declare(strict_types=1);

namespace Admin;

use Auth\AccountRepository;
use Auth\Authorizer;
use Auth\MailKind;
use Domain\Exceptions\MalformedValue;
use Http\Csrf;
use Http\Request;
use Http\Response;

/* The account menu's mail switches (`view/partials/header.php`). An account
   switches a kind for itself and the route names no other, so nobody does it for
   a colleague, the owner included: an owner switching for the install would take
   the mail from the colleague who wants it. The pressed button says the state to
   come by its name and the kind by its value, and the answer is the home screen,
   whose Needs a look counts on whatever is switched. */
final readonly class MailController
{
  public function __construct(
    private Authorizer $authorizer,
    private AccountRepository $accounts,
    private Csrf $csrf,
  ) {}

  public function set(Request $request): Response
  {
    $this->csrf->require($request);
    $account = $this->authorizer->requireAccount();
    $on = $request->form('on');
    $asked = $on ?? (string) $request->form('off');
    $kind = MailKind::tryFrom($asked) ?? throw MalformedValue::named('kind of mail', $asked);
    $this->accounts->switchMail($account, $kind, $on !== null);

    return Response::redirect('/');
  }
}
