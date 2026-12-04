<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/**
 * Copies: the physical items of a title, each with its own inventory number. The state of a copy is derived from its
 * open loan (see LoanModel).
 */
class CopyModel extends Model
{
    protected $table         = 'copies';
    protected $returnType    = 'array';
    protected $allowedFields = ['title_id', 'inventory_no', 'note'];
    protected $useTimestamps = true;
    protected $updatedField  = '';

    public function findCopy(int $id): ?array
    {
        return $this->find($id);
    }

    public function nextInventoryNo(): string
    {
        $row = $this->builder()->select('MAX(CAST(inventory_no AS INTEGER)) AS max_no', false)
            ->where("inventory_no GLOB '[0-9]*'", null, false)->get()->getRowArray();

        return (string) ((int) ($row['max_no'] ?? 0) + 1);
    }

    /** Add $count copies of a title. Returns the new inventory numbers. */
    public function addCopies(int $titleId, int $count, string $note = ''): array
    {
        // In one write transaction, so two admins can't get the same inventory numbers
        return transaction(function () use ($titleId, $count, $note): array {
            $numbers = [];
            for ($i = 0; $i < $count; $i++) {
                $numbers[] = $no = $this->nextInventoryNo();
                $this->insert(['title_id' => $titleId, 'inventory_no' => $no, 'note' => $note !== '' ? $note : null]);
            }

            return $numbers;
        });
    }

    /** Remove a copy with its lending history – not while it is reserved or lent (returns false then). */
    public function deleteCopy(array $copy): bool
    {
        // Check and delete together, so no reservation can slip in between
        return transaction(function () use ($copy): bool {
            if ($this->db->table('loans')->where('copy_id', $copy['id'])->whereIn('status', LoanModel::OPEN_STATUSES)->countAllResults() > 0) {
                return false;
            }
            $this->delete($copy['id']);

            return true;
        });
    }

    /** Copies of a title with their open loan (if any) and the borrower. */
    public function ofTitle(int $titleId): array
    {
        return $this->db->table('copies c')
            ->select('c.*, l.id AS loan_id, l.status AS loan_status, l.member_id, l.reserved_at, l.pickup_until,
                l.lent_at, l.due_at, m.first_name, m.last_name, m.anonymised_at')
            ->join('loans l', 'l.copy_id = c.id AND l.' . LoanModel::OPEN_SQL, 'left', false)
            ->join('members m', 'm.id = l.member_id', 'left')
            ->where('c.title_id', $titleId)
            ->orderBy('CAST(c.inventory_no AS INTEGER), c.inventory_no', '', false)
            ->get()->getResultArray();
    }
}
