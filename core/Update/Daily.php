<?php

declare(strict_types=1);

namespace Update;

use Http\Response;
use Support\Cause;
use Support\Clock;
use Support\Fault;

/* The snapshot nobody asks for: one a day, on the first request of the day as
   the install lives it, after the answer has left and under a lock, there being
   no daemon and no cron to set up. Where it will not fit the window shrinks
   before the day is lost: the weekly rungs go first, then the days to three,
   and what three days keep is never deleted to make room. What it did is the
   report beside the snapshots, written before the attempt as well, so a disk
   that takes no report is asked once a request and not for a copy; the backups
   screen and Needs a look read it, which makes a daily failing for three weeks a
   line on a screen and not an absence. Nothing where `config.php` switches the
   daily ones off. */
final readonly class Daily
{
  public function __construct(private Backup $backup, private Clock $clock) {}

  public function after(Response $response): Response
  {
    return $this->backup->daily && $response->takesWork() && $this->due()
      ? $response->after($this->run(...)) : $response;
  }

  public function run(): void
  {
    $this->backup->locked(function (): void {
      if (!$this->due()) {
        return;
      }
      $today = $this->today();
      $this->backup->record(new DailyReport($today, new Cause(Fault::Unfinished), false));
      $this->backup->record($this->attempt($today));
    });
  }

  private function attempt(string $today): DailyReport
  {
    $cause = null;
    foreach ([new Ladder(), new Ladder(weeks: 0), new Ladder(days: 3, weeks: 0)] as $level => $ladder) {
      $level === 0 || $this->backup->thin($ladder);
      try {
        $this->backup->take(Occasion::Daily);

        return new DailyReport($today, null, $level > 0);
      } catch (SnapshotFailed $failure) {
        $cause = $failure->cause;
      }
    }

    return new DailyReport($today, $cause, true);
  }

  private function due(): bool
  {
    return $this->backup->report()?->day !== $this->today();
  }

  private function today(): string
  {
    return $this->clock->now()->setTimezone($this->clock->zone)->format('Y-m-d');
  }
}
