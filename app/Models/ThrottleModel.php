<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/**
 * Sign-in throttling: failures (or sent codes) per key – an IP address ("ip:…"), an account ("fail:12", "pw:12"),
 * code e-mails ("send:…", "sendday:12") or all member codes together ("send:all"). An address without an account counts
 * under a key of its own instead of an account's ID ("send:a…", "fail:a…"). Also the sign-ins ended by signing out
 * ("logout:…", see block()). See App\Libraries\Auth.
 */
class ThrottleModel extends Model
{
    protected $table            = 'login_throttle';
    protected $primaryKey       = 'key';
    protected $useAutoIncrement = false;
    protected $returnType       = 'array';
    protected $allowedFields    = ['key', 'fails', 'window_start', 'locked_until'];

    public function locked(string $key): bool
    {
        return (int) ($this->select('locked_until')->where('key', $key)->first()['locked_until'] ?? 0) > time();
    }

    /**
     * Count a failure (or a sent code) for $key; it is blocked for $window seconds when $max of them happen within
     * $window. Returns true if this hit blocked it.
     */
    public function hit(string $key, int $max, int $window): bool
    {
        $now = time();
        $this->builder()->ignore()->insert(['key' => $key, 'fails' => 0, 'window_start' => $now]);
        $this->builder()->where('key', $key)->where('window_start <', $now - $window)->update(['fails' => 0, 'window_start' => $now]);
        $this->builder()->where('key', $key)->set('fails', 'fails + 1', false)->update();
        $this->builder()->where('key', $key)->where('fails >=', $max)
            ->update(['fails' => 0, 'window_start' => $now, 'locked_until' => $now + $window]);

        return $this->db->affectedRows() > 0;
    }

    /** Block $key for $seconds right away – e.g. a sign-in that was ended by signing out (Auth::logout()). */
    public function block(string $key, int $seconds): void
    {
        $now = time();
        $this->builder()->replace(['key' => $key, 'fails' => 0, 'window_start' => $now, 'locked_until' => $now + $seconds]);
    }

    public function clear(string $key): void
    {
        $this->builder()->where('key', $key)->delete();
    }

    /** Remove entries whose block and window are over (maintenance). Rows of the daily limits must survive their whole window. */
    public function cleanup(int $longestWindow): void
    {
        $this->builder()->where('COALESCE(locked_until, 0) <', time())->where('window_start <', time() - $longestWindow)->delete();
    }
}
