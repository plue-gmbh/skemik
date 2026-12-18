<?php

declare(strict_types=1);

namespace Http;

/* What of a request can hold text nobody can read, one of a closed set, so a screen words it in the
   reader's language from `failure.unreadable.{value}` while the address and the log stay English. */
enum RequestPart: string
{
  case Address = 'address';
  case Form = 'form';
  case FileName = 'file_name';
  case Body = 'body';
}
