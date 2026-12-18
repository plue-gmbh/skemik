<?php

declare(strict_types=1);

/* One collection (`Admin\CollectionController`): its name and fields in the head, and under it the query bar,
   which changes only what is seen, with the bar for what is ticked beneath it, since both act on what is in
   view. The tools are one group, + New record, records from a spreadsheet, the grant badge and the views, and
   stay in sight as the view scrolls, edged while they stick (`view/scripts/sticks.js`). The mark that saves
   the narrowing as a question of the home screen, or deletes the one it is, stands in the query bar beside
   what narrows; its delete is a form of its own here, since a form holds no second one. They are the page's
   own child, since a part sticks no further than what holds it, and stand after the query bar, so Tab goes
   as a wide paper reads; a narrow one orders them up by the stylesheet. The shape line is no heading, since
   the schema.org address it leads with leaves the site, and a phone's width drops that address to keep the
   fields' counts whole.
   What a delete just trashed is offered back over the view, where the delete lands, and what a spreadsheet
   left is said there, each misfit a line, since a sheet is mended from that list.
   Handed `$collection`, `$columns`, `$view`, `$glance`, `$timeline`, `$fixed`, `$rows`, `$page`,
   `$perPage`, `$items`, `$parameters`, `$narrowing`, `$narrowed`, `$filters`, `$named`, `$total`, `$all`,
   `$data`, `$spine`, `$creates`, `$public`, `$trashed`, `$trash`, the count or null, `$badges`, `$labels`,
   `$until`, `$back`, `$firstLocale`, `$fields`, `$offers`, `$entries`, `$fielded`, `$imported`, `$misfits`,
   `$question`, the saved one this address is or null, `$limit` and `$bytes`, the most a file may hold as
   said and as counted, `$csrf` and `$words`; the library's `$uses`, `$uploads`, `$uploaded` and `$refused`
   may be left out. */

if (!isset($template)) {
  return;
}
$uploads ??= false;
$uploaded ??= [];
$refused ??= [];
$uses ??= [];
$type = basename($collection->type);
$shown = $words->get('collection.fields_count', ['n' => (string) count($columns)]);
$letOut = $words->get('collection.public_count',
  ['n' => (string) count(array_filter($columns, fn (Admin\Column $column): bool => $column->feed))]);
$drawn = isset($badges['']) ? $template->render('partials/grant-badge', ['words' => $words, 'badge' => $badges[''],
  'collection' => $collection, 'csrf' => $csrf, 'back' => $back, 'until' => $until]) : '';
$add = $words->get($uploads ? 'media.elsewhere' : 'sheet.add');
$switch = fn (bool $menu): string => $template->render('partials/view-switch', ['words' => $words,
  'view' => $view, 'parameters' => $parameters, 'menu' => $menu]);
$asked = http_build_query(array_diff_key($parameters, ['page' => true, 'per_page' => true, 'view' => true]));
$exports = '/c/' . $collection->slug->value . '/export' . ($asked === '' ? '' : '?' . $asked);
$current = $words->get('collection.view_menu', ['view' => $words->get('view.' . $view->value)]);
?>
<div class="page collection-page">
  <header class="collection-head">
    <div class="collection-title">
      <h1>
        <span><?= $template->escape($collection->name) ?></span>
<?php if (!$public): ?>
        <span class="tag-never" title="<?= $template->escape($words->get('collection.never') . ': '
          . $words->get('collection.never_reason', ['type' => $type])) ?>"><?= $template->render('partials/icon',
          ['name' => 'locked']) ?><span class="visually-hidden"><?= $template->escape($words->get('collection.never'))
          ?></span></span>
<?php endif ?>
      </h1>
      <p class="page-shape"><span class="shape-type"><a href="https://schema.org/<?= $template->escape($type) ?>"
        target="_blank" rel="noreferrer" title="<?= $template->escape($words->get('collection.proof',
        ['type' => $type])) ?>">schema.org/<?= $template->escape($type) ?></a> · </span><button
        type="button" class="shape-fields" aria-haspopup="dialog" data-field-popover="fields"><?= $template->escape(
        $shown) ?><span class="shape-public">, <?= $template->escape($letOut) ?></span></button></p>
    </div>
