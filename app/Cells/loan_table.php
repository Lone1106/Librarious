<?php
/**
 * @var list<array> $loans
 * @var string      $dateKey
 * @var string      $empty
 */
?>
<?php if (! $loans): ?>
    <p class="muted"><?= esc($empty) ?></p>
<?php else: ?>
    <table class="table">
        <?php foreach ($loans as $loan): ?>
            <tr>
                <td><a href="<?= esc(title_url((int) $loan['title_id'])) ?>"><?= esc($loan['title']) ?></a> <span class="muted small"><?= esc(t('no. {no}', ['no' => $loan['inventory_no']])) ?></span></td>
                <td><?php if ($loan['member_id']): ?><a href="<?= esc(member_url((int) $loan['member_id'])) ?>"><?= esc($loan['anonymised_at'] ? t('Anonymised member') : $loan['last_name'] . ', ' . $loan['first_name']) ?></a><?php endif; ?></td>
                <td class="muted small right"><?= esc(format_date($loan[$dateKey])) ?></td>
            </tr>
        <?php endforeach; ?>
    </table>
<?php endif; ?>
