<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Migration;

/**
 * Genre colours become free colours (#rrggbb, colour picker) instead of names from a fixed palette – the named colours
 * are replaced by the colour they stood for, so every tile keeps its colour.
 */
class GenreColorHex extends Migration
{
    private const NAMED = [
        'red' => '#be123c', 'orange' => '#c2410c', 'ochre' => '#b45309', 'olive' => '#4d7c0f', 'green' => '#047857',
        'teal' => '#0f766e', 'petrol' => '#0e7490', 'blue' => '#1d4ed8', 'indigo' => '#4338ca', 'purple' => '#6d28d9',
        'magenta' => '#a21caf', 'pink' => '#be185d', 'brown' => '#92400e', 'grey' => '#44403c',
    ];

    public function up(): void
    {
        $this->transaction(function (): void {
            foreach (self::NAMED as $name => $hex) {
                $this->db->table('genres')->where('color', $name)->update(['color' => $hex]);
            }
        });
    }

    public function down(): void
    {
        $this->transaction(function (): void {
            foreach (self::NAMED as $name => $hex) {
                $this->db->table('genres')->where('color', $hex)->update(['color' => $name]);
            }
        });
    }
}
