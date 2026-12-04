<?php
/**
 * @var string $active
 * @var array  $user
 * @var int    $open     open loans and reservations
 * @var bool   $preview  staff in the member view
 * @var bool   $linked   the account is linked to a member (may borrow)
 */
?>
<details class="user-menu" data-user-menu>
    <summary class="user-menu-toggle" aria-label="<?= esc(t('Account menu')) ?>">
        <span class="avatar" aria-hidden="true"><?= esc(mb_strtoupper(mb_substr($user['name'] ?? '?', 0, 1))) ?></span>
        <?php if ($open): ?><span class="user-menu-dot" aria-hidden="true"><?= $open ?></span><?php endif; ?>
    </summary>
    <div class="user-menu-panel">
        <div class="user-menu-who">
            <strong><?= esc($user['name'] ?? '') ?></strong>
            <span><?= esc($user['email'] ?? '') ?></span>
        </div>
        <?php if (! $preview || $linked): ?>
            <a href="<?= esc(url('my_loans')) ?>"<?= $active === 'my_loans' ? ' aria-current="page"' : '' ?>>
                <?= icon('my_loans') ?><span><?= esc(t('My loans')) ?></span>
                <?php if ($open): ?><span class="badge"><?= $open ?></span><?php endif; ?>
            </a>
        <?php endif; ?>
        <?php if ($preview): ?>
            <form method="post" data-test-allowed action="<?= esc(url('member_preview')) ?>" class="user-menu-back">
                <?= csrf_field() ?>
                <input type="hidden" name="off" value="1">
                <button type="submit" class="user-menu-signout"><?= icon('dashboard') ?><span><?= esc(t('Back to administration')) ?></span></button>
            </form>
        <?php else: ?>
            <a href="<?= esc(url('account')) ?>"<?= $active === 'account' ? ' aria-current="page"' : '' ?>><?= icon('account') ?><span><?= esc(t('My account')) ?></span></a>
        <?php endif; ?>
        <form method="post" data-test-allowed action="<?= esc(url('logout')) ?>">
            <?= csrf_field() ?>
            <button type="submit" class="user-menu-signout"><?= icon('logout') ?><span><?= esc(t('Sign out')) ?></span></button>
        </form>
    </div>
</details>
