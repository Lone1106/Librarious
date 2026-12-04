<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\BookData;
use App\Libraries\Logo;
use App\Libraries\Theme;
use App\Models\AuditModel;
use App\Models\LoanModel;
use App\Models\MemberModel;
use App\Models\SettingModel;
use Config\Librarious;
use RuntimeException;
use Throwable;

/** Settings: library, lending, book data services, data protection, legal notices, logo; test e-mail and backup. */
class Settings extends BaseController
{
    public function index()
    {
        $errors = [];

        if ($this->isPost()) {
            $action = post('action');
            if ($action === 'general') {
                $errors = $this->saveGeneral();
                if (! $errors) {
                    flash('success', t('Settings saved.'));

                    return $this->redirectTo('settings');
                }
            }
            if ($action === 'backup') {
                if ($this->auth->verifyCurrentPassword(post_raw('backup_password'))) {
                    return $this->backup();
                }
                $errors['backup_password'] = t('Your current password is incorrect.');
            }
            if ($action === 'test_mail') {
                $this->testMail();

                return $this->redirectTo('settings');
            }
        }

        $mailer = service('mailer');
        $email  = config('Email');

        return view('pages/settings', [
            'title'     => t('Settings'),
            'active'    => 'settings',
            'errors'    => $errors,
            'values'    => $this->formValues(),
            'logo'      => logo_url(),
            'transport' => config(Librarious::class)->testMode ? t('Test version – e-mails are not sent') : ($mailer->transport() === 'smtp'
                ? 'SMTP · ' . ($email->SMTPHost ?: '–') . ':' . $email->SMTPPort . ' · ' . ($email->SMTPCrypto !== '' ? strtoupper($email->SMTPCrypto) : t('unencrypted'))
                : t('PHP mail() function')),
            'sender'    => $mailer->fromName() . ' <' . $mailer->fromAddress() . '>',
        ]);
    }

    /** Values shown in the form: as entered after a failed save, otherwise as stored. */
    private function formValues(): array
    {
        $stored = ['club_name' => setting('club_name'), 'language' => ui_lang(), 'primary_color' => setting('primary_color', Theme::DEFAULT_COLOR),
            'retention_years' => setting('retention_years', '2')];
        foreach (array_keys(LEGAL_LINKS) as $key) {
            $stored[$key] = setting($key);
        }
        foreach (array_keys(LoanModel::SETTINGS) as $key) {
            $stored[$key] = (string) LoanModel::setting($key);
        }
        foreach (array_keys(BookData::SOURCES) as $key) {
            $stored['source_' . $key] = BookData::sourceEnabled($key) ? '1' : '0';
        }
        if (! $this->isPost() || post('action') !== 'general') {
            return $stored;
        }
        foreach ($stored as $key => &$value) {
            $value = str_starts_with($key, 'source_') ? (post($key) === '1' ? '1' : '0') : ($this->request->getPost($key) !== null ? post($key) : $value);
        }

        return $stored;
    }

