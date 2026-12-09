<?php

declare(strict_types=1);

/* The right-hand column on every admin screen, what leaves the install beside the
   holdings, kept open across pages by a cookie. The address is the screen's, twice.
   A stranger's carries no status, so a status filter shows a draft on the left and
   the address lists what is published on the right, nor a sort or a filter on a
   field the install withholds, and is fetched as any consumer fetches it, so a
   never-public collection shows its 404 here and never a reading nobody gets. The
   key's, reading what the colleague reads, keeps them (`data-keyed`) and is fetched
   from `/feed-panel/…`, the same routes behind the session. A screen standing for
   the catalogue offers it in each language instead, as a stranger reads it: buttons
   up to four languages and a select beyond, as the status dialog chooses one.
   Handed `$feed`, `$locales`, the install's tags, and `$words`. */

if (!isset($template)) {
  return;
}
$switch = fn (string $label, string $marker, array $options): string => sprintf(
  '<div class="view-switch is-wide feed-switch" role="group" aria-label="%s" data-feed-%s>%s</div>',
  $template->escape($words->get($label)), $marker, implode('', array_map(fn (string $value, string $name): string
    => sprintf('<button type="button" aria-pressed="%s" data-%s="%s"%s>%s</button>',
      array_key_first($options) === $value ? 'true' : 'false', $marker, $template->escape($value),
      $value === 'keyed' ? ' title="' . $template->escape($words->get('feed.keyed_title')) . '"' : '',
      $template->escape($name)), array_keys($options), $options)));
?>
<aside id="feed-panel" class="feed-panel" data-material="terminal"
  aria-label="<?= $template->escape($words->get('header.feed')) ?>" data-feed-panel
  data-copied="<?= $template->escape($words->get('feed.copied')) ?>"
  data-failed="<?= $template->escape($words->get('feed.failed')) ?>"<?= $feed->open ? '' : ' hidden' ?>>
  <p class="feed-address">
    <span class="feed-method">GET</span>
    <a data-feed-address class="feed-link" href="<?= $template->escape($feed->address) ?>"
      data-keyed="<?= $template->escape($feed->keyed) ?>"
      title="<?= $template->escape($feed->address) ?>" target="_blank"
      rel="noreferrer"><?= $template->escape($feed->address) ?></a>
    <span class="feed-status" data-feed-status></span>
    <button type="button" class="feed-copy" title="<?= $template->escape($words->get('feed.copy')) ?>"
      data-feed-copy><?= $template->render('partials/icon', ['name' => 'copy']) ?><span
      class="visually-hidden"><?= $template->escape($words->get('feed.copy')) ?></span></button>
  </p>
  <div class="feed-switches">
<?php if ($feed->document): ?>
    <?= $switch('feed.formats', 'format', ['' => 'jsonld', '.html' => 'html', '.csv' => 'csv', '.md' => 'md']) ?>
    <?= $switch('feed.readers', 'reader', ['anonymous' => $words->get('feed.anonymous'),
      'keyed' => $words->get('feed.keyed')]) ?>
<?php elseif (count($locales) > 4): ?>
    <select class="words-select feed-switch" aria-label="<?= $template->escape($words->get('feed.locales')) ?>"
      data-feed-locale>
      <option value=""><?= $template->escape($words->get('feed.catalogue')) ?></option>
<?php foreach ($locales as $tag): ?>
      <option><?= $template->escape($tag) ?></option>
<?php endforeach ?>
    </select>
<?php else: ?>
    <?= $switch('feed.locales', 'locale', ['' => $words->get('feed.catalogue'),
      ...array_combine($locales, $locales)]) ?>
<?php endif ?>
  </div>
  <pre class="feed-document" tabindex="0" data-feed-document></pre>
</aside>