<?= $switch(true) ?>
<?= $template->render('partials/fields', ['words' => $words, 'collection' => $collection, 'columns' => $columns,
  'badges' => $badges, 'fields' => $fields, 'offers' => $offers, 'csrf' => $csrf, 'parameters' => $parameters]) ?>
<?php foreach ($columns as $column): ?>
<?= $template->render('partials/field-popover', ['words' => $words, 'collection' => $collection, 'column' => $column,
  'entry' => $entries[$column->field->key] ?? null, 'badges' => $badges, 'public' => $public, 'csrf' => $csrf,
  'back' => $back, 'until' => $until, 'parameters' => $parameters]) ?>
<?php endforeach ?>
  </header>
<?php if ($uploads): ?>
  <form id="upload" method="post" action="/media" enctype="multipart/form-data" data-upload
    data-failed="<?= $template->escape($words->get('media.lost', ['limit' => $limit])) ?>">
    <input type="hidden" name="_csrf" value="<?= $template->escape($csrf) ?>">
  </form>
<?php endif ?>
<?php if ($fielded !== ''): ?>
  <p class="page-note is-done" role="status"><?= $template->escape($fielded) ?></p>
<?php endif ?>
<?php if ($imported !== ''): ?>
  <p class="page-note is-done" role="status"><?= $template->escape($imported) ?></p>
<?php endif ?>
<?php if ($misfits !== []): ?>
  <div class="page-note is-refused" role="alert"><?= $template->escape(array_shift($misfits)) ?>
<?php if ($misfits !== []): ?>
    <ul class="misfits" tabindex="0">
<?php foreach ($misfits as $misfit): ?>
      <li><?= $template->escape($misfit) ?></li>
<?php endforeach ?>
    </ul>
<?php endif ?>
  </div>
<?php endif ?>
<?php foreach ($uploaded as $sentence): ?>
  <p class="page-note is-done" role="status"><?= $template->escape($sentence) ?></p>
<?php endforeach ?>
<?php foreach ($refused as $sentence): ?>
  <p class="page-note is-refused" role="alert"><?= $template->escape($sentence) ?></p>
<?php endforeach ?>
<p class="page-note is-refused" role="alert" data-upload-failed hidden></p>
<p class="page-note upload-progress" data-upload-progress hidden><span
  id="upload-sending"><?= $template->escape($words->get('media.sending')) ?></span><progress max="1"
  aria-labelledby="upload-sending"></progress></p>
<?php if (count($trashed) === 1): ?>
  <form class="trashed" method="post"
    action="/c/<?= $template->escape($collection->slug->value) ?>/<?= $template->escape($trashed[0]->entity->id->value)
      ?>/restore" role="status">
    <input type="hidden" name="_csrf" value="<?= $template->escape($csrf) ?>">
    <span><?= $template->escape($words->get('record.trashed', ['label' => $trashed[0]->label])) ?></span>
    <button type="submit" class="button-quiet"><?= $template->escape($words->get('record.restore')) ?></button>
  </form>
<?php elseif ($trashed !== []): ?>
  <form class="trashed" method="post" action="/c/<?= $template->escape($collection->slug->value) ?>/restore"
    role="status">
    <input type="hidden" name="_csrf" value="<?= $template->escape($csrf) ?>">
    <input type="hidden" name="ids" value="<?= $template->escape(implode(',',
      array_map(fn (Admin\SheetRow $row): string => $row->entity->id->value, $trashed))) ?>">
    <input type="hidden" name="back" value="<?= $template->escape(http_build_query($parameters)) ?>">
    <span><?= $template->escape($words->get('record.trashed_many', ['n' => $words->number(count($trashed))])) ?></span>
    <button type="submit" class="button-quiet"><?= $template->escape($words->get('record.restore')) ?></button>
  </form>
<?php endif ?>
  <div class="collection-bar">
<?= $template->render('partials/query-bar', ['words' => $words, 'collection' => $collection, 'columns' => $columns,
  'filters' => $filters, 'parameters' => $parameters, 'narrowed' => $narrowed, 'named' => $named,
  'total' => $total, 'all' => $all, 'narrowing' => $narrowing, 'fixed' => $fixed, 'keeps' => $fields,
  'question' => $question]) ?>
  </div>
