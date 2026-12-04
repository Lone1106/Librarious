<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

/*
 * Reader layout: the front end for member accounts – a catalogue to browse, not an admin dashboard.
 * Top bar with search and a user menu instead of the sidebar, cover-first shelves (Swiper sliders).
 * Staff accounts (even those linked to a member) keep the admin layout from layout.php.
 * Styles: assets/css/reader.css · Script: assets/js/reader.js · Slider: assets/vendor/swiper/ (Swiper, MIT)
 */

/** Extra files the reader layout loads after the common ones (see html_head()). */
const READER_STYLESHEETS = ['vendor/swiper/swiper-bundle.min.css'];
const READER_SCRIPTS = ['vendor/swiper/swiper-bundle.min.js', 'js/reader.js'];

/** Does the signed-in user get the reader front end? */
function reader_mode(): bool
{
    return (current_user()['role'] ?? '') === 'member';
}

/** Header of the reader layout. $showHeading = false: the page prints its own <h1>. */
function reader_header(string $title, string $active, bool $showHeading): void
{
    $user = current_user();
    $member = current_member();
    $open = 0;
    if ($member) {
        $st = db()->prepare('SELECT COUNT(*) FROM loans WHERE member_id = ? AND ' . OPEN_LOAN_SQL);
        $st->execute([$member['id']]);
        $open = (int)$st->fetchColumn();
    }
    $q = ($_GET['p'] ?? '') === 'books' ? mb_substr(query('q'), 0, 100) : '';
    $current = fn(string $page) => $active === $page ? ' aria-current="page"' : '';
    html_head($title, READER_STYLESHEETS, READER_SCRIPTS);
    ?>
<body class="reader">
<a class="skip-link" href="#main"><?= e(t('Skip to content')) ?></a>
<header class="reader-bar">
    <div class="reader-bar-inner">
        <a href="<?= e(url('books')) ?>" class="brand-link"><?php club_brand(); ?></a>
        <form method="get" action="<?= e(page_url('books')) ?>" class="reader-search" role="search" aria-label="<?= e(t('Search books')) ?>">
            <?= page_field('books') ?>
            <?= icon('search') ?>
            <label for="reader-q" class="visually-hidden"><?= e(t('Search')) ?></label>
            <input type="search" id="reader-q" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('Search')) ?>">
        </form>
        <div class="reader-actions">
            <?= theme_toggle() ?>
            <details class="user-menu" data-user-menu>
                <summary class="user-menu-toggle" aria-label="<?= e(t('Account menu')) ?>">
                    <span class="avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($user['name'] ?? '?', 0, 1))) ?></span>
                    <?php if ($open): ?><span class="user-menu-dot" aria-hidden="true"><?= $open ?></span><?php endif; ?>
                </summary>
                <div class="user-menu-panel">
                    <div class="user-menu-who">
                        <strong><?= e($user['name'] ?? '') ?></strong>
                        <span><?= e($user['email'] ?? '') ?></span>
                    </div>
                    <a href="<?= e(url('my_loans')) ?>"<?= $current('my_loans') ?>>
                        <?= icon('my_loans') ?><span><?= e(t('My loans')) ?></span>
                        <?php if ($open): ?><span class="badge"><?= $open ?></span><?php endif; ?>
                    </a>
                    <a href="<?= e(url('account')) ?>"<?= $current('account') ?>><?= icon('account') ?><span><?= e(t('My account')) ?></span></a>
                    <form method="post" action="<?= e(url('logout')) ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="user-menu-signout"><?= icon('logout') ?><span><?= e(t('Sign out')) ?></span></button>
                    </form>
                </div>
            </details>
        </div>
    </div>
</header>
<div class="reader-clip">
<main class="reader-content" id="main" tabindex="-1">
    <?php if ($showHeading): ?><h1 class="reader-title"><?= e($title) ?></h1><?php endif; ?>
    <?php render_flashes(); ?>
<?php
}

function reader_footer(): void
{
    ?>
</main>
</div>
<footer class="credit reader-footer"><?= legal_links() ?><?= credit() ?></footer>
<?php confirm_dialog(); ?>
</body>
</html>
<?php
}

/** Availability of a title as a small status pill (copies_total / copies_available from title_count_columns()). */
function reader_availability(array $t): string
{
    $copies = (int)$t['copies_total'];
    $avail = (int)$t['copies_available'];
    [$class, $label] = match (true) {
        $copies === 0 => ['none', t('No copies')],
        $avail > 0    => ['yes', t('Available')],
        default       => ['no', t('Not available')],
    };
    return '<span class="avail avail-' . $class . '">' . e($label) . '</span>';
}

/** A book as cover + title + author. $extra: HTML below the author (status line); $badge: pill on the cover. */
function reader_book(array $t, string $extra = '', string $badge = ''): void
{
    $id = (int)($t['title_id'] ?? $t['id']);
    ?>
    <li class="rbook">
        <a href="<?= e(title_url($id)) ?>" class="rbook-link">
            <span class="rbook-cover"><?= book_cover($t) ?><?= $badge ?></span>
            <span class="rbook-title"><?= e($t['title']) ?></span>
            <?php if ($t['authors']): ?><span class="rbook-authors"><?= e($t['authors']) ?></span><?php endif; ?>
        </a>
        <?php if ($extra !== ''): ?><span class="rbook-extra"><?= $extra ?></span><?php endif; ?>
    </li>
    <?php
}

/** A small cover + title + author, for list shelves (two per slide, see reader_shelf()). */
function reader_row(array $t): void
{
    ?>
    <a class="rrow" href="<?= e(title_url((int)$t['id'])) ?>">
        <?= book_cover($t) ?>
        <span class="rrow-text">
            <strong><?= e($t['title']) ?></strong>
            <?php if ($t['authors']): ?><span><?= e($t['authors']) ?></span><?php endif; ?>
        </span>
    </a>
    <?php
}

