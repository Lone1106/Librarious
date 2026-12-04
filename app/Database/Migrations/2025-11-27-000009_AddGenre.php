<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Migration;

/** Genre of a book (one per title) – catalogue filter and the genre tiles on the members' start page. */
class AddGenre extends Migration
{
    public function up(): void
    {
        $this->transaction(<<<'SQL'
            ALTER TABLE titles ADD COLUMN genre TEXT;
            CREATE INDEX idx_titles_genre ON titles (genre);
            SQL);
    }

    public function down(): void
    {
        $this->transaction('DROP INDEX idx_titles_genre; ALTER TABLE titles DROP COLUMN genre;');
    }
}
