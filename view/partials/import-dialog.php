<?php

declare(strict_types=1);

/* What adds records from a spreadsheet (`Admin\ImportController`), opened from the collection's tools. The
   template is the first row alone, the columns a row may fill, since the collection's own table names each
   record's address and a row naming one is refused. The file's button names the file once one is chosen,
   and the submit opens then (`view/scripts/forms.js`). It names the most the host takes, and a larger
   file is refused there, since the host answers a body too large with a page that names no file.
   Handed `$collection`, `$locale`, the tag the rows land in, `$limit`, that most as it is said, `$bytes`,
   as it is counted, `$csrf` and `$words`. */

if (!isset($template)) {
  return;
}
$slug = $template->escape($collection->slug->value);
?>
<dialog class="dialog" id="import" aria-labelledby="import-title">
  <?= $template->render('partials/live-region') ?>
  <form method="post" action="/c/<?= $slug ?>/import" enctype="multipart/form-data">
    <input type="hidden" name="_csrf" value="<?= $template->escape($csrf) ?>">
    <input type="hidden" name="locale" value="<?= $template->escape($locale) ?>">
    <h2 id="import-title"><?= $template->escape($words->get('import.add')) ?></h2>
    <p><?= $template->escape($words->get('import.says', ['name' => $collection->name])) ?>
      <a download="<?= $slug ?>.csv" href="/c/<?= $slug ?>/import/template"><?=
      $template->escape($words->get('import.template')) ?></a></p>
    <label class="file-choice upload-button"><?= $template->render('partials/icon', ['name' => 'upload']) ?><span
      class="file-choice-name" data-file-name><?= $template->escape($words->get('import.file',
      ['limit' => $limit])) ?></span><input type="file" name="file" class="visually-hidden" accept=".csv,text/csv"
      required data-file-choice data-most="<?= $template->escape((string) $bytes) ?>" data-too-large="<?=
      $template->escape($words->get('media.too_large', ['name' => '{name}', 'limit' => $limit])) ?>"></label>
    <div class="dialog-actions">
      <button type="button" class="button-quiet"
        data-dialog-close><?= $template->escape($words->get('dialog.cancel')) ?></button>
      <button type="submit" class="button-primary"
        disabled><?= $template->escape($words->get('import.confirm')) ?></button>
    </div>
  </form>
</dialog>
