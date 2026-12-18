<?php

declare(strict_types=1);

namespace Update;

use Support\Failed;
use Support\Fault;

/* A release could not be installed by itself, and the cause says why: the
   owner's screen words it, and the copy by hand stands. Where it was the
   machine's, an extension, a write, room, it may be mended under the same
   release, so it is tried again at the next check; what the release itself got
   wrong, its signature, its archive, its move, no mending here changes. */
final class UpdateRefused extends Failed
{
  public function again(): bool
  {
    return match ($this->cause->fault) {
      Fault::Signature, Fault::SignatureKey, Fault::SignatureVersion, Fault::Missing, Fault::Unmoved => false,
      default => true,
    };
  }
}
