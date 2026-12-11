<?php

declare(strict_types=1);

/* On every admin page, one row: the menu button on a narrow screen, the mark as
   the link home, the install's own sites (`Storage\Sites`) where the row has room,
   the search, which answers on `/find`, the Feed button and the account. Settings,
   updates and help are no header items, because each belongs to a screen. The
   admin has no light/dark switch but three materials, chrome, paper and terminal,
   each a scope redefining the same tokens in `view/style.css`, so a region says
   its role by its material; the scope sets `color` too, or inherited text keeps
   the paper's ink. A mail's switch is the account's own, so it stands in the menu
   and on no settings screen, under one row, being set once and rarely again.
   Handed `$menu`, `$own`, the reader's own address or null, `$sites`, `$feed`, `$csrf` and `$words`. */

if (!isset($template)) {
  return;
}
$avatar = trim($template->render('partials/avatar', ['name' => $menu->name, 'picture' => $menu->picture]));
$who = $own === null ? 'p class="account-who"' : 'a class="account-who" href="' . $template->escape($own) . '"';
?>
<header class="header" data-material="chrome-deep">
  <button type="button" class="header-menu" aria-controls="sidebar" aria-expanded="false"
    aria-label="<?= $template->escape($words->get('header.menu')) ?>"><?= $template->render('partials/icon',
      ['name' => 'menu']) ?></button>
  <span class="header-brand">
    <a class="header-home" href="/"><?= $template->render('partials/mark', ['size' => 26]) ?><b>Skemik<span
      class="trademark">™</span></b></a>
  </span>
  <span class="header-space"></span>
<?php if ($sites !== []): ?>
  <nav class="header-sites" aria-label="<?= $template->escape($words->get('header.sites')) ?>">
<?= $template->render('partials/site-links', ['sites' => $sites]) ?>
  </nav>
<?php endif ?>
  <form class="header-search" action="/find" method="get" role="search" data-header-search>
    <button type="button" aria-expanded="false" aria-controls="header-search-field"
      aria-label="<?= $template->escape($words->get('header.search')) ?>"
      title="<?= $template->escape($words->get('header.search')) ?>"><?= $template->render('partials/icon',
        ['name' => 'search']) ?></button>
    <input type="search" name="q" id="header-search-field" autocomplete="off"
      placeholder="<?= $template->escape($words->get('header.search')) ?>"
      aria-label="<?= $template->escape($words->get('header.search')) ?>">
    <button type="button" class="header-search-close" aria-label="<?= $template->escape(
      $words->get('header.search_close')) ?>" data-header-search-close><?= $template->render('partials/icon',
        ['name' => 'close']) ?></button>
  </form>
  <button type="button" class="header-feed" aria-controls="feed-panel"
    aria-expanded="<?= $feed->open ? 'true' : 'false' ?>"
    data-feed-button><?= $template->escape($words->get('header.feed')) ?></button>
  <details class="account">
    <summary><?= $avatar ?><span class="account-name"><?= $template->escape($menu->name) ?></span></summary>
    <div class="account-menu">
      <span class="popover-arrow" data-side="under" aria-hidden="true"></span>
      <p class="account-label"><?= $template->escape($words->get('header.logged_in')) ?></p>
      <<?= $who ?>><?= $avatar ?><span class="account-lines"><b><?= $template->escape($menu->name) ?></b><span
        class="account-email"><?= $template->escape($menu->email) ?></span></span></<?= strtok($who, ' ') ?>>
<?php if ($menu->mails !== []): ?>
      <details class="account-mails">
        <summary id="account-mails"><?= $template->escape($words->get('header.mails')) ?></summary>
        <form method="post" action="/mails" aria-labelledby="account-mails">
          <input type="hidden" name="_csrf" value="<?= $template->escape($csrf) ?>">
<?php foreach ($menu->mails as $mail): ?>
          <button type="submit" class="account-mail" role="switch" aria-checked="<?= $mail->on ? 'true' : 'false' ?>"
            name="<?= $mail->on ? 'off' : 'on' ?>" value="<?= $template->escape($mail->kind->value) ?>"><span
            class="switch<?= $mail->on ? ' is-on' : '' ?>" aria-hidden="true"><i></i></span><?=
            $template->escape($mail->label) ?></button>
<?php endforeach ?>
        </form>
      </details>
<?php endif ?>
      <form method="post" action="/logout">
        <input type="hidden" name="_csrf" value="<?= $template->escape($csrf) ?>">
        <button type="submit"><?= $template->escape($words->get('header.logout')) ?></button>
<?php if ($menu->others > 0): ?>
        <button type="submit" name="everywhere" value="1" aria-describedby="account-others"><?= $template->escape(
          $words->get('header.logout_everywhere')) ?></button>
        <p class="account-others" id="account-others"><?= $template->escape($words->get($menu->others === 1
          ? 'header.other' : 'header.others', ['n' => (string) $menu->others])) ?></p>
<?php endif ?>
      </form>
    </div>
  </details>
</header>
