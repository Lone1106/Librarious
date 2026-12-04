<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    if (!is_dir(DATA_DIR) && !mkdir(DATA_DIR, 0775, true) && !is_dir(DATA_DIR)) {
        throw new RuntimeException('Cannot create data directory: ' . DATA_DIR);
    }
    $dsn = 'sqlite:' . DATA_DIR . '/librarious.sqlite';
    $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
    // PHP 8.4+ has a SQLite-specific class (its createFunction() replaces PDO::sqliteCreateFunction())
    $pdo = class_exists('Pdo\Sqlite') ? new Pdo\Sqlite($dsn, null, null, $options) : new PDO($dsn, null, null, $options);
    // fold(): lower case for every alphabet – SQLite's own LIKE and lower() only know A–Z, so "über" wouldn't find "Über"
    $fold = static fn(mixed $s): ?string => $s === null ? null : mb_strtolower((string)$s);
    $pdo instanceof Pdo\Sqlite ? $pdo->createFunction('fold', $fold, 1) : $pdo->sqliteCreateFunction('fold', $fold, 1);
    // ALPHA: alphabetical order with umlauts next to their base letter (compare_alphabetically() in helpers.php).
    // Only used in queries, never in the schema – the database stays readable by any SQLite tool.
    $pdo instanceof Pdo\Sqlite ? $pdo->createCollation('ALPHA', 'compare_alphabetically')
                               : $pdo->sqliteCreateCollation('ALPHA', 'compare_alphabetically');
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA busy_timeout = 5000');
    // Overwrite deleted content with zeros – otherwise erased member data stays readable in the database file
    $pdo->exec('PRAGMA secure_delete = ON');
    db_migrate($pdo);
    return $pdo;
}

/**
 * Simple versioned migrations using SQLite's user_version pragma.
 * To change the schema, append a new entry (SQL string or callable) – never edit applied ones.
 */
