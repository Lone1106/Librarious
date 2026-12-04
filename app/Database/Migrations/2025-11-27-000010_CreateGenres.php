<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Migration;

/**
 * Genres are a list maintained by administrators (Settings → Genres); books pick one. titles.genre keeps the name, so
 * renaming a genre updates its books (GenreModel::rename()). Genres already typed in become the list.
 */
class CreateGenres extends Migration
{
    public function up(): void
    {
        $this->transaction(<<<'SQL'
            CREATE TABLE genres (
                id          INTEGER PRIMARY KEY AUTOINCREMENT,
                name        TEXT NOT NULL,
                created_at  TEXT NOT NULL
            );
            CREATE UNIQUE INDEX idx_genres_name ON genres (name COLLATE NOCASE);
            INSERT INTO genres (name, created_at)
                SELECT MIN(genre), datetime('now') FROM titles WHERE genre IS NOT NULL AND genre != '' GROUP BY lower(genre);
            SQL);
    }

    public function down(): void
    {
        $this->transaction('DROP TABLE genres;');
    }
}
