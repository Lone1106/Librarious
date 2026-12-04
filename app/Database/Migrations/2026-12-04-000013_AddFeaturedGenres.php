<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Migration;

/**
 * Administrators choose which genres the members' start page shows (Settings → Genres, at most
 * GenreModel::MAX_FEATURED). Until now it showed the genres with the most books – those are chosen to begin with, so
 * the start page looks the same after the update.
 */
class AddFeaturedGenres extends Migration
{
    public function up(): void
    {
        $this->transaction(<<<'SQL'
            ALTER TABLE genres ADD COLUMN featured INTEGER NOT NULL DEFAULT 0;
            UPDATE genres SET featured = 1 WHERE id IN (
                SELECT g.id FROM genres g
                WHERE (SELECT COUNT(*) FROM titles t WHERE t.genre = g.name) > 0
                ORDER BY (SELECT COUNT(*) FROM titles t WHERE t.genre = g.name) DESC, g.name COLLATE ALPHA
                LIMIT 7
            );
            SQL);
    }

    public function down(): void
    {
        $this->transaction('ALTER TABLE genres DROP COLUMN featured;');
    }
}
