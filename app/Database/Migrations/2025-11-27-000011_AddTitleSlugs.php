<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Migration;
use App\Models\TitleModel;

/** Readable book addresses (/book/die-vermessung-der-welt) – see TitleModel::slugFor(). */
class AddTitleSlugs extends Migration
{
    public function up(): void
    {
        $this->transaction(function (): void {
            $this->db->connID->exec('ALTER TABLE titles ADD COLUMN slug TEXT');
            $taken = [];
            foreach ($this->db->query('SELECT id, title, authors FROM titles ORDER BY id')->getResultArray() as $t) {
                $slug = TitleModel::slugFor($t, static fn (string $s): bool => isset($taken[$s]));
                $taken[$slug] = true;
                $this->db->query('UPDATE titles SET slug = ? WHERE id = ?', [$slug, $t['id']]);
            }
            $this->db->connID->exec('CREATE UNIQUE INDEX idx_titles_slug ON titles (slug)');
        });
    }

    public function down(): void
    {
        $this->transaction('DROP INDEX idx_titles_slug; ALTER TABLE titles DROP COLUMN slug;');
    }
}
