<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

/*
 * Housekeeping that would normally be a cron job. Runs at most once per hour, triggered by a normal
 * page request of a signed-in user – so it works on simple webhosting without cron. It runs after that user's page
 * has been sent (schedule_maintenance()), so nobody waits for its e-mails.
 */

const MAINTENANCE_INTERVAL          = 3600;
const MAINTENANCE_MAX_MAILS         = 25; // reminder/overdue e-mails per run – the rest follow with the next run
const MAINTENANCE_MAX_MAIL_FAILURES = 3;  // no more e-mails in this run after this many failed ones

/**
 * Run the housekeeping (if due) once the current page has been sent. With PHP-FPM or LiteSpeed the visitor gets the
 * page right away; elsewhere it has arrived completely, only the connection stays open a little longer.
 */
function schedule_maintenance(): void
{
    if (time() - (int)setting('maintenance_at', '0') < MAINTENANCE_INTERVAL) {
        return;
    }
    register_shutdown_function(static function (): void {
        // Release the session first – it is locked while open, so the visitor's next click would wait for us
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } elseif (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        }
        ignore_user_abort(true);
        try {
            run_maintenance();
        } catch (Throwable $ex) {
            log_error('Maintenance failed', $ex); // the next run (in an hour) tries again
        }
    });
}

function run_maintenance(): void
{
    if (time() - (int)setting('maintenance_at', '0') < MAINTENANCE_INTERVAL) {
        return;
    }
    // Claim the run atomically, so two simultaneous requests can't both run it
    $db = db();
    $now = time();
    $db->exec("INSERT OR IGNORE INTO settings (key, value) VALUES ('maintenance_at', '0')");
    $st = $db->prepare("UPDATE settings SET value = ? WHERE key = 'maintenance_at' AND CAST(value AS INTEGER) <= ?");
    $st->execute([(string)$now, $now - MAINTENANCE_INTERVAL]);
    settings_all(true);
    if ($st->rowCount() === 0) {
        return;
    }
    $system = ['id' => null, 'name' => 'System'];

    // 1. Exit date reached → status "former"
    $st = $db->prepare("SELECT * FROM members WHERE deleted_at IS NULL AND status != 'former' AND left_at IS NOT NULL AND left_at <= ?");
    $st->execute([date('Y-m-d')]);
    foreach ($st->fetchAll() as $m) {
        $db->prepare("UPDATE members SET status = 'former', updated_at = ? WHERE id = ?")->execute([now(), $m['id']]);
        audit('member.updated', 'member', (int)$m['id'], member_name($m), ['status' => [$m['status'], 'former']], $system);
    }
    // Former members can't borrow any more: remove the access they still have (account, open reservations) – this
    // also catches members who became former elsewhere, e.g. by an import before imports did this themselves
    $st = $db->query("SELECT * FROM members m WHERE deleted_at IS NULL AND status = 'former'
        AND (EXISTS (SELECT 1 FROM users u WHERE u.member_id = m.id)
             OR EXISTS (SELECT 1 FROM loans l WHERE l.member_id = m.id AND l.status = 'reserved'))");
    foreach ($st->fetchAll() as $m) {
        revoke_member_access($m, $system);
    }

    // 2. Empty the recycle bin after TRASH_DAYS
    $st = $db->prepare('SELECT * FROM members WHERE deleted_at IS NOT NULL AND deleted_at < ?');
    $st->execute([date('Y-m-d H:i:s', strtotime('-' . TRASH_DAYS . ' days'))]);
    foreach ($st->fetchAll() as $m) {
        purge_member($m, $system);
    }

    // 3. Old change log entries, expired login codes, "stay signed in" tokens and sign-in blocks
    $db->prepare('DELETE FROM audit_log WHERE created_at < ?')->execute([date('Y-m-d H:i:s', strtotime('-' . AUDIT_RETENTION_DAYS . ' days'))]);
    $db->prepare('DELETE FROM login_codes WHERE expires_at < ?')->execute([time()]);
    $db->prepare('DELETE FROM remember_tokens WHERE expires_at < ?')->execute([time()]);
    $db->prepare('DELETE FROM login_throttle WHERE COALESCE(locked_until, 0) < ? AND window_start < ?')
        ->execute([time(), time() - THROTTLE_DAY]); // rows of the daily limits must survive their whole window

    // 4. Lending: expired reservations, reminders, overdue notices, old history (see library.php)
    lending_maintenance($system);

    // 5. Old error log files and backup copies left behind
    log_cleanup();
    backup_cleanup();
}
