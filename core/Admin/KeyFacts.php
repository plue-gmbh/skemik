<?php

declare(strict_types=1);

namespace Admin;

use Auth\Token;
use Domain\EntityId;
use Domain\Exceptions\EntityNotFound;
use Storage\ActivityLog;
use Storage\EntityRepository;
use Support\Clock;
use Support\Words;

/* A key's facts as words, the same on a badge, in the register and in a
   dialog: who issued it, when it runs out, when it was last used. A badge says
   when it last wrote too, since an owner there asks whether it still writes.
   Relative where the question is whether the integration is alive. */
final readonly class KeyFacts
{
  public function __construct(
    private EntityRepository $entities,
    private ActivityLog $log,
    private Clock $clock,
    private Moments $moments,
    private Words $words,
  ) {}

  public function issuer(Token $token): string
  {
    try {
      $person = $this->entities->find(new EntityId($token->createdBy));
    } catch (EntityNotFound) {
      return $this->words->get('sheet.someone');
    }

    return (string) ($person->props->string('name') ?? $this->words->get('sheet.someone'));
  }

  public function issued(Token $token): string
  {
    return $this->words->get('grant.issued', ['name' => $this->issuer($token),
      'date' => $this->moments->day($token->createdAt)]);
  }

  /* Counted in the install's days, as the date beside it is read: a key running out tonight does so today. */
  public function expiry(Token $token): string
  {
    $utc = new \DateTimeZone('UTC');   /* a host's own zone may skip a midnight, and the count would lose that day */
    $day = substr($this->clock->render($token->expiresAt), 0, strlen('YYYY-MM-DD'));
    $left = (int) new \DateTimeImmutable($this->clock->today(), $utc)->diff(new \DateTimeImmutable($day, $utc))->days;

    return $this->words->get('grant.expires', ['date' => $this->moments->day($token->expiresAt),
      'days' => $left === 0 ? $this->words->get('ago.today') : $this->words->count('grant', 'days', $left)]);
  }

  /* The stamp is written once an hour at most and a write is logged as it lands, so the newer of the two is
     said, the write to the minute; a read after it in the stamp's hour is seen by neither. */
  public function used(Token $token): string
  {
    $wrote = $this->log->lastWriteBy($token->id);
    if ($wrote !== null && $wrote >= (string) $token->lastUsedAt) {
      return $this->words->get('grant.used', ['when' => $this->moments->agoToTheMinute($wrote)]);
    }
    if ($token->lastUsedAt === null) {
      return $this->words->get('grant.unused');
    }

    return $this->words->get('grant.used', ['when' => $this->moments->ago($token->lastUsedAt)]);
  }

  /** Its last use and its last write, one line where the write is the newest thing known of it; a use beside a
      write was a read, which nothing stores apart.
      @return list<string> */
  public function uses(Token $token): array
  {
    $wrote = $this->log->lastWriteBy($token->id);
    if ($wrote === null) {
      return [$this->used($token)];
    }
    $written = $this->words->get('grant.wrote', ['when' => $this->moments->agoToTheMinute($wrote)]);

    return $wrote >= (string) $token->lastUsedAt ? [$written] : [$this->used($token), $written];
  }

  /* What a newer key of the name means for this one. */
  public function replaced(Token $token, Token $newer): string
  {
    return $this->words->get('grant.replaced', ['date' => $this->moments->day($newer->createdAt),
      'until' => $this->moments->day($token->expiresAt)]);
  }
}
