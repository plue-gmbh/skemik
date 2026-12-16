<?php

declare(strict_types=1);

namespace Admin;

use Auth\Grant;
use Auth\Token;

/* One grant as its badge's popover reviews it: what it may do here, and the
   answers an owner looking at the badge needs — is it still in use, who do I
   ask, does the key end if I take it back. What the key may do elsewhere is the
   home screen's to list, the one place a key is seen whole. */
final readonly class GrantReview
{
  /** @param list<string> $facts the key's own, the same on each of its rules
      @param bool $last the key's only rule, so taking it back revokes the key */
  public function __construct(
    public Token $token,
    public Grant $rule,
    public string $does,
    public array $facts,
    public bool $last,
    public ?string $replaced = null,
    public ?string $stale = null,
  ) {}
}
