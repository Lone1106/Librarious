<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

if (is_post()) {
    $staff = is_staff();
    logout();
    flash('success', t('You have been signed out.'));
    redirect('login', $staff ? ['mode' => 'password'] : []);
}
redirect('dashboard');
