<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Libraries\BookData;
use App\Libraries\GenreStyle;
use App\Libraries\Iban;
use App\Libraries\Csv;
use App\Libraries\EncryptionKey;
use App\Libraries\PrivateLogHandler;
use App\Libraries\Text;
use App\Libraries\Theme;
use App\Models\TitleModel;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Services;

/**
 * Pure functions of Librarious (no database): ISBN, IBAN, addresses, sorting, accent colours, CSV, genre styles.
 *
 * @internal
 */
final class LibrariousTest extends CIUnitTestCase
{
    public function testIsbnIsNormalisedToIsbn13(): void
    {
        $this->assertSame('9783257229530', BookData::normalizeIsbn('978-3-257-22953-0'));
        $this->assertSame('9783257229530', BookData::normalizeIsbn('3 257 22953 X') ?? BookData::normalizeIsbn('3257229534'));
        $this->assertSame('9780306406157', BookData::normalizeIsbn('0-306-40615-2'));
        $this->assertNull(BookData::normalizeIsbn('978-3-257-22953-1')); // wrong check digit
        $this->assertNull(BookData::normalizeIsbn('hello'));
    }

    public function testIban(): void
    {
        $this->assertTrue(Iban::valid('DE89 3704 0044 0532 0130 00'));
        $this->assertFalse(Iban::valid('DE89 3704 0044 0532 0130 01'));
        $this->assertSame('DE89 3704 0044 0532 0130 00', Iban::format('de89370400440532013000'));
        $this->assertSame('DE89 •••• •••• •••• •••• 3000', Iban::mask('DE89370400440532013000'));
        $this->assertTrue(Iban::isEncrypted('ci4:abc'));
        $this->assertFalse(Iban::isEncrypted('DE89370400440532013000'));
    }

    public function testEncryptionRoundTrip(): void
    {
        config('Encryption')->key = random_bytes(32);
        Services::resetSingle('encrypter');

        $stored = Iban::encrypt('DE89370400440532013000');
        $this->assertTrue(Iban::isEncrypted($stored));
        $this->assertStringNotContainsString('DE89', $stored);
        $this->assertSame('DE89370400440532013000', Iban::decrypt($stored));
        $this->assertNull(Iban::decrypt('ci4:' . base64_encode('garbage')));

        // Another key can't decrypt it
        config('Encryption')->key = random_bytes(32);
        Services::resetSingle('encrypter');
        $this->assertNull(Iban::decrypt($stored));
    }

    public function testSlugs(): void
    {
        $this->assertSame('die-vermessung-der-welt', Text::slugify('Die Vermessung der Welt'));
        $this->assertSame('uebermorgen-strasse', Text::slugify('Übermorgen  Straße!'));
        // Only digits would be read as an id: /book/1984
        $this->assertSame('1984-george-orwell', TitleModel::slugFor(['title' => '1984', 'authors' => 'George Orwell'], static fn () => false));
        $taken = ['emil' => true, 'emil-2' => true];
        $this->assertSame('emil-3', TitleModel::slugFor(['title' => 'Emil'], static fn ($s) => isset($taken[$s])));
    }

    public function testAlphabeticalOrderPutsUmlautsWithTheirBaseLetter(): void
    {
        $names = ['Zander', 'Özdemir', 'Olsen', 'Ackermann'];
        usort($names, [Text::class, 'compareAlphabetically']);
        $this->assertSame(['Ackermann', 'Olsen', 'Özdemir', 'Zander'], $names);
        $this->assertSame('strasse', Text::alphaKey('Straße'));
    }

    public function testLikePatternEscapesWildcards(): void
    {
        $this->assertSame('%50\\%\\_off%', Text::likeContains('50%_OFF'));
    }

    public function testAccentColoursAreReadable(): void
    {
        foreach (['#ffff00', '#b5412e', '#000080', '#00ff00', '#ffffff'] as $chosen) {
            $colors = Theme::accentColors($chosen);
            // White text on buttons, accent text on the light and the dark background
            $this->assertGreaterThanOrEqual(4.5, Theme::contrastRatio($colors['primary'], '#ffffff'), $chosen);
            $this->assertGreaterThanOrEqual(4.5, Theme::contrastRatio($colors['primary_dark'], '#1a1a1a'), $chosen);
        }
        $this->assertSame(Theme::DEFAULT_COLOR, Theme::normalize('red'));
    }

