<?php

declare(strict_types=1);

namespace Auth;

/* The kinds of mail that tell of what came (`Admin\Notices`), each switched off
   by the account it would go to and by nobody else. A line of Needs a look is a
   kind by its type, and only the three lines a key's write comes to stand on are
   mailed at all. The value is what `account.mails_off` holds. */
enum MailKind: string
{
  case Messages = 'messages';
  case Orders = 'orders';
  case Reservations = 'reservations';
  case Failures = 'failures';
  case Updates = 'updates';

  /* The type whose line the kind mails, and none for the two that are no line. */
  public function type(): ?string
  {
    return match ($this) {
      self::Messages => 'Message',
      self::Orders => 'Order',
      self::Reservations => 'Reservation',
      self::Failures, self::Updates => null,
    };
  }
}
