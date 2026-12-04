<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Migration;

/** Library: titles (one per ISBN), physical copies, loans/reservations, member accounts. */
class CreateLibraryTables extends Migration
{
    public function up(): void
    {
        $this->transaction(<<<'SQL'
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
            SQL);
    }

    public function down(): void
    {
        $this->transaction(<<<'SQL'
            DROP TABLE password_tokens;
            DROP INDEX idx_users_member;
            ALTER TABLE users DROP COLUMN member_id;
            DROP TABLE loans;
            DROP TABLE copies;
            DROP TABLE titles;
            SQL);
    }
}
