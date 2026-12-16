<?php

declare(strict_types=1);

namespace Storage;

/* The five views. A collection opens on the table, which shows and edits every
   field it holds, as the spreadsheet an organisation comes from did. The cards show
   them too, a record at a time and each value whole. Switching is the viewer's
   (`Admin\CollectionController`): a view chosen per type guessed for an organisation
   that had not yet said what it reads by. */
enum CollectionView: string
{
  case List = 'list';
  case Table = 'table';
  case Cards = 'cards';
  case Grid = 'grid';
  case Timeline = 'timeline';
}
