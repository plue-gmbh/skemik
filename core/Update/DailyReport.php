<?php

declare(strict_types=1);

namespace Update;

use Support\Cause;

/* What the last daily run left: the install's day it ran on, why it failed where
   it did, and whether it shrank the window to make room. */
final readonly class DailyReport
{
  public function __construct(public string $day, public ?Cause $failed, public bool $shrunk) {}
}
