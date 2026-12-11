<?php

declare(strict_types=1);

namespace Admin;

use Auth\MailKind;

/* One kind of mail in the account menu, named as the screen its mail links is,
   and whether the account left it on. */
final readonly class MailSwitch
{
  public function __construct(public MailKind $kind, public string $label, public bool $on) {}
}
