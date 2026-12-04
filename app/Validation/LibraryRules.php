<?php

declare(strict_types=1);

namespace App\Validation;

use App\Libraries\BookData;
use App\Libraries\Iban;
use App\Models\GenreModel;
use App\Models\TitleModel;

/**
 * Validation rules of Librarious, registered in Config\Validation. Use them like CodeIgniter's own rules:
 * 'iban' => 'permit_empty|valid_iban', 'isbn' => 'permit_empty|valid_isbn|isbn_unique[{id}]'.
 */
class LibraryRules
{
    /** A list (e.g. checked checkboxes) with at most $params entries. */
    public function max_count(mixed $value, string $params): bool
    {
        return ! is_array($value) || count($value) <= (int) $params;
    }

    /** A colour as #rrggbb. */
    public function hex_color(?string $str): bool
    {
        return $str !== null && preg_match('/^#[0-9a-fA-F]{6}$/', $str) === 1;
    }

    /** A valid IBAN (format and check digits, spaces allowed). */
    public function valid_iban(?string $str): bool
    {
        return $str !== null && Iban::valid($str);
    }

    /** A valid ISBN-10 or ISBN-13, with or without hyphens. */
    public function valid_isbn(?string $str): bool
    {
        return $str !== null && BookData::normalizeIsbn($str) !== null;
    }

    /** No other book (than the one with id $params) has this ISBN. The error names the other book. */
    public function isbn_unique(?string $str, string $params, array $data, ?string &$error = null): bool
    {
        $isbn  = BookData::normalizeIsbn((string) $str);
        $other = $isbn !== null ? model(TitleModel::class)->findByIsbn($isbn) : null;
        if ($other && (int) $other['id'] !== (int) $params) {
            $error = t('A book with this ISBN already exists: "{title}".', ['title' => TitleModel::label($other)]);

            return false;
        }

        return true;
    }

    /** One of the genres set up under Settings → Genres. */
    public function genre_exists(?string $str): bool
    {
        return in_array($str, model(GenreModel::class)->names(), true);
    }

    /** No other genre (than the one with id $params) has this name – case doesn't count. */
    public function genre_unique(?string $str, string $params): bool
    {
        return ! model(GenreModel::class)->nameTaken((string) $str, (int) $params);
    }
}
