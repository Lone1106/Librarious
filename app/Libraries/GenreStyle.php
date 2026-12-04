<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Icon and colour of a genre (Settings → Genres) – shown on the genre tiles of the members' start page.
 *
 * Colours: any colour can be chosen (colour picker). Like the accent colour, the tiles don't use it as it is but its hue
 * at a fixed lightness (tint(), via App\Libraries\Theme) – so a pale yellow stays readable on the light background and
 * the tiles mix it with the background and text colours (public/assets/css/reader.css), readable in the light and the
 * dark theme. Icons are Lucide icons (ISC license), drawn by icon('genre-<key>') in ui_helper.
 */
final class GenreStyle
{
    /** Colours handed out to new genres in turn – a suggestion, the picker takes any colour. */
    private const PALETTE = ['#be123c', '#1d4ed8', '#b45309', '#047857', '#6d28d9', '#0e7490', '#a21caf', '#44403c',
        '#c2410c', '#0f766e', '#4338ca', '#be185d', '#4d7c0f', '#92400e'];

    /** Fallback for a missing or invalid colour. */
    public const DEFAULT_COLOR = '#44403c';

    /** Icon key => English name (translation key), in the order of the picker. */
    public const ICONS = [
        'novel' => 'Novel', 'short-stories' => 'Short stories', 'classic' => 'Classic', 'poetry' => 'Poetry',
        'drama' => 'Drama', 'crime' => 'Crime', 'horror' => 'Horror', 'fantasy' => 'Fantasy', 'mythology' => 'Myths & legends',
        'scifi' => 'Science fiction', 'adventure' => 'Adventure', 'romance' => 'Romance', 'humour' => 'Humour',
        'comics' => 'Comics', 'kids' => "Children's book", 'picture-book' => 'Picture book', 'youth' => 'Young adult',
        'family' => 'Family', 'biography' => 'Biography', 'history' => 'Historical', 'war' => 'War', 'politics' => 'Politics & law',
        'journalism' => 'Journalism', 'nonfiction' => 'Non-fiction', 'self-help' => 'Self-help', 'psychology' => 'Psychology',
        'religion' => 'Religion', 'education' => 'Education', 'languages' => 'Languages', 'dictionary' => 'Dictionary',
        'science' => 'Science', 'maths' => 'Maths', 'astronomy' => 'Astronomy', 'technology' => 'Technology',
        'business' => 'Business', 'money' => 'Money', 'health' => 'Health', 'sports' => 'Sports', 'nature' => 'Nature',
        'animals' => 'Animals', 'garden' => 'Garden', 'outdoors' => 'Outdoors', 'sea' => 'Sea', 'travel' => 'Travel',
        'world' => 'World', 'regional' => 'Regional', 'cooking' => 'Cooking', 'food' => 'Food & drink', 'art' => 'Art',
        'architecture' => 'Architecture', 'photography' => 'Photography', 'film' => 'Film', 'music' => 'Music',
        'audiobooks' => 'Audiobooks', 'fashion' => 'Fashion', 'crafts' => 'Crafts', 'vehicles' => 'Vehicles',
        'games' => 'Games & puzzles', 'seasons' => 'Seasons & holidays', 'other' => 'Other',
    ];

