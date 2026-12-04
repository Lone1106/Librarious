<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/**
 * Sign-in accounts: staff ('admin', 'viewer') with password + e-mail code, and member accounts ('member', linked to a
 * member via member_id) with an e-mail code only. Staff accounts can be linked to a member too.
 * E-mail addresses are compared without case (the column is COLLATE NOCASE).
 */
class UserModel extends Model
{
    protected $table          = 'users';
    protected $returnType     = 'array';
    protected $allowedFields  = ['name', 'email', 'password_hash', 'role', 'member_id', 'last_login_at', 'failed_logins', 'locked_until'];
    protected $useTimestamps  = true;
    protected $updatedField   = '';

    public function total(): int
    {
        return $this->countAllResults();
    }

    public function findUser(int $id): ?array
    {
        return $this->find($id);
    }

    public function findByEmail(string $email): ?array
    {
        return $this->where('email', $email)->first();
    }

    /** The member account with this address – staff accounts never sign in with a code only. */
    public function findMemberAccountByEmail(string $email): ?array
    {
        return $this->where('email', $email)->where('role', 'member')->where('member_id IS NOT NULL')->first();
    }

    /** Is the address used by another account than $exceptId? */
    public function emailTaken(string $email, int $exceptId = 0): bool
    {
        return $this->where('email', $email)->where('id !=', $exceptId)->countAllResults() > 0;
    }

    /** The account linked to a member, or null. */
    public function accountOf(int $memberId): ?array
    {
        return $this->where('member_id', $memberId)->first();
    }

    /** Staff accounts, alphabetically. */
    public function staff(): array
    {
        return $this->select('id, name, email, role, last_login_at')->where('role !=', 'member')
            ->orderBy('name COLLATE ALPHA', '', false)->findAll();
    }

    public function createUser(string $name, string $email, string $passwordHash, string $role, ?int $memberId = null): int
    {
        return (int) $this->insert(['name' => $name, 'email' => $email, 'password_hash' => $passwordHash, 'role' => $role, 'member_id' => $memberId]);
    }

    public function setFields(int $id, array $fields): void
    {
        $this->update($id, $fields);
    }

    public function remove(int $id): void
    {
        $this->delete($id);
    }
}