    /** Validate and store the general settings. Returns the errors (empty if saved). */
    private function saveGeneral(): array
    {
        $input = $this->request->getPost(['club_name', 'primary_color', 'language', 'retention_years', ...array_keys(LEGAL_LINKS), ...array_keys(LoanModel::SETTINGS)]);
        $input = array_map(static fn ($v) => trim((string) $v), $input);
        $rules = [
            'club_name'       => ['rules' => 'required|max_length[120]', 'errors' => array_fill_keys(['required', 'max_length'],
                t('Please enter a name for the library (max. 120 characters).'))],
            // Any colour works: Theme::accentColors() uses it at a fixed lightness, so text stays readable
            'primary_color'   => ['rules' => 'hex_color', 'errors' => ['hex_color' => t('Invalid colour.')]],
            'language'        => ['rules' => 'in_list[' . implode(',', array_keys(LANGUAGES)) . ']', 'errors' => ['in_list' => t('Invalid selection.')]],
            'retention_years' => ['rules' => 'in_list[' . implode(',', array_keys(MemberModel::RETENTION_OPTIONS)) . ']', 'errors' => ['in_list' => t('Invalid selection.')]],
        ];
        // Links to the library's imprint and privacy policy (shown in the members' footer and on the login page)
        foreach (array_keys(LEGAL_LINKS) as $key) {
            $rules[$key] = ['rules' => 'permit_empty|max_length[500]|valid_url_strict', 'errors' => array_fill_keys(['max_length', 'valid_url_strict'],
                t('Please enter a complete web address starting with https://'))];
        }
        foreach (LoanModel::SETTINGS as $key => [$default, $min, $max]) {
            $rules[$key] = ['rules' => "required|is_natural|greater_than_equal_to[{$min}]|less_than_equal_to[{$max}]", 'errors' => array_fill_keys(
                ['required', 'is_natural', 'greater_than_equal_to', 'less_than_equal_to'], t('Please enter a number between {min} and {max}.', ['min' => $min, 'max' => $max]))];
        }
        $logoFile = $this->request->getFile('logo');
        $errors   = $this->validationErrors($input, $rules);
        if ($logoRules = Logo::rules($logoFile)) {
            $errors += $this->uploadErrors($logoRules);
        }
        if ($errors) {
            return $errors;
        }
        $newLogo = $logoRules ? Logo::store($logoFile) : null;
        if ($logoRules && $newLogo === null) {
            return ['logo' => t('Could not store the uploaded file. Is the uploads/ folder writable?')];
        }
        [$name, $color, $language, $retention] = [$input['club_name'], $input['primary_color'], $input['language'], $input['retention_years']];
        $legal   = array_intersect_key($input, LEGAL_LINKS);
        $lending = array_intersect_key($input, LoanModel::SETTINGS);

        $sources = [];
        foreach (array_keys(BookData::SOURCES) as $key) {
            $sources['source_' . $key] = post('source_' . $key) === '1' ? '1' : '0';
        }
        $new = ['club_name' => $name, 'primary_color' => strtolower($color), 'language' => $language, 'retention_years' => $retention]
             + $legal + array_map(static fn ($v) => (string) (int) $v, $lending) + $sources;
        $old = array_map(static fn ($k) => match (true) {
            isset(LoanModel::SETTINGS[$k])  => (string) LoanModel::setting($k),
            str_starts_with($k, 'source_') => BookData::sourceEnabled(substr($k, 7)) ? '1' : '0',
            default                        => setting($k, $k === 'retention_years' ? '2' : ''),
        }, array_combine(array_keys($new), array_keys($new)));
        $oldLogo  = setting('logo');
        $settings = model(SettingModel::class);
        foreach ($new as $key => $value) {
            $settings->store($key, $value);
        }
        $diff = AuditModel::diff($old, $new, array_keys($new));
        if ($newLogo || (post('remove_logo') === '1' && $oldLogo !== '')) {
            Logo::replace($newLogo);
            $diff['logo'] = [$oldLogo !== '' ? t('previous logo') : '', $newLogo ? t('new logo') : ''];
        }
        if ($diff) {
            audit('settings.updated', null, null, null, $diff);
        }

        return [];
    }

    private function testMail(): void
    {
        $user = $this->auth->user();

        try {
            service('mailer')->send($user['email'], t('Test e-mail from {club}', ['club' => club_name()]), [
                'title'    => t('Test e-mail'),
                'greeting' => t('Hello {name},', ['name' => $user['name']]),
                'lines'    => [t('this is a test e-mail. If you can read it, the mail configuration works.')],
            ]);
            flash('success', t('Test e-mail sent to {email}.', ['email' => $user['email']]));
        } catch (Throwable $ex) {
            log_error('Test mail failed', $ex);
            // Only show technical details in development – they may contain server internals
            flash('error', t('Sending failed.') . (ENVIRONMENT === 'development' ? ' ' . $ex->getMessage() : ' ' . t('Details have been written to the error log.')));
        }
    }

    /**
     * Database backup: a consistent copy of the SQLite database, sent as a download. The copy is created with
     * VACUUM INTO (safe while the app is in use) and deleted right after sending – also when the download is aborted.
     */
    private function backup()
    {
        $dataDir = config(Librarious::class)->dataDir();
        $tmp     = $dataDir . '/backup-' . bin2hex(random_bytes(8)) . '.sqlite';
        // The copy contains all personal data: delete it in any case
        ignore_user_abort(true);
        register_shutdown_function(static function () use ($tmp): void {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        });

        try {
            db_connect()->query('VACUUM INTO ?', [$tmp]);
        } catch (Throwable $ex) {
            // Very old SQLite without VACUUM INTO → plain file copy
            if (! copy(config(Librarious::class)->databasePath(), $tmp)) {
                throw new RuntimeException('Backup failed: ' . $ex->getMessage());
            }
        }
        audit('backup.downloaded');

        return $this->response->download($tmp, null)
            ->setFileName(club_file_name() . '-backup-' . date('Y-m-d-His') . '.sqlite')
            ->setContentType('application/vnd.sqlite3');
    }
}