    /**
     * Words in genre names (German and English) → icon – gave the existing genres an icon when icons came in (migration
     * 14). The first match wins, so specific words come before general ones ("science fiction" before "science"); no
     * short words that hide inside others ("war" in "Software").
     */
    private const KEYWORDS = [
        'scifi'         => ['science fiction', 'science-fiction', 'sci-fi', 'scifi', 'zukunft', 'weltraum'],
        'crime'         => ['krimi', 'thriller', 'crime', 'detektiv', 'mystery', 'spannung'],
        'mythology'     => ['mytho', 'sagen', 'legende', 'legend', 'märchen', 'fairy'],
        'fantasy'       => ['fantasy', 'magie', 'magic'],
        'horror'        => ['horror', 'grusel', 'gothic'],
        'romance'       => ['liebe', 'romance', 'romantik', 'romantasy'],
        'picture-book'  => ['bilderb', 'picture'],
        'comics'        => ['comic', 'manga', 'graphic novel'],
        'kids'          => ['kinder', 'children'],
        'youth'         => ['jugend', 'young', 'teen'],
        'short-stories' => ['kurzgeschicht', 'short stor', 'anthologie'],
        'classic'       => ['klassik', 'classic'],
        'war'           => ['krieg', 'militär', 'military'],
        'history'       => ['histor', 'geschicht', 'history'],
        'biography'     => ['biogra', 'memoir', 'autobiogra'],
        'politics'      => ['politik', 'politic', 'recht', 'law', 'gesellschaft', 'society'],
        'journalism'    => ['journalis', 'reportage', 'essay', 'zeitung', 'newspaper'],
        'self-help'     => ['ratgeber', 'lebenshilfe', 'self-help', 'selbsthilfe', 'achtsam'],
        'psychology'    => ['psycholog'],
        'religion'      => ['religion', 'glaube', 'bibel', 'kirche', 'theolog', 'spirituell', 'philosoph'],
        'education'     => ['bildung', 'pädagog', 'lernen', 'education', 'schulb'],
        'dictionary'    => ['wörterb', 'lexikon', 'nachschlag', 'dictionary', 'encyclop', 'enzyklop'],
        'languages'     => ['sprache', 'language', 'fremdsprach'],
        'maths'         => ['mathe', 'math'],
        'astronomy'     => ['astronom', 'sterne', 'planet', 'kosmos'],
        'technology'    => ['technik', 'technolog', 'computer', 'informatik', 'programmier'],
        'science'       => ['wissenschaft', 'science', 'physik', 'chemie', 'biologie'],
        'money'         => ['finanz', 'geld', 'money', 'finance'],
        'business'      => ['wirtschaft', 'business', 'management', 'beruf', 'karriere'],
        'health'        => ['gesundheit', 'health', 'medizin', 'medicine'],
        'sports'        => ['sport', 'fußball', 'football', 'fitness'],
        'animals'       => ['tier', 'animal', 'hund', 'katze', 'pferd'],
        'garden'        => ['garten', 'garden', 'pflanze'],
        'outdoors'      => ['wander', 'bergsteig', 'gebirge', 'alpin', 'outdoor', 'hiking', 'camping'],
        'sea'           => ['meer', 'maritim', 'segeln', 'seefahrt', 'ocean'],
        'nature'        => ['natur', 'nature', 'umwelt'],
        'world'         => ['welt', 'world', 'länder', 'geograph', 'atlas'],
        'travel'        => ['reise', 'travel'],
        'regional'      => ['region', 'heimat', 'lokal', 'local'],
        'cooking'       => ['koch', 'cook', 'back', 'rezept'],
        'food'          => ['essen', 'trinken', 'wein', 'getränk', 'food', 'drink', 'ernährung'],
        'architecture'  => ['architektur', 'architecture'],
        'photography'   => ['foto', 'photo'],
        'art'           => ['kunst', 'design', 'malen', 'painting', 'artist'],
        'film'          => ['film', 'kino', 'movie'],
        'audiobooks'    => ['hörb', 'audio'],
        'music'         => ['musik', 'music'],
        'drama'         => ['drama', 'theater', 'theatre', 'bühne'],
        'poetry'        => ['lyrik', 'gedicht', 'poe', 'poetry'],
        'humour'        => ['humor', 'humour', 'comedy', 'satire', 'witz'],
        'family'        => ['familie', 'family', 'eltern', 'parent'],
        'fashion'       => ['fashion', 'kleidung', 'nähen'],
        'crafts'        => ['basteln', 'handarbeit', 'craft', 'diy', 'heimwerk'],
        'vehicles'      => ['auto', 'fahrzeug', 'eisenbahn', 'vehicle'],
        'games'         => ['spiel', 'rätsel', 'game', 'puzzle'],
        'seasons'       => ['weihnacht', 'ostern', 'christmas', 'jahreszeit', 'advent'],
        'adventure'     => ['abenteuer', 'adventure'],
        'nonfiction'    => ['sachb', 'non-fiction', 'nonfiction', 'wissen'],
        'novel'         => ['roman', 'novel', 'erzählung', 'fiction', 'belletristik', 'literatur', 'story'],
    ];

    /** An icon for a genre name, picked by the words in it; 'other' if none matches. */
    public static function guessIcon(string $name): string
    {
        $name = mb_strtolower($name);
        foreach (self::KEYWORDS as $icon => $words) {
            foreach ($words as $word) {
                if (str_contains($name, $word)) {
                    return $icon;
                }
            }
        }

        return 'other';
    }

    /** The colour for the $n-th genre (0-based) when colours are handed out in turn. */
    public static function colorInTurn(int $n): string
    {
        return self::PALETTE[$n % count(self::PALETTE)];
    }

    /** The colour a genre's tile is tinted with (CSS --tint): the chosen colour's hue at a readable lightness. */
    public static function tint(?string $color): string
    {
        $color = preg_match('/^#[0-9a-fA-F]{6}$/', (string) $color) ? strtolower((string) $color) : self::DEFAULT_COLOR;

        return Theme::accentColors($color)['primary'];
    }

    /** Valid keys, for the validation rules (in_list). */
    public static function iconKeys(): string
    {
        return implode(',', array_keys(self::ICONS));
    }
}
