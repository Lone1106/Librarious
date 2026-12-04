<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

/*
 * Change log (audit trail): who changed what and when.
 *
 * Entries store the action key, the affected record and – for updates – old and new values.
 * Because those values are personal data, they are scrubbed when a member is deleted permanently
 * or anonymised, and entries older than AUDIT_RETENTION_DAYS are removed (see maintenance.php).
 */

const AUDIT_RETENTION_DAYS = 3 * 365;

/** Action keys → English labels (translation keys). */
const AUDIT_ACTIONS = [
    'member.created'    => 'Member created',
    'member.updated'    => 'Member updated',
    'member.deleted'    => 'Member moved to recycle bin',
    'member.restored'   => 'Member restored',
    'member.purged'     => 'Member deleted permanently',
    'member.anonymised' => 'Member anonymised',
    'member.iban_viewed' => 'IBAN viewed',
    'members.imported'  => 'CSV import',
    'members.exported'  => 'CSV export',
    'backup.downloaded' => 'Backup downloaded',
    'log.exported'      => 'Change log downloaded',
    'user.login'        => 'Signed in',
    'user.created'      => 'User added',
    'user.deleted'      => 'User deleted',
    'user.role_changed' => 'Role changed',
    'settings.updated'  => 'Settings changed',
    'book.created'      => 'Book added',
    'book.updated'      => 'Book updated',
    'genre.created'     => 'Genre added',
    'genre.renamed'     => 'Genre renamed',
    'genre.deleted'     => 'Genre deleted',
    'book.deleted'      => 'Book deleted',
    'copy.added'        => 'Copies added',
    'copy.deleted'      => 'Copy removed',
    'loan.reserved'     => 'Book reserved',
    'loan.lent'         => 'Book lent',
    'loan.returned'     => 'Book returned',
    'loan.extended'     => 'Loan extended',
    'loan.cancelled'    => 'Reservation cancelled',
    'loan.expired'      => 'Reservation expired',
    'member.invited'    => 'Invitation sent',
    'member.password_link' => 'Password link sent',
    'member.account_linked' => 'Staff account linked',
    'member.access_revoked' => 'Library access removed',
    'user.password_set' => 'Password set',
];

/**
 * Write a log entry. $details: free key/value data; for changes use ['field' => [old, new]].
 * $user defaults to the signed-in user; pass ['id' => null, 'name' => 'System'] for automatic actions.
 */
function audit(string $action, ?string $entityType = null, ?int $entityId = null, ?string $entityLabel = null,
               array $details = [], ?array $user = null): void
{
    $user ??= current_user();
    // Entries a member makes with their own account are tied to the member, see audit_scrub_member()
    $userMemberId = ($user['role'] ?? '') === 'member' ? ($user['member_id'] ?? null) : null;
    db()->prepare('INSERT INTO audit_log (created_at, user_id, user_name, user_member_id, action, entity_type, entity_id, entity_label, details)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([now(), $user['id'] ?? null, $user['name'] ?? 'System', $userMemberId, $action, $entityType, $entityId, $entityLabel,
                   $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null]);
}

/** Who made an entry: the user's name, "System", or a placeholder once the member's personal data was removed. */
function audit_user_label(array $entry): string
{
    return match ($entry['user_name']) {
        null     => t('Anonymised member'),
        'System' => t('System'),
        default  => (string)$entry['user_name'],
    };
}

/**
 * IBAN change for the log – only "added / changed / removed", never the value itself.
 * $old: stored (encrypted) value, $new: value about to be saved (plain = newly entered, encrypted = unchanged).
 */
function audit_iban_change(?string $old, string $new): ?string
{
    $old = (string)$old;
    return match (true) {
        $new === '' && $old !== ''                   => 'removed',
        $new !== '' && !is_encrypted($new) && $old === '' => 'added',
        $new !== '' && !is_encrypted($new)           => 'changed',
        default                                      => null,
    };
}