<?php if ($fields && $question !== null): ?>
  <form id="question-remove" method="post"
    action="/questions/<?= $template->escape(rawurlencode($question->id)) ?>/remove" hidden>
    <input type="hidden" name="_csrf" value="<?= $template->escape($csrf) ?>">
  </form>
<?php endif ?>
<?php if ($fields && $narrowed && $question === null): ?>
<?= $template->render('partials/question-dialog', ['words' => $words, 'collection' => $collection,
  'columns' => $columns, 'parameters' => $parameters, 'csrf' => $csrf]) ?>
<?php endif ?>
  <div class="collection-tools" data-sticks>
<?php if ($creates): ?>
    <button type="button" class="tool-button" data-add-row
      title="<?= $template->escape($add) ?>"><?= $template->render('partials/icon', ['name' => 'plus']) ?><span
      class="visually-hidden"><?= $template->escape($add) ?></span></button>
<?php endif ?>
<?php if ($creates): $import = $words->get('import.add') ?>
    <button type="button" class="tool-button" aria-haspopup="dialog" data-dialog="import"
      title="<?= $template->escape($import) ?>"><?= $template->render('partials/icon', ['name' => 'import']) ?><span
      class="visually-hidden"><?= $template->escape($import) ?></span></button>
<?php endif ?>
<?php if ($uploads): $upload = $words->get('media.upload_up_to', ['limit' => $limit]) ?>
    <label class="tool-button upload-button"
      title="<?= $template->escape($upload) ?>"><?= $template->render('partials/icon', ['name' => 'upload']) ?><span
      class="visually-hidden"><?= $template->escape($upload) ?></span><input type="file" name="file" form="upload"
      id="upload-file" class="visually-hidden" accept="<?= $template->escape(implode(',',
      array_keys(Profile\Seed\Media::FORMATS))) ?>" multiple></label>
<?php endif ?>
    <?= $drawn ?>
    <button type="button" class="tool-button view-menu" aria-haspopup="dialog" data-view-menu
      title="<?= $template->escape($current) ?>"><?= $template->render('partials/icon',
      ['name' => $view->value]) ?><span class="visually-hidden"><?= $template->escape($current) ?></span></button>
<?= $switch(false) ?>
  </div>
  <div class="collection-ticked" data-ticked></div>
  <div data-view>
<?= $template->render('partials/view-' . $view->value, ['words' => $words, 'collection' => $collection,
  'columns' => $columns, 'rows' => $rows, 'page' => $page, 'perPage' => $perPage, 'total' => $total, 'all' => $all,
  'narrowed' => $narrowed, 'parameters' => $parameters, 'creates' => $creates, 'badges' => $badges, 'data' => $data,
  'spine' => $spine, 'items' => $items, 'add' => $add, 'firstLocale' => $firstLocale, 'glance' => $glance,
  'timeline' => $timeline, 'uses' => $uses, 'uploads' => $uploads, 'limit' => $limit, 'exports' => $exports]) ?>
  </div>
  <form id="list-export" method="post" hidden>
    <input type="hidden" name="_csrf" value="<?= $template->escape($csrf) ?>">
  </form>
<?php if ($creates): ?>
<?= $template->render('partials/import-dialog', ['words' => $words, 'collection' => $collection,
  'locale' => $parameters['locale'] ?? $firstLocale, 'limit' => $limit, 'bytes' => $bytes, 'csrf' => $csrf]) ?>
<?php endif ?>
<?php if ($trash !== null): ?>
  <p class="trash-link"><a
    href="/trash/<?= $template->escape($collection->slug->value) ?>"><?= $template->render('partials/icon',
    ['name' => 'trash']) ?><?= $template->escape($words->get('trash.open', ['n' => $words->number($trash)])) ?></a></p>
<?php endif ?>
<?php if ($labels !== []): ?>
  <datalist id="grant-labels">
<?php foreach ($labels as $label): ?>
    <option value="<?= $template->escape($label) ?>">
<?php endforeach ?>
  </datalist>
<?php endif ?>
</div>
