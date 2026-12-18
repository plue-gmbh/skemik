<?php

declare(strict_types=1);

namespace Support;

/* What stopped a piece of work: the fault, and the detail its words name, a path, a number or what PHP
   or the database said. A sentence of our own is never a detail a screen shows, since no language file
   would hold it: one beside a fault whose words name none, as a signature's, is for the report alone.
   A report keeps it as the log reads it, `signature_key` or `unwritten: /path`. */
final readonly class Cause
{
  public function __construct(public Fault $fault, public string $detail = '') {}

  /* A report an earlier release left holds a whole sentence, shown as what was reported. */
  public static function read(string $said): self
  {
    $parts = explode(': ', $said, 2);
    $fault = Fault::tryFrom($parts[0]);

    return $fault === null ? new self(Fault::Reported, $said) : new self($fault, $parts[1] ?? '');
  }

  public function said(): string
  {
    return $this->fault->value . ($this->detail === '' ? '' : ': ' . $this->detail);
  }

  public function worded(Words $words): string
  {
    return $words->get('fault.' . $this->fault->value, ['detail' => $this->detail]);
  }
}