    public function testTheErrorLogGetsNoAddressesOrSecrets(): void
    {
        // What CodeIgniter's mail library logs itself: the server's replies, quoting refused recipients (Postfix with <>,
        // Exchange without), then writing to the server failed while the base64-encoded SMTP password was being sent
        $transcript = "hello: 250-mail.example.org\nto: 550 5.1.1 <anna.mueller@example.org>: Recipient address rejected\n"
            . "to: 550 5.1.10 RESOLVER.ADR.RecipientNotFound; Recipient bernd@example.org not found\n"
            . 'Unable to send data: ' . base64_encode('secret-password') . "\nmore: 250 OK";
        $logged = PrivateLogHandler::clean($transcript);

        $this->assertStringContainsString('550 5.1.1 <an••••••••••@example.org>', $logged);
        $this->assertStringContainsString('Recipient be•••@example.org not found', $logged); // the domain helps to find the cause
        $this->assertStringNotContainsString(base64_encode('secret-password'), $logged);
        $this->assertStringEndsWith('Unable to send data: […]', $logged);

        // A message the library couldn't hand over – with its login code – is left out just the same
        $logged = PrivateLogHandler::clean("data: 354 go ahead\nUnable to send data: Subject: Your login code\n\n    123456\n");
        $this->assertStringNotContainsString('123456', $logged);
        $this->assertSame('Without any of it, nothing changes.', PrivateLogHandler::clean('Without any of it, nothing changes.'));
    }

    public function testCsvFormulaProtection(): void
    {
        $this->assertSame("'=SUM(A1)", Csv::protect('=SUM(A1)'));
        $this->assertSame('=SUM(A1)', Csv::unprotect("'=SUM(A1)"));
        $this->assertSame('Anna', Csv::protect('Anna'));
        $this->assertSame('mitgliedsnr', Csv::norm('Mitglieds-Nr.'));
        $this->assertSame("\xEF\xBB\xBFa;b\n'-1;x\n", Csv::build(['a', 'b'], [['-1', 'x']]));
    }

    public function testEveryGenreIconExistsAndColoursStayReadable(): void
    {
        helper('ui');
        $empty = icon('no-such-icon');
        foreach (array_keys(GenreStyle::ICONS) as $key) {
            $this->assertNotSame($empty, icon('genre-' . $key), "icon genre-{$key} is missing in ui_helper");
        }
        // Any colour is usable: the tint keeps the hue but stays readable – white on it and on the light background
        foreach (['#ffff00', '#ffffff', '#000000', '#be123c', 'invalid'] as $color) {
            $tint = GenreStyle::tint($color);
            $this->assertMatchesRegularExpression('/^#[0-9a-f]{6}$/', $tint, $color);
            $this->assertGreaterThanOrEqual(4.5, Theme::contrastRatio($tint, '#fdfcf9'), "tint of {$color}");
        }
    }

    public function testGenreIconIsGuessedFromTheName(): void
    {
        $this->assertSame('scifi', GenreStyle::guessIcon('Science-Fiction'));
        $this->assertSame('science', GenreStyle::guessIcon('Naturwissenschaften'));
        $this->assertSame('crime', GenreStyle::guessIcon('Thriller'));
        $this->assertSame('picture-book', GenreStyle::guessIcon('Bilderbücher'));
        $this->assertSame('war', GenreStyle::guessIcon('Zweiter Weltkrieg'));
        $this->assertSame('technology', GenreStyle::guessIcon('Software & Computer'));
        $this->assertSame('other', GenreStyle::guessIcon('Verschiedenes'));
        $this->assertSame('#be123c', GenreStyle::colorInTurn(0));
        $this->assertSame('#be123c', GenreStyle::colorInTurn(14));
    }

    public function testEncryptionKeyIsWrittenIntoEnvOnlyWhereEmpty(): void
    {
        $key = EncryptionKey::generate();
        $this->assertMatchesRegularExpression('/^hex2bin:[0-9a-f]{64}$/', $key);

        $env = "# Key – create it\nencryption.key =\napp.baseURL = 'x'\n";
        $this->assertSame("# Key – create it\nencryption.key = {$key}\napp.baseURL = 'x'\n", EncryptionKey::insertInto($env, $key));
        $this->assertSame("encryption.key = {$key}\n", EncryptionKey::insertInto("encryption.key = ''\n", $key));
        // No active line (only a comment) – appended
        $this->assertSame("# encryption.key = old\na = 1\nencryption.key = {$key}\n", EncryptionKey::insertInto("# encryption.key = old\na = 1", $key));
        // An existing key is never replaced
        $this->assertNull(EncryptionKey::insertInto("encryption.key = hex2bin:abcd\n", $key));
    }
}
