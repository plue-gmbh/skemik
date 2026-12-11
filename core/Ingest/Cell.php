<?php

declare(strict_types=1);

namespace Ingest;

use Domain\Locale;
use Profile\FieldDefinition;
use Profile\FieldKind;
use Profile\Seed\Terms;
use Support\Clock;
use Support\UnreadableTime;
use Support\Words;

/* One cell respelt as the address spells its value, since a spreadsheet program rewrites what is typed
   into it: a phone number loses nothing but what groups its digits, a day arrives as `12.10.2027`, a
   time without its offset is the install's wall time, as a colleague types one on the screen, a number
   carries a decimal comma and a boolean the program's own word. A fixed list's value may be the word the
   colleague reads on the screen, *Geplant*, where it names one code, and a boolean's *Ja*. Nothing is
   guessed: `10/12/2027` is two days and `1,234` two numbers, so such a cell stays as typed and is refused
   where it stands. A point is the decimal's alone, as the address writes a number. */
final readonly class Cell
{
  /* A spreadsheet's word for a ticked cell in each language the admin speaks, and for one left unticked. */
  private const TRUE = ['true', '1', 'wahr', 'vrai', 'verdadero', 'vero', 'waar', 'prawda'];
  private const FALSE = ['false', '0', 'falsch', 'faux', 'falso', 'onwaar', 'fałsz'];
  private const DAY = '(?:(\d{4})-(\d\d)-(\d\d)|(\d{1,2})\.(\d{1,2})\.(\d{4}))';
  private const TIME = '([01]?\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?';

  /* The words are the colleague's, in which the screen says a fixed list's value and a boolean. */
  public function __construct(private Clock $clock, private Terms $terms, private Words $words) {}

  public function read(FieldDefinition $field, string $text): string|int|float|bool
  {
    return match (true) {
      $field->dialled => $this->dialled($text),
      $field->kind === FieldKind::Select => $this->coded($field, $field->choices(), $text),
      default => $this->of($field->kind, $text),
    };
  }

  /** A value of a fixed list by its code in any case or by its word, where either names one code.
      @param list<string> $codes the field's own, or those of a key of its rows */
  public function coded(FieldDefinition $field, array $codes, string $text): string
  {
    $typed = mb_strtolower($text);
    $language = new Locale($this->words->language);
    $named = in_array($text, $codes, true) ? [$text] : array_values(array_filter($codes, fn (string $code): bool
      => in_array($typed, [mb_strtolower($code), mb_strtolower($this->terms->word($field, $code, $language))],
        true)));

    return count($named) === 1 ? $named[0] : $text;
  }

  /* A value of a kind that is no field's, a word on an edge. */
  public function of(FieldKind $kind, string $text): string|int|float|bool
  {
    return match (true) {
      $kind === FieldKind::Number => $this->number($text),
      $kind === FieldKind::Boolean => $this->boolean($text),
      $kind === FieldKind::Time => (string) preg_replace('/^(\d):/', '0$1:', $text),
      in_array($kind, [FieldKind::Date, FieldKind::DateTime, FieldKind::DateOrTime], true) => $this->dated($text),
      default => $text,
    };
  }

  /* `+49 (0)30 1234-5` is `+493012345` dialled from abroad: the bracketed zero goes with its brackets. */
  public function dialled(string $text): string
  {
    return (string) preg_replace('#\(0\)|[\s\-/()]#u', '', $text);
  }

  /* A comma is the decimal sign where it can be nothing else: `1,234` is a thousand too, and stays. */
  private function number(string $text): string|int|float
  {
    $pointed = preg_match('/^-?\d+,\d+$/', $text) === 1 && preg_match('/^-?[1-9]\d{0,2},\d{3}$/', $text) !== 1
      ? str_replace(',', '.', $text) : $text;

    return is_numeric($pointed) ? $pointed + 0 : $text;
  }

  private function boolean(string $text): string|bool
  {
    $word = mb_strtolower($text);

    return match (true) {
      in_array($word, [...self::TRUE, mb_strtolower($this->words->get('cell.yes'))], true) => true,
      in_array($word, [...self::FALSE, mb_strtolower($this->words->get('cell.no'))], true) => false,
      default => $text,
    };
  }

  /* A day as the address writes it, and a time with no offset as the instant it is on the install's
     clock. A time the clock skips, the hour lost in March, stays as typed. */
  private function dated(string $text): string
  {
    $read = preg_match('/^' . self::DAY . '(?:[T ]' . self::TIME . ')?$/', $text, $found, PREG_UNMATCHED_AS_NULL);
    if ($read !== 1) {
      return $text;
    }
    [$year, $month, $day] = $found[1] !== null ? [$found[1], $found[2], $found[3]]
      : [$found[6], $found[5], $found[4]];
    if (!checkdate((int) $month, (int) $day, (int) $year)) {
      return $text;
    }
    $date = sprintf('%04d-%02d-%02d', $year, $month, $day);
    try {
      return $found[7] === null ? $date
        : $this->clock->parse(sprintf('%sT%02d:%02d:%02d', $date, $found[7], $found[8], $found[9] ?? 0));
    } catch (UnreadableTime) {
      return $text;
    }
  }
}
