<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Migration;

/**
 * Administrators can get an e-mail for every new reservation (Settings → Users, one checkbox per administrator).
 * Off for everyone at first.
 */
class AddReservationNotify extends Migration
{
    public function up(): void
    {
        $this->transaction('ALTER TABLE users ADD COLUMN notify_reservations INTEGER NOT NULL DEFAULT 0');
    }

    public function down(): void
    {
        $this->transaction('ALTER TABLE users DROP COLUMN notify_reservations');
    }
}
