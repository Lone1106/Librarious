<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Migration;
use App\Libraries\GenreStyle;

/**
 * Icon and colour per genre (Settings → Genres, see App\Libraries\GenreStyle). Existing genres get an icon picked from
 * their name, and the colours in the order the start page handed them out – so the start page keeps its colours.
 */
class AddGenreStyle extends Migration
{
    public function up(): void
    {
        $this->transaction(function (): void {
            $this->db->connID->exec('ALTER TABLE genres ADD COLUMN icon TEXT; ALTER TABLE genres ADD COLUMN color TEXT;');
            $genres = $this->db->table('genres')->select('id, name')->orderBy('featured', 'DESC')
                ->orderBy('name COLLATE ALPHA', '', false)->get()->getResultArray();
            foreach ($genres as $i => $genre) {
                $this->db->table('genres')->where('id', $genre['id'])
                    ->update(['icon' => GenreStyle::guessIcon($genre['name']), 'color' => GenreStyle::colorInTurn($i)]);
            }
        });
    }

    public function down(): void
    {
        $this->transaction('ALTER TABLE genres DROP COLUMN color; ALTER TABLE genres DROP COLUMN icon;');
    }
}
