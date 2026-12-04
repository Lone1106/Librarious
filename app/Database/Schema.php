<?php

declare(strict_types=1);

namespace App\Database;

use CodeIgniter\Database\SQLite3\Connection;
use Config\Services;

/**
 * Keeps the database schema up to date on every request – simple webhosting has no command line for `spark migrate`.
 *
 * The migrations in app/Database/Migrations run in order; afterwards PRAGMA user_version holds their number, so a
 * request only has to compare two numbers.
 *
 * To change the schema, add a migration (php spark make:migration) – never edit one that has been released.
 */
final class Schema
{
    public static function update(Connection $db): void
    {
        $files   = glob(APPPATH . 'Database/Migrations/*.php') ?: [];
        $version = (int) $db->connID->querySingle('PRAGMA user_version');
        if ($version >= count($files)) {
            return;
        }

        $runner = Services::migrations(null, $db, false);
        $runner->setNamespace('App');

        $runner->latest();

        $applied = count($runner->getHistory());
        $db->connID->exec('PRAGMA user_version = ' . $applied);
    }
}
