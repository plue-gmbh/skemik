<?php

declare(strict_types=1);

namespace Storage;

use Domain\Status;

/* A row's status read against the clock, as SQL: no daemon flips a row on time, so every list and
   count asks the window with `:now`. `Domain\Status::isPublicAt` asks the same of one record. */
final readonly class StatusNow
{
  public const PUBLIC = "(e.status = 'published' and (e.publish_from is null or e.publish_from <= :now)"
    . ' and (e.publish_to is null or :now < e.publish_to))';
  /* The one status a row shows a reader now, which `:statuses` is read against. */
  public const STATUS = 'case when ' . self::PUBLIC . " then 'published' when e.status <> 'published'"
    . ' then e.status end';

  /** Where `PUBLIC` and `Status::isPublicAt` read one status in one window
      apart, each case as `status from..to`: the feed's lists and its records ask
      the two, and a draft must be neither's.
      @return list<string> */
  public static function disagreements(): array
  {
    $disagreeing = [];
    $now = '2026-06-01T12:00:00Z';
    $windows = [[null, null], ['2026-01-01T00:00:00Z', null], ['2026-12-01T00:00:00Z', null],
      [null, '2026-01-01T00:00:00Z'], ['2026-01-01T00:00:00Z', '2026-12-01T00:00:00Z']];
    $statement = (new \PDO('sqlite::memory:'))->prepare('select ' . self::PUBLIC
      . ' from (select :status as status, :publish_from as publish_from, :publish_to as publish_to) e');
    foreach (Status::cases() as $status) {
      foreach ($windows as [$from, $to]) {
        $statement->execute(['status' => $status->value, 'publish_from' => $from, 'publish_to' => $to,
          'now' => $now]);
        if ((bool) $statement->fetchColumn() !== $status->isPublicAt(new \DateTimeImmutable($now), $from, $to)) {
          $disagreeing[] = $status->value . ' ' . $from . '..' . $to;
        }
      }
    }

    return $disagreeing;
  }
}
