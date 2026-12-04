<?php

declare(strict_types=1);

namespace App\Libraries;

use Collator;

/**
 * Text helpers without dependencies: alphabetical order, search patterns, readable addresses.
 */
final class Text
{
    /** Letters with accents and the like, spelled for addresses (everything else that isn't a–z or 0–9 becomes "-"). */
    private const SLUG_LETTERS = [
        'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'æ' => 'ae', 'œ' => 'oe', 'ø' => 'o', 'å' => 'a',
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ā' => 'a', 'ą' => 'a', 'ç' => 'c', 'ć' => 'c', 'č' => 'c',
        'ď' => 'd', 'đ' => 'd', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ē' => 'e', 'ę' => 'e', 'ě' => 'e',
        'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ī' => 'i', 'ı' => 'i', 'ł' => 'l', 'ñ' => 'n', 'ń' => 'n', 'ň' => 'n',
        'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ō' => 'o', 'ő' => 'o', 'ř' => 'r', 'ś' => 's', 'š' => 's', 'ş' => 's',
        'ť' => 't', 'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ū' => 'u', 'ů' => 'u', 'ű' => 'u', 'ý' => 'y', 'ÿ' => 'y',
        'ź' => 'z', 'ż' => 'z', 'ž' => 'z',
    ];

    private static Collator|false|null $collator = null;

    /** @var array<string, string>|null */
    private static ?array $alphaMap = null;

    /**
     * Compare two texts the way people sort names and titles: case-insensitive, letters with umlauts or accents next to
     * their base letter ("Özdemir" with O, not after Z; ß as ss). Registered as SQLite collation ALPHA (Config\Database):
     * ORDER BY last_name COLLATE ALPHA. Uses the intl extension (required by CodeIgniter), with alphaKey() as fallback.
     */
    public static function compareAlphabetically(string $a, string $b): int
    {
        self::$collator ??= class_exists(Collator::class) ? new Collator('root') : false;
        $result = self::$collator ? self::$collator->compare($a, $b) : false;

        return $result !== false ? $result : [self::alphaKey($a), $a] <=> [self::alphaKey($b), $b];
    }

    /** Sort key without intl: lower case, letters with diacritics replaced by their base letters. */
    public static function alphaKey(string $s): string
    {
        self::$alphaMap ??= array_combine(
            mb_str_split('àáâãäåāąăçćčďđèéêëēęěğìíîïīıłľĺñńňòóôõöøōőŕřśšşșťțùúûüūůűýÿźżž'),
            ['a', 'a', 'a', 'a', 'a', 'a', 'a', 'a', 'a', 'c', 'c', 'c', 'd', 'd', 'e', 'e', 'e', 'e', 'e', 'e', 'e', 'g',
                'i', 'i', 'i', 'i', 'i', 'i', 'l', 'l', 'l', 'n', 'n', 'n', 'o', 'o', 'o', 'o', 'o', 'o', 'o', 'o', 'r', 'r',
                's', 's', 's', 's', 't', 't', 'u', 'u', 'u', 'u', 'u', 'u', 'u', 'y', 'y', 'z', 'z', 'z'],
        ) + ['ß' => 'ss', 'æ' => 'ae', 'œ' => 'oe', 'þ' => 'th'];

        return strtr(mb_strtolower($s), self::$alphaMap);
    }

    /**
     * LIKE pattern for a case-insensitive "contains" search: use it as `fold(column) LIKE :q: ESCAPE '\'` (fold() is
     * registered in Config\Database). % and _ typed by the user are matched literally.
     */
    public static function likeContains(string $search): string
    {
        return '%' . addcslashes(mb_strtolower($search), '%_\\') . '%';
    }

    /** "Die Vermessung der Welt" → "die-vermessung-der-welt" (a–z, 0–9 and "-", max. 80 characters). */
    public static function slugify(string $text): string
    {
        // A fixed table instead of iconv – its transliteration differs between servers (é → "e" or "'e")
        $text = strtr(mb_strtolower($text), self::SLUG_LETTERS);
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', $text), '-');

        return trim(substr($slug, 0, 80), '-');
    }
}
