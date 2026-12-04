<?php

declare(strict_types=1);

namespace Admin;

/* One line of Needs a look: how many, and where it opens, with the collection
   it counts where it opens one, so the number is what the reader then finds. */
final readonly class Finding
{
  public function __construct(
    public Overlooked $look,
    public int $count,
    public ?string $href,
    public string $glyph,
    public string $collection,
  ) {}
}
