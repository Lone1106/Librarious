<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Migration;

/** Members sign in with an e-mail code only (no password); "stay signed in" tokens for member accounts. */
class CreateRememberTokens extends Migration
{
    public function up(): void
    {
        $this->transaction(<<<'SQL'
            UPDATE users SET password_hash = '' WHERE role = 'member';
            DROP TABLE password_tokens;
            CREATE TABLE remember_tokens (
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
            DROP TABLE remember_tokens;
            CREATE TABLE password_tokens (
                id          INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id     INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                token_hash  TEXT    NOT NULL UNIQUE,
                expires_at  INTEGER NOT NULL
            );
            SQL);
    }
}
