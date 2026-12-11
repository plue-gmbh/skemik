<?php

declare(strict_types=1);

/* The kinds of mail an account switched off for itself, space-separated as its
   scopes are, and null while every kind is on, which is where every account
   that stood before starts. Frozen as `Storage\Schema` made it, and never edited
   again. */
return function (\PDO $db): void {
  $db->exec("ALTER TABLE account ADD COLUMN mails_off text check (mails_off <> '')");
};