function db_migrate(PDO $pdo): void
{
    $migrations = [
        1 => <<<'SQL'
            CREATE TABLE users (
                id             INTEGER PRIMARY KEY AUTOINCREMENT,
                name           TEXT    NOT NULL,
                email          TEXT    NOT NULL UNIQUE COLLATE NOCASE,
                password_hash  TEXT    NOT NULL,
                failed_logins  INTEGER NOT NULL DEFAULT 0,
                locked_until   INTEGER,
                last_login_at  TEXT,
                created_at     TEXT    NOT NULL
            );

            CREATE TABLE login_codes (
                id          INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id     INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                code_hash   TEXT    NOT NULL,
                expires_at  INTEGER NOT NULL,
                attempts    INTEGER NOT NULL DEFAULT 0
            );

            CREATE TABLE members (
                id          INTEGER PRIMARY KEY AUTOINCREMENT,
                member_no   TEXT,
                first_name  TEXT NOT NULL,
                last_name   TEXT NOT NULL,
                email       TEXT,
                phone       TEXT,
                street      TEXT,
                zip         TEXT,
                city        TEXT,
                joined_at   TEXT,
                status      TEXT NOT NULL DEFAULT 'active',
                notes       TEXT,
                created_at  TEXT NOT NULL,
                updated_at  TEXT NOT NULL
            );
            CREATE INDEX idx_members_name ON members (last_name, first_name);

            CREATE TABLE settings (
                key    TEXT PRIMARY KEY,
                value  TEXT NOT NULL DEFAULT ''
            );
        SQL,

        // Privacy policy consent date + unique member numbers.
        // (Pre-release databases still had a birth_date column, which is removed here.)
        2 => function (PDO $pdo): void {
            $cols = array_column($pdo->query('PRAGMA table_info(members)')->fetchAll(), 'name');
            if (in_array('birth_date', $cols, true)) {
                $pdo->exec('ALTER TABLE members DROP COLUMN birth_date');
            }
            $pdo->exec('ALTER TABLE members ADD COLUMN privacy_accepted_at TEXT');
            $pdo->exec('CREATE UNIQUE INDEX idx_members_no ON members (member_no) WHERE member_no IS NOT NULL');
        },

        // Exit date, recycle bin, anonymisation, read-only role, change log
        3 => <<<'SQL'
            ALTER TABLE members ADD COLUMN left_at TEXT;
            ALTER TABLE members ADD COLUMN deleted_at TEXT;
            ALTER TABLE members ADD COLUMN anonymised_at TEXT;
            CREATE INDEX idx_members_deleted ON members (deleted_at);

            ALTER TABLE users ADD COLUMN role TEXT NOT NULL DEFAULT 'admin';

            CREATE TABLE audit_log (
                id           INTEGER PRIMARY KEY AUTOINCREMENT,
                created_at   TEXT    NOT NULL,
                user_id      INTEGER,
                user_name    TEXT,
                action       TEXT    NOT NULL,
                entity_type  TEXT,
                entity_id    INTEGER,
                entity_label TEXT,
                details      TEXT
            );
            CREATE INDEX idx_audit_entity ON audit_log (entity_type, entity_id);
            CREATE INDEX idx_audit_created ON audit_log (created_at);
        SQL,

        // Optional IBAN (encrypted, see src/crypto.php)
        4 => 'ALTER TABLE members ADD COLUMN iban TEXT;',

        // Sign-in throttling per IP address and per account (see src/auth.php)
        5 => <<<'SQL'
            CREATE TABLE login_throttle (
                key           TEXT    PRIMARY KEY,
                fails         INTEGER NOT NULL DEFAULT 0,
                window_start  INTEGER NOT NULL,
                locked_until  INTEGER
            );
        SQL,

        // Library: titles (one per ISBN), physical copies, loans/reservations, member accounts
        6 => <<<'SQL'
            CREATE TABLE titles (
                id           INTEGER PRIMARY KEY AUTOINCREMENT,
                isbn         TEXT UNIQUE,
                title        TEXT NOT NULL,
                subtitle     TEXT,
                authors      TEXT,
                publisher    TEXT,
                published    TEXT,
                pages        INTEGER,
                language     TEXT,
                description  TEXT,
                cover        TEXT,
                created_at   TEXT NOT NULL,
                updated_at   TEXT NOT NULL
            );
            CREATE INDEX idx_titles_title ON titles (title COLLATE NOCASE);

            CREATE TABLE copies (
                id            INTEGER PRIMARY KEY AUTOINCREMENT,
                title_id      INTEGER NOT NULL REFERENCES titles(id) ON DELETE CASCADE,
                inventory_no  TEXT NOT NULL UNIQUE,
                note          TEXT,
                created_at    TEXT NOT NULL
            );
            CREATE INDEX idx_copies_title ON copies (title_id);

            -- status: reserved → lent → returned, or reserved → cancelled / expired.
            -- member_id becomes NULL when the member is deleted or anonymised (reading history is personal data).
            CREATE TABLE loans (
                id               INTEGER PRIMARY KEY AUTOINCREMENT,
                copy_id          INTEGER NOT NULL REFERENCES copies(id) ON DELETE CASCADE,
                member_id        INTEGER REFERENCES members(id) ON DELETE SET NULL,
                status           TEXT NOT NULL,
                reserved_at      TEXT,
                pickup_until     TEXT,
                lent_at          TEXT,
                due_at           TEXT,
                returned_at      TEXT,
                reminder_sent_at TEXT,
                overdue_sent_at  TEXT,
                created_at       TEXT NOT NULL
            );
            -- A copy can only have one open loan or reservation at a time
            CREATE UNIQUE INDEX idx_loans_open_copy ON loans (copy_id) WHERE status IN ('reserved', 'lent');
            CREATE INDEX idx_loans_member ON loans (member_id, status);
            CREATE INDEX idx_loans_status ON loans (status, due_at);

            -- Sign-in accounts for members (role 'member'); staff accounts may be linked to a member too
            ALTER TABLE users ADD COLUMN member_id INTEGER REFERENCES members(id) ON DELETE SET NULL;
            CREATE UNIQUE INDEX idx_users_member ON users (member_id) WHERE member_id IS NOT NULL;

            -- One-time links to set a password (invitation / reset by an administrator)
            CREATE TABLE password_tokens (
                id          INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id     INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                token_hash  TEXT    NOT NULL UNIQUE,
                expires_at  INTEGER NOT NULL
            );
        SQL,

        // Members sign in with an e-mail code only (no password); "stay signed in" tokens for member accounts
        7 => <<<'SQL'
            UPDATE users SET password_hash = '' WHERE role = 'member';
            DROP TABLE password_tokens;
            CREATE TABLE remember_tokens (
                id          INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id     INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                token_hash  TEXT    NOT NULL UNIQUE,
                expires_at  INTEGER NOT NULL
            );
        SQL,

        // Change log: the member behind a member account's own entries (sign-ins, reservations), so the member's name
        // can be removed from them when the member is anonymised or deleted – the account itself is gone by then
        8 => <<<'SQL'
            ALTER TABLE audit_log ADD COLUMN user_member_id INTEGER;
            UPDATE audit_log SET user_member_id = (SELECT u.member_id FROM users u WHERE u.id = audit_log.user_id)
             WHERE user_id IN (SELECT id FROM users WHERE role = 'member' AND member_id IS NOT NULL);
            CREATE INDEX idx_audit_user_member ON audit_log (user_member_id) WHERE user_member_id IS NOT NULL;
        SQL,

        // Genre of a book (one per title) – catalogue filter and the genre tiles on the members' start page
        9 => <<<'SQL'
            ALTER TABLE titles ADD COLUMN genre TEXT;
            CREATE INDEX idx_titles_genre ON titles (genre);
        SQL,

        // Genres are a list maintained by administrators (Settings → Genres); books pick one. titles.genre keeps the
        // name, so renaming a genre updates its books (rename_genre()). Genres already typed in become the list.
        10 => <<<'SQL'
            CREATE TABLE genres (
                id          INTEGER PRIMARY KEY AUTOINCREMENT,
                name        TEXT NOT NULL,
                created_at  TEXT NOT NULL
            );
            CREATE UNIQUE INDEX idx_genres_name ON genres (name COLLATE NOCASE);
            INSERT INTO genres (name, created_at)
                SELECT MIN(genre), datetime('now') FROM titles WHERE genre IS NOT NULL AND genre != '' GROUP BY lower(genre);
        SQL,

        // Readable book addresses (/book/die-vermessung-der-welt) – see title_slug_for()
        11 => function (PDO $pdo): void {
            $pdo->exec('ALTER TABLE titles ADD COLUMN slug TEXT');
            $taken = [];
            $set = $pdo->prepare('UPDATE titles SET slug = ? WHERE id = ?');
            foreach ($pdo->query('SELECT id, title, authors FROM titles ORDER BY id')->fetchAll() as $t) {
                $slug = title_slug_for($t, fn(string $s) => isset($taken[$s]));
                $taken[$slug] = true;
                $set->execute([$slug, $t['id']]);
            }
            $pdo->exec('CREATE UNIQUE INDEX idx_titles_slug ON titles (slug)');
        },
    ];

    $version = (int)$pdo->query('PRAGMA user_version')->fetchColumn();
    foreach ($migrations as $v => $migration) {
        if ($v <= $version) {
            continue;
        }
        $pdo->beginTransaction();
        try {
            is_callable($migration) ? $migration($pdo) : $pdo->exec($migration);
            $pdo->exec('PRAGMA user_version = ' . (int)$v);
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }
}