/** Field-by-field differences between two records: ['field' => [old, new]] (only changed fields). */
function audit_diff(array $old, array $new, array $fields): array
{
    $diff = [];
    foreach ($fields as $f) {
        $a = (string)($old[$f] ?? '');
        $b = (string)($new[$f] ?? '');
        if ($a !== $b) {
            $diff[$f] = [$a, $b];
        }
    }
    return $diff;
}

/**
 * Remove personal data about a member from the log (after permanent deletion or anonymisation): entries about the
 * member, and the member's name on entries they made with their own account (sign-ins, reservations, cancellations).
 */
function audit_scrub_member(int $memberId): void
{
    db()->prepare("UPDATE audit_log SET entity_label = NULL, details = NULL WHERE entity_type = 'member' AND entity_id = ?")
        ->execute([$memberId]);
    db()->prepare("UPDATE audit_log SET user_name = NULL,
                       entity_label = CASE WHEN entity_type = 'user' THEN NULL ELSE entity_label END
                   WHERE user_member_id = ?")
        ->execute([$memberId]);
}

/** Load log entries, newest first. */
function audit_entries(int $limit, int $offset = 0, ?string $entityType = null, ?int $entityId = null): array
{
    $where = $entityType ? 'WHERE entity_type = ? AND entity_id = ?' : '';
    $st = db()->prepare("SELECT * FROM audit_log $where ORDER BY id DESC LIMIT " . (int)$limit . ' OFFSET ' . (int)$offset);
    $st->execute($entityType ? [$entityType, $entityId] : []);
    return $st->fetchAll();
}

function audit_action_label(string $action): string
{
    return t(AUDIT_ACTIONS[$action] ?? $action);
}

/** Human-readable details of an entry, e.g. ["E-mail: old@x → new@x", "3 added"]. */
function audit_details(array $entry): array
{
    $details = $entry['details'] ? json_decode($entry['details'], true) : [];
    if (!is_array($details) || !$details) {
        return [];
    }
    $labels = array_map(fn($f) => $f['label'], member_fields()) + array_map(fn($f) => $f['label'], title_fields())
        + array_map(fn($s) => t($s[3]), LENDING_SETTINGS) + [
        'book' => t('Book'), 'copies' => t('Inventory no.'), 'due_at' => t('Due'), 'pickup_until' => t('Pick up by'),
        'account' => t('Account'),
        'club_name' => t('Library name'), 'language' => t('Language'), 'primary_color' => t('Accent colour'),
        'logo' => t('Logo'), 'retention_years' => t('Retention period'), 'role' => t('Role'),
        'imprint_url' => t('Imprint'), 'privacy_url' => t('Privacy policy'),
        'name' => t('Name'), 'books' => t('Books'),
        'source_dnb' => t('German National Library'), 'source_openlibrary' => t('Open Library'),
        'created' => t('Added'), 'updated' => t('Updated'), 'skipped' => t('Skipped'), 'count' => t('Members'),
    ];
    $short = fn(string $v) => $v === '' ? '–' : (mb_strlen($v) > 60 ? mb_substr($v, 0, 60) . '…' : $v);

    $lines = [];
    foreach ($details as $key => $value) {
        $label = $labels[$key] ?? (string)$key;
        if (is_array($value) && count($value) === 2 && array_is_list($value)) {
            [$old, $new] = array_map(fn($v) => audit_value((string)$key, (string)$v), $value);
            $lines[] = $label . ': ' . $short($old) . ' → ' . $short($new);
        } else {
            $lines[] = $label . ': ' . $short(audit_value((string)$key, (string)$value));
        }
    }
    return $lines;
}

/** Display a stored value (translate status/role keys). */
function audit_value(string $key, string $value): string
{
    return match ($key) {
        'status' => $value === '' ? '' : status_label($value),
        'due_at', 'pickup_until' => format_date($value),
        'role'   => $value === '' ? '' : role_label($value),
        'source_dnb', 'source_openlibrary' => $value === '1' ? t('on') : t('off'),
        'iban'   => match ($value) { 'added' => t('added'), 'changed' => t('changed'), 'removed' => t('removed'), default => '•••' },
        default  => $value,
    };
}
