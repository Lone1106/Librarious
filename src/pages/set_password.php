<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

// Target of password links from older invitations. Members no longer have a password – they sign in with an e-mail code.

auth_header(t('No password needed'));
?>
<p><?= e(t('You no longer need a password for the library. Sign in with your e-mail address – we send you a code each time.')) ?></p>
<a class="btn btn-primary btn-block" href="<?= e(url('login')) ?>"><?= e(t('Sign in')) ?></a>
<?php auth_footer();
