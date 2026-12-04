<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

/** HTML-escape a value for output. */
function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Path of the app on the server – "/" or e.g. "/library/" in a subfolder. Prefix of all links and assets. */
function base_path(): string
{
    static $path = null;
    return $path ??= rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/index.php'))), '/') . '/';
}

/**
 * Short addresses (/books, /book/12) instead of index.php?p=…: on when the rewrite rules in .htaccess run – they set
 * LIBRARIOUS_PRETTY_URLS. Hosts that ignore .htaccess get the long form, which always works.
 * config.php → 'pretty_urls' => true/false overrides the detection (e.g. nginx with its own rewrite rules).
 */
function pretty_urls(): bool
{
    static $on = null;
    if ($on === null) {
        $forced = config('pretty_urls');
        $on = is_bool($forced) ? $forced : (getenv('LIBRARIOUS_PRETTY_URLS') === '1'
            || ($_SERVER['LIBRARIOUS_PRETTY_URLS'] ?? '') === '1' || ($_SERVER['REDIRECT_LIBRARIOUS_PRETTY_URLS'] ?? '') === '1');
    }
    return $on;
}

/**
 * Address of a page: /book-edit/12?x=1 (page name with "-", the id as part of the path), or index.php?p=book_edit&id=12&x=1
 * without short addresses. Root-relative, so it works from any page.
 */
function page_url(string $page, array $params = []): string
{
    if (!pretty_urls()) {
        return base_path() . 'index.php?' . http_build_query(['p' => $page] + $params);
    }
    $path = str_replace('_', '-', $page);
    $slug = isset($params['id']) && in_array($page, ['book', 'book_edit'], true) ? title_slug((int)$params['id']) : null;
    if ($slug !== null) {
        $path .= '/' . $slug;          // books by title: /book/die-vermessung-der-welt
        unset($params['id']);
    } elseif (isset($params['id']) && ctype_digit((string)$params['id'])) {
        $path .= '/' . $params['id'];  // everything else by number: /member-view/12
        unset($params['id']);
    }
    return base_path() . $path . ($params ? '?' . http_build_query($params) : '');
}

/** Link to a page. The start page (home_page()) without parameters is just the site address. */
function url(string $page, array $params = []): string
{
    return !$params && $page === home_page() ? base_path() : page_url($page, $params);
}

/**
 * For GET forms (search, filters): their action is page_url($page), but a browser drops the query string of the
 * action – with long addresses the page name has to travel as a hidden field.
 */
function page_field(string $page): string
{
    return pretty_urls() ? '' : '<input type="hidden" name="p" value="' . e($page) . '">';
}

function redirect(string $page, array $params = []): never
{
    header('Location: ' . url($page, $params));
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** Trimmed string from POST data. */
function post(string $key): string
{
    $v = $_POST[$key] ?? '';
    return is_string($v) ? trim($v) : '';
}

/** Trimmed string from the query string. */
function query(string $key): string
{
    $v = $_GET[$key] ?? '';
    return is_string($v) ? trim($v) : '';
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443')
        // Set by a proxy that handles HTTPS – any visitor could send it too, so it only counts if a proxy can have set it
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' && request_via_proxy());
}

/**
 * Can this request have come through a proxy or CDN? Yes if one is configured (config.php → client_ip_header), or if
 * the connection comes from this server or the local network – where hosting providers put their own proxies.
 */
function request_via_proxy(): bool
{
    if ((string)config('client_ip_header', '') !== '') {
        return true;
    }
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    return filter_var($ip, FILTER_VALIDATE_IP) !== false
        && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
}

/**
 * Host name of the site (with port, if any) for redirects and e-mails: from config.php → base_url if set – visitors
 * can send any Host header – otherwise from the request. Null if the request's host isn't a plain host name.
 */
function app_host(): ?string
{
    $base = parse_url((string)config('base_url', ''));
    if (!empty($base['host'])) {
        return strtolower($base['host'] . (isset($base['port']) ? ':' . $base['port'] : ''));
    }
    $host = (string)($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '');
    return preg_match('/^[a-z0-9.-]+(:\d+)?$/i', $host) ? strtolower($host) : null;
}

// ---------------------------------------------------------------- flash messages

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = [$type, $message];
}

