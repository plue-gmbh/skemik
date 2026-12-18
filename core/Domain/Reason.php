<?php

declare(strict_types=1);

namespace Domain;

/* Why a record or a key does not fit, closed, so a screen words it in the colleague's
   language and nothing matches a reason by its text. The value is the feed's
   English, its names filled from the violation's values (`Violation::said`),
   so a key's script reads what it always read. What only a developer or a
   key's script reads, the profile against the vocabulary, a payload's shape,
   an exception's message, is `Stated` and stays as it was said, as does a
   sentence its screen already worded (`Admin\SpineEdits`). Those from `NoRecordAt`
   to `NotItsLanguage` are a write's refusals a spreadsheet's screen says too. Only a screen says these:
   those from `NotUtf8` to `CalledAlike`, a spreadsheet's (`Ingest\Table`), the three of a key's issue
   (`Auth\Token`), those from `NotXml` to `StyleEmbeds`, an upload's (`SvgGuard`), and the two after those,
   a field or a language a page still names after another tab took it out. */
enum Reason: string
{
  case Required = 'required';
  case NotDialled = 'not a number to dial, written like +4930123123';
  case KeyNotDialled = '{key} is not a number to dial, written like +4930123123';
  case NotLocalising = 'not a map of locales on a type that localises';
  case NotALocale = 'not a locale holding words';
  case NotTranslatable = '{key} is not translatable';
  case NotAList = 'not a list';
  case NotAListOfObjects = 'not a list of value objects';
  case NotAChoice = 'not one of this field\'s values';
  case KeyNotAChoice = '{key} is not one of its values';
  case NotAWordOrRecord = 'not a word or a record';
  case KeyNotAWordOrRecord = '{key} is neither a word nor a record';
  case Schemed = 'an email address is a bare address, without mailto:';
  case KeySchemed = '{key} is a bare address, without mailto:';
  case NotAKind = 'not a {kind}';
  case KeyNotAKind = '{key} is not a {kind}';
  case NotWhole = 'not a whole number';
  case KeyNotWhole = '{key} is not a whole number';
  case NotAnObject = 'not a value object';
  case Inline = '{object} is written inline, a row of {keys}, never a record named by @id';
  case Unborne = '{object} needs {key}';
  case NoSuchKey = '{object} has no key {key}';
  case NotCarried = '{field} carries no {key}';
  case NoSuchEdge = '{type} has no such edge';
  case NotMarked = 'a {kind} holds this, and the record is not marked as one';
  case NoSuchKind = '{kind} is no kind of {type} schema.org knows';
  case EdgeInProps = 'an edge, held as a relation and never in props';
  case OneTarget = 'holds one target, not {count}';
  case QualifierNotWords = '{key} is not a map of locales holding words';
  case WrongTarget = 'points at {target} and takes {targets}';
  case HeldInInstall = 'another {type} in this install holds it';
  case HeldInInstallTrashed = 'another {type} in this install holds it, in the trash';
  case HeldInScope = 'another {type} in this {scope} holds it';
  case HeldInScopeTrashed = 'another {type} in this {scope} holds it, in the trash';
  case HeldInGroup = 'another {type} in this group holds it';
  case HeldInGroupTrashed = 'another {type} in this group holds it, in the trash';
  case NotShown = 'not {kinds}/ where the file is shown as one';
  case KeyNotNamed = 'a key {type} does not name';
  case EdgeNotNamed = 'an edge {type} does not name';
  case NoRecordAt = 'not a record at: {address}';
  case NotInSet = 'not a term in the set {set}: {address}';
  case NotOfClass = 'not a file of the class {classes}: {address}';
  case NotATarget = 'not a {targets} for {key}: {address}';
  case NoSuchCode = 'not a code of a term in the set {set}: {code}';
  case NotAQualifier = 'not a qualifier on {predicate} → {type}: {key}';
  case NotItsLanguage = 'not the language of this record: {language}';
  case Stale = 'derived by an older version';
  case NotUtf8 = 'not UTF-8';
  case QuoteOpen = 'a cell in row {line} starts with " and does not end with it';
  case NoHeader = 'no first row naming the columns';
  case NoSuchColumn = 'not a column {type} has';
  case ColumnTwice = 'a column named twice';
  case NotNamed = 'under no column the header names';
  case Stands = 'an address, and a table adds new records alone, each addressed by its name';
  case NoCell = 'fits no cell of a table, and is written on its record';
  case OneEdge = 'the words of one reference, where its cell names none or several';
  case RowsApart = 'rows, written in the columns of their keys';
  case TooMany = 'more than {most} records in one table';
  case NotCalled = 'the name of no record this field takes: {name}';
  case CalledAlike = 'the name of several records, which their addresses tell apart: {name}';
  case Nameless = 'a key needs a name';
  case ExpiryPast = 'a key expires after its issue';
  case ExpiryTooLate = 'a key expires within two years of its issue';
  case NotXml = 'the file is not well-formed XML';
  case DeclaresOwn = 'the file declares entities or attributes of its own';
  case NotADrawing = 'the file is not an SVG drawing';
  case CanFetch = '<?{name}?> can fetch';
  case NotDrawn = '<{element}> is not a drawing element';
  case RunsScript = '{name} on <{element}> runs script';
  case NotForDrawing = '{name} on <{element}> is not for drawing';
  case Animates = '<{element}> animates {name}, which no rule reads';
  case ReachesOut = '{name} on <{element}> reaches outside the file';
  case Embeds = '{name} on <{element}> embeds a file, which this check does not read';
  case StyleReachesOut = 'the stylesheet reaches outside the file';
  case StyleEmbeds = 'the stylesheet embeds a file, which this check does not read';
  case Unwritten = 'not a field a person writes in {collection}: {key}';
  case UnheldLocale = 'not a locale of this install: {tag}';
  case Stated = '{sentence}';

  /* The words' key under `violation.`, `NotDialled` as `not_dialled`. */
  public function key(): string
  {
    return strtolower((string) preg_replace('/(?<!^)(?=[A-Z])/', '_', $this->name));
  }
}
