<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Migration;

/**
 * Change log: the member behind a member account's own entries (sign-ins, reservations), so the member's name can be
 * removed from them when the member is anonymised or deleted – the account itself is gone by then.
 */
class AddAuditUserMember extends Migration
{
    public function up(): void
    {
        $this->transaction(<<<'SQL'
            ALTER TABLE audit_log ADD COLUMN user_member_id INTEGER;
            UPDATE audit_log SET user_member_id = (SELECT u.member_id FROM users u WHERE u.id = audit_log.user_id)
             WHERE user_id IN (SELECT id FROM users WHERE role = 'member' AND member_id IS NOT NULL);
            CREATE INDEX idx_audit_user_member ON audit_log (user_member_id) WHERE user_member_id IS NOT NULL;
            SQL);
    }

    public function down(): void
    {
        $this->transaction('DROP INDEX idx_audit_user_member; ALTER TABLE audit_log DROP COLUMN user_member_id;');
    }
}
