<?php

declare(strict_types=1);

namespace Admin;

use Http\Request;

/* What the feed panel shows on a screen (`view/partials/feed-panel.php`): the
   address the screen stands for, whole, since Copy takes exactly the string
   shown, as a stranger asks it and as a key reading what the colleague reads
   would; whether it is a document, a collection or a record, which the spellings
   and the two readers are offered on, where the catalogue is offered in each
   language; and whether the viewer left it open, which their browser says in a
   cookie so the page is drawn open from its first byte. */
final readonly class FeedPanel
{
  public const COOKIE = 'feed';

  public function __construct(
    public string $address,
    public string $keyed,
    public bool $document,
    public bool $open,
  ) {}

  public static function at(Request $request, string $path, bool $document = false): self
  {
    $address = $request->origin() . $path;

    return new self($address, $address, $document, $request->cookie(self::COOKIE) === 'open');
  }

  /* A list's address as the key may ask it, which a stranger asking the same is refused. */
  public function keyedAt(string $address): self
  {
    return clone($this, ['keyed' => $address]);
  }
}
