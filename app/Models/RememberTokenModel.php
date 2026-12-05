<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/** "Stay signed in" tokens of member accounts (stored hashed, see App\Libraries\Auth). */
class RememberTokenModel extends Model
{
    protected $table         = 'remember_tokens';
    protected $returnType    = 'array';
    protected $allowedFields = ['user_id', 'token_hash', 'expires_at'];

    /** The member account of a valid token, with the token's id and expiry as remember_id / remember_expires. */
    public function findAccount(string $tokenHash): ?array
    {
        return $this->db->table('remember_tokens r')
            ->select('u.*, r.id AS remember_id, r.expires_at AS remember_expires')
            ->join('users u', 'u.id = r.user_id')
            ->where('r.token_hash', $tokenHash)->where('r.expires_at >', time())
            ->where('u.role', 'member')->where('u.member_id IS NOT NULL')
            ->get()->getRowArray();
    }

    public function expireAt(int $id, int $time): void
    {
        $this->update($id, ['expires_at' => $time]);
    }

    public function deleteByHash(string $tokenHash): void
    {
        $this->where('token_hash', $tokenHash)->delete();
    }

    /** End "stay signed in" for an account on every device (its sign-in address changed). */
    public function deleteForUser(int $userId): void
    {
        $this->where('user_id', $userId)->delete();
    }

    public function deleteExpired(): void
    {
        $this->where('expires_at <', time())->delete();
    }
}