function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

// ---------------------------------------------------------------- CSRF

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = $_POST['_csrf'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(400);
        exit('Invalid or expired form token. Please go back, reload the page and try again.');
    }
}

// ---------------------------------------------------------------- config file

/** Read a value from config.php using dot notation, e.g. config('mail.smtp.host'). */
function config(string $path, mixed $default = null): mixed
{
    static $cfg = null;
    if ($cfg === null) {
        $file = APP_ROOT . '/config.php';
        $cfg = is_file($file) ? require $file : [];
        $cfg = is_array($cfg) ? $cfg : [];
    }
    $value = $cfg;
    foreach (explode('.', $path) as $key) {
        if (!is_array($value) || !array_key_exists($key, $value)) {
            return $default;
        }
        $value = $value[$key];
    }
    return $value ?? $default;
}

// ---------------------------------------------------------------- formatting / validation

function format_date(?string $date): string
{
    if (!$date) {
        return '';
    }
    $ts = strtotime($date);
    return $ts ? date(lang() === 'de' ? 'd.m.Y' : 'd M Y', $ts) : $date;
}

function format_datetime(?string $date): string
{
    if (!$date) {
        return '–';
    }
    $ts = strtotime($date);
    return $ts ? date(lang() === 'de' ? 'd.m.Y, H:i' : 'd M Y, H:i', $ts) : $date;
}

/**
 * LIKE pattern for a case-insensitive "contains" search: use it as `fold(column) LIKE :q ESCAPE '\'` (fold() is
 * registered in db.php). % and _ typed by the user are matched literally.
 */
function like_contains(string $search): string
{
    return '%' . addcslashes(mb_strtolower($search), '%_\\') . '%';
}

/**
 * Compare two texts the way people sort names and titles: case-insensitive, letters with umlauts or accents next to
 * their base letter ("Özdemir" with O, not after Z; ß as ss). Registered as SQLite collation ALPHA in db.php
 * (ORDER BY last_name COLLATE ALPHA). Uses the intl extension if installed, otherwise the table in alpha_key().
 */
function compare_alphabetically(string $a, string $b): int
{
    static $collator = null;
    $collator ??= class_exists('Collator') ? new Collator('root') : false;
    $result = $collator ? $collator->compare($a, $b) : false;
    return $result !== false ? $result : [alpha_key($a), $a] <=> [alpha_key($b), $b];
}

/** Sort key without intl: lower case, letters with diacritics replaced by their base letters. */
function alpha_key(string $s): string
{
    static $map = null;
    $map ??= array_combine(
        mb_str_split('àáâãäåāąăçćčďđèéêëēęěğìíîïīıłľĺñńňòóôõöøōőŕřśšşșťțùúûüūůűýÿźżž'),
        ['a', 'a', 'a', 'a', 'a', 'a', 'a', 'a', 'a', 'c', 'c', 'c', 'd', 'd', 'e', 'e', 'e', 'e', 'e', 'e', 'e', 'g',
         'i', 'i', 'i', 'i', 'i', 'i', 'l', 'l', 'l', 'n', 'n', 'n', 'o', 'o', 'o', 'o', 'o', 'o', 'o', 'o', 'r', 'r',
         's', 's', 's', 's', 't', 't', 'u', 'u', 'u', 'u', 'u', 'u', 'u', 'y', 'y', 'z', 'z', 'z']
    ) + ['ß' => 'ss', 'æ' => 'ae', 'œ' => 'oe', 'þ' => 'th'];
    return strtr(mb_strtolower($s), $map);
}

function valid_date(string $value): bool
{
    $d = DateTime::createFromFormat('!Y-m-d', $value);
    return $d !== false && $d->format('Y-m-d') === $value;
}

function valid_email(string $value): bool
{
    return filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
}

function mask_email(string $email): string
{
    [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
    $visible = mb_substr($local, 0, min(2, mb_strlen($local)));
    return $visible . str_repeat('•', max(1, mb_strlen($local) - mb_strlen($visible))) . '@' . $domain;
}