/** At most this many books per shelf – the rest is behind the "Show all" slide at the end. */
const SHELF_MAX = 12;

/**
 * A horizontal shelf with heading and arrows – a Swiper slider (assets/js/reader.js).
 * $render prints the <li> items; $moreUrl adds a last "Show all" slide; $variant: '' (covers) or 'list' (small cover +
 * text, two per slide). Without JavaScript the list simply scrolls sideways.
 */
function reader_shelf(string $id, string $title, string $subtitle, ?string $moreUrl, callable $render, string $variant = ''): void
{
    ?>
    <section class="shelf<?= $variant ? ' shelf-' . e($variant) : '' ?>" aria-labelledby="<?= e($id) ?>" data-shelf>
        <div class="shelf-head">
            <div>
                <h2 id="<?= e($id) ?>"><?= e($title) ?></h2>
                <?php if ($subtitle !== ''): ?><p><?= e($subtitle) ?></p><?php endif; ?>
            </div>
            <div class="shelf-arrows" hidden>
                <button type="button" class="shelf-arrow" data-shelf-prev aria-label="<?= e(t('Scroll back')) ?>"><?= icon('chevron-left') ?></button>
                <button type="button" class="shelf-arrow" data-shelf-next aria-label="<?= e(t('Scroll on')) ?>"><?= icon('chevron-right') ?></button>
            </div>
        </div>
        <div class="shelf-viewport" data-shelf-viewport>
            <ul class="shelf-track" data-shelf-track>
                <?php $render(); ?>
                <?php if ($moreUrl && $variant === 'list'): ?>
                    <li class="shelf-more shelf-more-row">
                        <a class="rrow" href="<?= e($moreUrl) ?>">
                            <span class="shelf-more-card" aria-hidden="true"><span class="shelf-more-icon"><?= icon('arrow-right') ?></span></span>
                            <span class="rrow-text"><strong><?= e(t('Show all')) ?><span class="visually-hidden">: <?= e($title) ?></span></strong></span>
                        </a>
                    </li>
                <?php elseif ($moreUrl): ?>
                    <li class="shelf-more">
                        <a class="shelf-more-card" href="<?= e($moreUrl) ?>">
                            <span class="shelf-more-label"><?= e(t('Show all')) ?><span class="visually-hidden">: <?= e($title) ?></span></span>
                            <span class="shelf-more-icon" aria-hidden="true"><?= icon('arrow-right') ?></span>
                        </a>
                    </li>
                <?php endif; ?>
            </ul>
        </div>
    </section>
    <?php
}

/**
 * Icon for a genre, picked by keywords in its name (German and English). Genres are free text, so unknown ones get
 * a bookmark.
 */
function genre_icon(string $genre): string
{
    $map = [
        'genre-crime'      => ['krimi', 'thriller', 'crime', 'detektiv', 'mystery', 'spannung'],
        'genre-scifi'      => ['science', 'sci-fi', 'scifi', 'zukunft', 'weltraum'],
        'genre-fantasy'    => ['fantasy', 'märchen', 'fairy', 'magie', 'sage'],
        'genre-horror'     => ['horror', 'grusel', 'gothic'],
        'genre-romance'    => ['liebe', 'romance', 'romantik', 'romantasy'],
        'genre-kids'       => ['kinder', 'children', 'bilderbuch', 'picture'],
        'genre-youth'      => ['jugend', 'young', 'teen', 'schule'],
        'genre-classic'    => ['klassik', 'classic'],
        'genre-history'    => ['histor', 'geschicht', 'history'],
        'genre-biography'  => ['biogra', 'memoir'],
        'genre-nonfiction' => ['sachbuch', 'non-fiction', 'nonfiction', 'wissen', 'ratgeber', 'science', 'philosoph', 'psycholog'],
        'genre-poetry'     => ['lyrik', 'gedicht', 'poe', 'poetry'],
        'genre-drama'      => ['drama', 'theater', 'theatre', 'bühne'],
        'genre-cooking'    => ['koch', 'cook', 'back', 'rezept', 'ernährung'],
        'genre-travel'     => ['reise', 'travel', 'länder', 'geograph'],
        'genre-nature'     => ['natur', 'nature', 'garten', 'garden', 'tier', 'animal', 'umwelt'],
        'genre-art'        => ['kunst', 'design', 'foto', 'malen', 'painting'],
        'genre-music'      => ['musik', 'music'],
        'genre-humour'     => ['humor', 'humour', 'comedy', 'satire', 'witz', 'comic', 'manga'],
        'genre-novel'      => ['roman', 'novel', 'erzählung', 'fiction', 'belletristik', 'literatur', 'story'],
    ];
    $name = mb_strtolower($genre);
    foreach ($map as $icon => $words) {
        foreach ($words as $w) {
            if (str_contains($name, $w)) {
                return $icon;
            }
        }
    }
    return 'genre-other';
}

/** A genre tile with its icon. $i picks the tint; $icon overrides the icon picked from the name. */
function reader_genre_tile(string $name, string $href, int $i, string $icon = ''): void
{
    ?>
    <a class="genre-tile <?= $icon === 'genre-all' ? 'genre-tile-all' : 'genre-tint-' . $i % 8 ?>" href="<?= e($href) ?>">
        <span class="genre-tile-icon" aria-hidden="true"><?= icon($icon ?: genre_icon($name)) ?></span>
        <span class="genre-tile-name"><?= e($name) ?></span>
    </a>
    <?php
}
