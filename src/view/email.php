<?php
defined('APP_ROOT') || exit; // only via index.php – never called directly
/**
 * HTML e-mail template (table layout + inline styles for maximum mail client compatibility).
 * Available variables: $title, $greeting, $lines, $code, $after, $note, $club, $color, $lang
 */
$p = 'margin:0 0 16px;font-size:15px;line-height:1.6;color:#1b211e;';
?><!DOCTYPE html>
<html lang="<?= e($lang) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title><?= e($title ?: $club) ?></title>
</head>
<body style="margin:0;padding:0;background:#f3f0e8;font-family:'Instrument Sans',-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f0e8;">
    <tr>
        <td align="center" style="padding:32px 16px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;">
                <!-- Header -->
                <tr>
                    <td align="center" style="padding:0 0 20px;">
                        <div style="font-size:18px;font-weight:700;color:#1b211e;"><?= e($club) ?></div>
                    </td>
                </tr>
                <!-- Card -->
                <tr>
                    <td style="background:#fdfcf9;border-radius:12px;border-top:4px solid <?= e($color) ?>;padding:32px;box-shadow:0 1px 3px rgba(16,24,40,.08);">
                        <?php if ($title): ?>
                            <h1 style="margin:0 0 20px;font-size:20px;line-height:1.3;color:#1b211e;"><?= e($title) ?></h1>
                        <?php endif; ?>
                        <p style="<?= $p ?>"><?= e($greeting) ?></p>
                        <?php foreach ($lines as $line): ?>
                            <p style="<?= $p ?>"><?= nl2br(e($line)) ?></p>
                        <?php endforeach; ?>

                        <?php if ($code !== null): ?>
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:8px 0 24px;">
                                <tr>
                                    <td align="center" style="background:#f3f0e8;border-radius:10px;padding:20px;">
                                        <span style="font-family:'SFMono-Regular',Consolas,'Courier New',monospace;font-size:34px;font-weight:700;letter-spacing:10px;color:<?= e($color) ?>;"><?= e($code) ?></span>
                                    </td>
                                </tr>
                            </table>
                        <?php endif; ?>

                        <?php if ($button): ?>
                            <table role="presentation" cellpadding="0" cellspacing="0" style="margin:8px 0 24px;">
                                <tr>
                                    <td style="background:<?= e($color) ?>;border-radius:8px;">
                                        <a href="<?= e($button[1]) ?>" style="display:inline-block;padding:12px 22px;font-size:15px;font-weight:600;color:#ffffff;text-decoration:none;"><?= e($button[0]) ?></a>
                                    </td>
                                </tr>
                            </table>
                            <p style="margin:0 0 16px;font-size:13px;line-height:1.5;color:#6b736e;word-break:break-all;"><?= e($button[1]) ?></p>
                        <?php endif; ?>

                        <?php foreach ($after as $line): ?>
                            <p style="<?= $p ?>"><?= nl2br(e($line)) ?></p>
                        <?php endforeach; ?>

                        <?php if ($note !== ''): ?>
                            <p style="margin:24px 0 0;padding-top:16px;border-top:1px solid #e2ddd2;font-size:13px;line-height:1.5;color:#6b736e;"><?= nl2br(e($note)) ?></p>
                        <?php endif; ?>
                    </td>
                </tr>
                <!-- Footer -->
                <tr>
                    <td align="center" style="padding:20px 0 0;font-size:12px;line-height:1.5;color:#8f9691;">
                        <?= e(t('This e-mail was sent automatically by {club}. Please do not reply.', ['club' => $club])) ?>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
