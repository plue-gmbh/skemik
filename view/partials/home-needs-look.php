<?php

declare(strict_types=1);

/* Needs a look (`Admin\NeedsLook`), for everybody: what somebody should go and
   mend or take up, an order a till wrote and a reservation a booking service
   wrote among it, found by the card rather than by opening collection after
   collection or by an integration stopping on its date. A finding is a line per
   collection, so its number is what the reader finds there, and opens where the
   mending starts: the record where it counts one, else the collection, filtered
   where a filter names them, and the first record where the collection cannot
   show which they are; a daily snapshot that failed stands here, since one
   failing for three weeks must be a line and not an absence. None is drawn at
   nothing, and with none the card says so. Handed `$findings` and `$words`. */

if (!isset($template)) {
  return;
}
if ($findings === []) { ?>
      <p class="home-empty"><?= $template->escape($words->get('look.nothing')) ?></p>
<?php } else { ?>
      <ul class="record-rows">
<?php foreach ($findings as $each) { ?>
<?php $element = $each->href === null ? 'span' : 'a'; ?>
        <li><<?= $element ?> class="record-row"<?= $each->href === null ? '' : ' href="'
          . $template->escape($each->href) . '"' ?>><span
          class="record-row-glyph"><?= $template->render('partials/glyph', ['name' => $each->glyph]) ?></span><span
          class="record-row-name"><?= $template->escape($words->count('look', $each->look->value,
          $each->count)) ?></span><?php if ($each->collection !== '') { ?><span
          class="record-row-note"><?= $template->escape($each->collection) ?></span><?php } ?></<?= $element ?>></li>
<?php } ?>
      </ul>
<?php } ?>
