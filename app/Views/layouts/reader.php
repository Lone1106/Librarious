<?php
/**
 * Reader layout: the front end for member accounts – a catalogue to browse, not an admin dashboard.
 * Top bar with search and a user menu instead of the sidebar, cover-first shelves (Swiper sliders).
 * Staff accounts (even those linked to a member) keep layouts/staff.php – unless they switch to the member view
 * (Auth::readerMode()), which shows these pages with a bar to go back.
 * Styles: public/assets/css/reader.css · Script: public/assets/js/reader.js · Slider: public/assets/vendor/swiper/ (Swiper, MIT)
 *
 * @var string $title
 * @var string $active       page name of the highlighted menu item
 * @var bool   $showHeading  false: the page prints its own <h1>
 * The account menu is a View Cell (App\Cells\ReaderMenuCell).
 */
// The slider (Swiper) and its script, loaded after the common files (see layouts/head.php)
$this->setVar('css', ['vendor/swiper/swiper-bundle.min.css']);
$this->setVar('js', ['vendor/swiper/swiper-bundle.min.js', 'js/reader.js']);
?>
<?= $this->include('layouts/head') ?>
<body class="reader">
<a class="skip-link" href="#main"><?= esc(t('Skip to content')) ?></a>
<header class="reader-bar">
    <div class="reader-bar-inner">
        <a href="<?= esc(url('books')) ?>" class="brand-link"><?= club_brand() ?></a>
        <form method="get" action="<?= esc(page_url('books')) ?>" class="reader-search" role="search" aria-label="<?= esc(t('Search books')) ?>">
            <?= icon('search') ?>
            <label for="reader-q" class="visually-hidden"><?= esc(t('Search')) ?></label>
            <input type="search" id="reader-q" name="q" value="<?= esc($q ?? '') ?>" placeholder="<?= esc(t('Search')) ?>">
        </form>
        <div class="reader-actions">
            <?= theme_toggle() ?>
            <?= view_cell(\App\Cells\ReaderMenuCell::class, ['active' => $active ?? '']) ?>
        </div>
    </div>
</header>
<div class="reader-clip">
<main class="reader-content" id="main" tabindex="-1">
    <?php if ($showHeading ?? true): ?><h1 class="reader-title"><?= esc($title) ?></h1><?php endif; ?>
    <?= member_view_banner() ?>
    <?= test_banner() ?>
    <?= render_flashes() ?>
<?= $this->renderSection('content') ?>
</main>
</div>
<footer class="credit reader-footer"><?= legal_links() ?><?= credit() ?></footer>
<?= $this->include('layouts/confirm_dialog') ?>
</body>
</html>
