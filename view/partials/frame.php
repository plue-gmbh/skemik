<?php

declare(strict_types=1);

/* Every admin screen: first, shown only to a keyboard, the way past the thirty-one
   collections to the paper; the chrome's L of header and sidebar, the paper
   beside it and the feed panel to its right (`partials/feed-panel`), above the
   paper's content the sentence a screen may open with and the warning that the
   data folder runs short (`Admin\Probes`), and at its foot the copyright line,
   pushed to the bottom where a screen is short.
   Handed `$title`, `$main`, `$notice`, null for none, `$space`, `$account`, `$menu`, `$own`, `$entries`,
   `$open`, `$locale`, `$locales`, `$sites`, `$feed`, `$islands`, `$csrf`, `$app`, null for none, and `$words`. */

if (!isset($template)) {
  return;
}
$notice ??= '';
ob_start();
?>
<body class="admin" data-unanswered="<?= $template->escape($words->get('frame.unanswered')) ?>">
<a class="skip-link" href="#main"><?= $template->escape($words->get('frame.skip')) ?></a>
<?= $template->render('partials/header', ['words' => $words, 'menu' => $menu, 'own' => $own, 'csrf' => $csrf,
  'feed' => $feed, 'sites' => $sites]) ?>
<div class="admin-body">
<?= $template->render('partials/sidebar', ['words' => $words, 'entries' => $entries, 'open' => $open,
  'locale' => $locale, 'exports' => $account->can(Auth\Capability::ExportHoldings), 'sites' => $sites]) ?>
<main class="paper" id="main"><?php if ($notice !== ''): ?><p class="notice"
  role="status"><?= $template->escape($notice) ?></p><?php endif ?><?php if ($space !== ''): ?><p class="notice"
  role="status"><?= $template->escape($space) ?></p><?php endif ?><?= $main ?><?= $template->render('partials/footer',
  ['words' => $words, 'ground' => false]) ?></main>
<?= $template->render('partials/feed-panel', ['words' => $words, 'feed' => $feed, 'locales' => $locales]) ?>
</div>
<?= $template->render('partials/live-region') ?>
<?= $template->render('partials/glyphs') ?>
</body>
<?php
echo $template->render('partials/document', ['words' => $words, 'title' => $title, 'islands' => $islands,
  'app' => $app, 'body' => (string) ob_get_clean()]);
