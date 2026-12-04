<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\AuditModel;
use App\Models\LoanModel;
use App\Models\LoginCodeModel;
use App\Models\MemberModel;
use App\Models\RememberTokenModel;
use App\Models\SettingModel;
use App\Models\ThrottleModel;
use Config\Librarious;
use Throwable;

/**
 * Housekeeping that would normally be a cron job. Runs at most once per hour, triggered by a normal page request of
 * a signed-in user (see App\Filters\PageAccess) – so it works on simple webhosting without cron. It runs after that
 * user's page has been sent, so nobody waits for its e-mails.
 * With a cron job (php spark librarious:maintenance, or bin/cron.php) it runs on time even when nobody visits – the visits
 * then rarely find anything left to do.
 * A test version (librarious.testMode – a public dummy) keeps its data as it is: only the technical clean-up runs
 * (login codes, sign-in blocks, log files), nothing that changes members, loans, the recycle bin or the change log.
 */
final class Maintenance
{
    public const INTERVAL          = 3600;
    public const MAX_MAILS         = 25; // reminder/overdue e-mails per run – the rest follow with the next run
    public const MAX_MAIL_FAILURES = 3;  // no more e-mails in this run after this many failed ones
    public const LOG_KEEP_MONTHS   = 12; // error log files are kept this long
    public const CRON_GAP          = 300; // a cron run is skipped if the housekeeping ran less than this ago (seconds)

    private static bool $scheduled = false;

    /**
     * Run the housekeeping (if due) once the current page has been sent. With PHP-FPM or LiteSpeed the visitor gets the
     * page right away; elsewhere it has arrived completely, only the connection stays open a little longer.
     */
    public static function schedule(): void
    {
        if (self::$scheduled || time() - (int) setting('maintenance_at', '0') < self::INTERVAL) {
            return;
        }
        self::$scheduled = true;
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
                self::run();
            } catch (Throwable $ex) {
                log_error('Maintenance failed', $ex); // the next run (in an hour) tries again
            }
        });
    }

    /**
     * Run the housekeeping unless it ran less than $gap seconds ago (visits: an hour; cron: CRON_GAP – so an hourly cron
     * job isn't skipped because a visit came first). Returns whether it ran.
     */
    public static function run(int $gap = self::INTERVAL): bool
    {
        if (time() - (int) setting('maintenance_at', '0') < $gap
            || ! model(SettingModel::class)->claimMaintenance(time(), $gap)) {
            return false;
        }
        if (test_mode()) {
            self::cleanupTechnical();

            return true;
        }
        $system   = ['id' => null, 'name' => 'System'];
        $members  = model(MemberModel::class);
        $accounts = new MemberAccounts();

        // 1. Exit date reached → status "former"
        foreach ($members->exitDateReached() as $m) {
            $members->setFormer((int) $m['id']);
            audit('member.updated', 'member', (int) $m['id'], MemberModel::displayName($m), ['status' => [$m['status'], 'former']], $system);
        }
        // Former members can't borrow any more: remove the access they still have (account, open reservations) – this
        // also catches members who became former elsewhere, e.g. by an import before imports did this themselves
        foreach ($members->formerWithAccess() as $m) {
            $accounts->revokeAccess($m, $system);
        }

        // 2. Empty the recycle bin after TRASH_DAYS
        foreach ($members->trashedBefore(date('Y-m-d H:i:s', strtotime('-' . MemberModel::TRASH_DAYS . ' days'))) as $m) {
            $members->purge($m, $system);
        }

        // 3. Old change log entries
        model(AuditModel::class)->cleanup();

        // 4. Lending: expired reservations, reminders, overdue notices, old history
        model(LoanModel::class)->maintenance($system);

        // 5. Expired login codes, "stay signed in" tokens, sign-in blocks, old log files, backup copies left behind
        self::cleanupTechnical();

        return true;
    }

    /** The clean-up that touches no library data – also in a test version. */
    private static function cleanupTechnical(): void
    {
        model(LoginCodeModel::class)->deleteExpired();
        model(RememberTokenModel::class)->deleteExpired();
        model(ThrottleModel::class)->cleanup(Auth::THROTTLE_DAY);
        self::cleanupLogs();
        self::cleanupBackups();
    }

    /** Delete log files older than LOG_KEEP_MONTHS. */
    private static function cleanupLogs(): void
    {
        $cutoff = date('Y-m-d', strtotime('-' . self::LOG_KEEP_MONTHS . ' months'));
        foreach (glob(WRITEPATH . 'logs/log-*.log') ?: [] as $file) {
            if (preg_match('/log-(\d{4}-\d{2}-\d{2})\.log$/', $file, $m) && $m[1] < $cutoff) {
                @unlink($file);
            }
        }
    }

    /** Delete backup copies left behind, e.g. after a server crash during a download. */
    private static function cleanupBackups(): void
    {
        foreach (glob(config(Librarious::class)->dataDir() . '/backup-*.sqlite') ?: [] as $file) {
            if (filemtime($file) < time() - 3600) {
                @unlink($file);
            }
        }
    }
}
