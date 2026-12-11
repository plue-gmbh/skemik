<?php

declare(strict_types=1);

namespace Domain\Exceptions;

use Domain\Reason;
use Domain\Violation;

/* A value the spine cannot be made of: a tag that is not BCP-47, a slug that is
   not one, a props key holding another kind than asked for. One a colleague's
   screen may meet, a spreadsheet's address of no record, carries its reason, so
   the screen words it while a key's script reads the sentence it always read. */
final class MalformedValue extends \InvalidArgumentException
{
  /** @param array<string, string> $values what the reason's names stand for */
  public function __construct(
    string $message,
    public readonly ?Reason $reason = null,
    public readonly array $values = [],
  ) {
    parent::__construct($message);
  }

  public static function named(string $what, string $value): self
  {
    return new self(sprintf('not a %s: %s', $what, $value));
  }

  public static function notA(string $kind, string $key): self
  {
    return new self(sprintf('%s does not hold %s', $key, $kind));
  }

  /** @param array<string, string> $values */
  public static function because(Reason $reason, array $values): self
  {
    return new self((new Violation('', $reason, $values))->said(), $reason, $values);
  }

  /* The same refusal, saying which of a field's rows it was met in. */
  public function inRow(int $row): self
  {
    return new self($this->getMessage(), $this->reason, [...$this->values, 'row' => (string) $row]);
  }
}
