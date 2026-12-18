<?php

declare(strict_types=1);

namespace Support;

/* Why the server, the network or a release stopped a piece of work, one of a closed set, so a screen
   words it in the reader's language from `fault.{value}` while a report and the log stay English. */
enum Fault: string
{
  case Unreached = 'unreached';
  case Answered = 'answered';
  case Silent = 'silent';
  case BrokeOff = 'broke_off';
  case TooLarge = 'too_large';
  case Unread = 'unread';
  case Unwritten = 'unwritten';
  case Missing = 'missing';
  case Extension = 'extension';
  case Room = 'room';
  case Reported = 'reported';
  case Unfinished = 'unfinished';
  case Manifest = 'manifest';
  case Signature = 'signature';
  case SignatureKey = 'signature_key';
  case SignatureVersion = 'signature_version';
  case Moving = 'moving';
  case Unmoved = 'unmoved';
}
