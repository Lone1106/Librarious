<?php
/**
 * @var string $action
 * @var int    $loanId
 * @var string $label
 * @var string $class
 * @var string $confirm
 * @var string $confirmButton
 */
?>
<form method="post"<?= $confirm !== '' ? ' data-confirm="' . esc($confirm) . '"' : '' ?><?= $confirmButton !== '' ? ' data-confirm-button="' . esc($confirmButton) . '"' : '' ?>>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="<?= esc($action) ?>">
    <input type="hidden" name="loan_id" value="<?= $loanId ?>">
    <button type="submit" class="btn btn-sm <?= esc($class) ?>"><?= esc($label) ?></button>
</form>
