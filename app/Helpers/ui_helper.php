<?php

declare(strict_types=1);

/*
 * View helpers for small pieces of HTML, like CodeIgniter's own html and form helpers: icons, assets, covers, badges,
 * links. They return HTML – print with <?= ?>. Larger components with their own template are View Cells (app/Cells),
 * used with view_cell(); form_field() and iban_field() are shortcuts for theirs.
 */

use App\Cells\FormFieldCell;
use App\Cells\IbanFieldCell;
use App\Libraries\BookData;
use App\Libraries\GenreStyle;
use App\Models\LoanModel;

/**
 * Inline SVG icons (Lucide, ISC license – https://lucide.dev). Inline so no extra requests are needed.
 */
function icon(string $name, string $class = ''): string
{
    static $paths = null;
    $paths ??= [
        'dashboard' => '<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>',
        'members'   => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'settings'  => '<line x1="21" x2="14" y1="4" y2="4"/><line x1="10" x2="3" y1="4" y2="4"/><line x1="21" x2="12" y1="12" y2="12"/><line x1="8" x2="3" y1="12" y2="12"/><line x1="21" x2="16" y1="20" y2="20"/><line x1="12" x2="3" y1="20" y2="20"/><line x1="14" x2="14" y1="2" y2="6"/><line x1="8" x2="8" y1="10" y2="14"/><line x1="16" x2="16" y1="18" y2="22"/>',
        'users'     => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>',
        'account'   => '<circle cx="12" cy="12" r="10"/><circle cx="12" cy="10" r="3"/><path d="M7 20.662V19a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v1.662"/>',
        'trash'     => '<path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><line x1="10" x2="10" y1="11" y2="17"/><line x1="14" x2="14" y1="11" y2="17"/>',
        'log'       => '<path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l4 2"/>',
        'books'     => '<path d="M12 7v14"/><path d="M3 18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1h-6a3 3 0 0 0-3 3 3 3 0 0 0-3-3z"/>',
        'loans'     => '<path d="M8 3 4 7l4 4"/><path d="M4 7h16"/><path d="m16 21 4-4-4-4"/><path d="M20 17H4"/>',
        'my_loans'  => '<path d="m19 21-7-4-7 4V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v16z"/>',
        'compass'   => '<circle cx="12" cy="12" r="10"/><path d="m16.24 7.76-1.804 5.411a2 2 0 0 1-1.265 1.265L7.76 16.24l1.804-5.411a2 2 0 0 1 1.265-1.265z"/>',
        'arrow-right'   => '<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>',
        'chevron-left'  => '<path d="m15 18-6-6 6-6"/>',
        'chevron-right' => '<path d="m9 18 6-6-6-6"/>',
        'chevron-up'    => '<path d="m18 15-6-6-6 6"/>',
        'chevron-down'  => '<path d="m6 9 6 6 6-6"/>',
        'genres'    => '<path d="M13.172 2a2 2 0 0 1 1.414.586l6.71 6.71a2.4 2.4 0 0 1 0 3.408l-4.592 4.592a2.4 2.4 0 0 1-3.408 0l-6.71-6.71A2 2 0 0 1 6 9.172V3a1 1 0 0 1 1-1z"/><path d="M2 7v6.172a2 2 0 0 0 .586 1.414l6.71 6.71a2.4 2.4 0 0 0 3.191.193"/><circle cx="10.5" cy="6.5" r=".5" fill="currentColor"/>',
        // Genre icons (Lucide, ISC) – chosen per genre under Settings → Genres, see App\Libraries\GenreStyle
        'genre-novel' => '<path d="M12 5v16"/><path d="M20.001 19A2 2 0 0 0 22 17V5a2 2 0 0 0-1.999-2L16 3.002A5 5 0 0 0 12 5a5 5 0 0 0-4-2H4a2 2 0 0 0-2 2v12a2 2 0 0 0 1.999 2H8a5 5 0 0 1 4 2 5 5 0 0 1 4-2z"/>',
        'genre-crime' => '<path d="m8 11 2 2 4-4"/><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
        'genre-kids' => '<path d="M10 16c.5.3 1.2.5 2 .5s1.5-.2 2-.5"/><path d="M15 12h.01"/><path d="M19.38 6.813A9 9 0 0 1 20.8 10.2a2 2 0 0 1 0 3.6 9 9 0 0 1-17.6 0 2 2 0 0 1 0-3.6A9 9 0 0 1 12 3c2 0 3.5 1.1 3.5 2.5s-.9 2.5-2 2.5c-.8 0-1.5-.4-1.5-1"/><path d="M9 12h.01"/>',
        'genre-youth' => '<path d="M4 10a4 4 0 0 1 4-4h8a4 4 0 0 1 4 4v10a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2z"/><path d="M8 10h8"/><path d="M8 18h8"/><path d="M8 22v-6a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v6"/><path d="M9 6V4a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"/>',
        'genre-fantasy' => '<path d="m21.64 3.64-1.28-1.28a1.21 1.21 0 0 0-1.72 0L2.36 18.64a1.21 1.21 0 0 0 0 1.72l1.28 1.28a1.2 1.2 0 0 0 1.72 0L21.64 5.36a1.2 1.2 0 0 0 0-1.72"/><path d="m14 7 3 3"/><path d="M5 6v4"/><path d="M19 14v4"/><path d="M10 2v2"/><path d="M7 8H3"/><path d="M21 16h-4"/><path d="M11 3H9"/>',
        'genre-scifi' => '<path d="M12 15v5s3.03-.55 4-2c1.08-1.62 0-5 0-5"/><path d="M4.5 16.5c-1.5 1.26-2 5-2 5s3.74-.5 5-2c.71-.84.7-2.13-.09-2.91a2.18 2.18 0 0 0-2.91-.09"/><path d="M9 12a22 22 0 0 1 2-3.95A12.88 12.88 0 0 1 22 2c0 2.72-.78 7.5-6 11a22.4 22.4 0 0 1-4 2z"/><path d="M9 12H4s.55-3.03 2-4c1.62-1.08 5 .05 5 .05"/>',
        'genre-classic' => '<path d="M10 18v-7"/><path d="M11.119 2.205a2 2 0 0 1 1.762 0l7.84 3.846A.5.5 0 0 1 20.5 7h-17a.5.5 0 0 1-.22-.949z"/><path d="M14 18v-7"/><path d="M18 18v-7"/><path d="M3 22h18"/><path d="M6 18v-7"/>',
        'genre-nonfiction' => '<path d="M15 14c.2-1 .7-1.7 1.5-2.5 1-.9 1.5-2.2 1.5-3.5A6 6 0 0 0 6 8c0 1 .2 2.2 1.5 3.5.7.7 1.3 1.5 1.5 2.5"/><path d="M9 18h6"/><path d="M10 22h4"/>',
        'genre-history' => '<path d="M19 17V5a2 2 0 0 0-2-2H4"/><path d="M8 21h12a2 2 0 0 0 2-2v-1a1 1 0 0 0-1-1H11a1 1 0 0 0-1 1v1a2 2 0 1 1-4 0V5a2 2 0 1 0-4 0v2a1 1 0 0 0 1 1h3"/>',
        'genre-poetry' => '<path d="M14.086 18.412A2 2 0 0 1 12.67 19H5v-7.672a2 2 0 0 1 .586-1.414L11.75 3.75a6 6 0 1 1 8.49 8.49z"/><path d="M16 8 2 22"/><path d="M17.488 15H9"/>',
        'genre-cooking' => '<path d="M10 11v5"/><path d="M14 11v5"/><path d="M6 12.65c0-.457-.316-.844-.727-1.041A4 4 0 0 1 7.52 4.034a1.53 1.53 0 0 0 1.367-.547 4 4 0 0 1 6.225 0 1.53 1.53 0 0 0 1.367.547 4 4 0 0 1 2.248 7.575c-.411.197-.727.584-.727 1.04V19a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2z"/><path d="M6 16h12"/>',
        'genre-travel' => '<path d="M14.106 5.553a2 2 0 0 0 1.788 0l3.659-1.83A1 1 0 0 1 21 4.619v12.764a1 1 0 0 1-.553.894l-4.553 2.277a2 2 0 0 1-1.788 0l-4.212-2.106a2 2 0 0 0-1.788 0l-3.659 1.83A1 1 0 0 1 3 19.381V6.618a1 1 0 0 1 .553-.894l4.553-2.277a2 2 0 0 1 1.788 0z"/><path d="M15 5.764v15"/><path d="M9 3.236v15"/>',
        'genre-romance' => '<path d="M2 9.5a5.5 5.5 0 0 1 9.591-3.676.56.56 0 0 0 .818 0A5.49 5.49 0 0 1 22 9.5c0 2.29-1.5 4-3 5.5l-5.492 5.313a2 2 0 0 1-3 .019L5 15c-1.5-1.5-3-3.2-3-5.5"/>',
        'genre-horror' => '<path d="M15 10v1"/><path d="M7.528 20.472a1.6 1.6 0 0 1 2.277 0l1.057 1.056a1.6 1.6 0 0 0 2.276 0l1.057-1.056a1.6 1.6 0 0 1 2.277 0l1.114 1.114a1.4 1.4 0 0 0 2.414-1V10a8 8 0 0 0-16 0v10.586a1.4 1.4 0 0 0 2.414 1z"/><path d="M9 10v1"/>',
        'genre-humour' => '<path d="M15 10V9"/><path d="M16.472 15a6 6 0 0 1-8.943 0"/><path d="M9 10V9"/><circle cx="12" cy="12" r="10"/>',
        'genre-all' => '<rect width="8" height="18" x="3" y="3" rx="1"/><path d="M7 3v18"/><path d="M20.4 18.9c.2.5-.1 1.1-.6 1.3l-1.9.7c-.5.2-1.1-.1-1.3-.6L11.1 5.1c-.2-.5.1-1.1.6-1.3l1.9-.7c.5-.2 1.1.1 1.3.6Z"/>',
        'genre-other' => '<path d="M17 3a2 2 0 0 1 2 2v15a1 1 0 0 1-1.496.868l-4.512-2.578a2 2 0 0 0-1.984 0l-4.512 2.578A1 1 0 0 1 5 20V5a2 2 0 0 1 2-2z"/>',
        'genre-drama' => '<path d="M10 11h.01"/><path d="M14 6h.01"/><path d="M18 6h.01"/><path d="M6.5 13.1h.01"/><path d="M22 5c0 9-4 12-6 12s-6-3-6-12q0-3 6-3c6 0 6 1 6 3"/><path d="M17.4 9.9c-.8.8-2 .8-2.8 0"/><path d="M10.1 7.1C9 7.2 7.7 7.7 6 8.6c-3.5 2-4.7 3.9-3.7 5.6 4.5 7.8 9.5 8.4 11.2 7.4.9-.5 1.9-2.1 1.9-4.7"/><path d="M9.1 16.5c.3-1.1 1.4-1.7 2.4-1.4"/>',
        'genre-art' => '<path d="M12 22a1 1 0 0 1 0-20 10 9 0 0 1 10 9 5 5 0 0 1-5 5h-2.25a1.75 1.75 0 0 0-1.4 2.8l.3.4a1.75 1.75 0 0 1-1.4 2.8z"/><circle cx="13.5" cy="6.5" r=".5" fill="currentColor"/><circle cx="17.5" cy="10.5" r=".5" fill="currentColor"/><circle cx="6.5" cy="12.5" r=".5" fill="currentColor"/><circle cx="8.5" cy="7.5" r=".5" fill="currentColor"/>',
        'genre-music' => '<path d="M21 16V3a1 1 0 0 0-1.28-.96l-10 2.917a1 1 0 0 0-.72.96V19"/><circle cx="18" cy="16" r="3"/><circle cx="6" cy="19" r="3"/>',
        'genre-nature' => '<path d="M11 20a10 10 0 0 0 10-10 25.9 25.9 0 0 0-1.04-7.281 1 1 0 0 0-1.755-.325C15.833 5.5 13 5.5 9.8 6.1A7 7 0 0 0 11 20"/><path d="M2 21a5 5 0 0 1 2.911-4.544C7.613 15.212 8.351 15.24 11 13"/>',
        'genre-biography' => '<circle cx="12" cy="8" r="5"/><path d="M20 21a8 8 0 0 0-16 0"/>',
        'genre-science' => '<path d="M14 2v6a2 2 0 0 0 .245.96l5.51 10.08A2 2 0 0 1 18 22H6a2 2 0 0 1-1.755-2.96l5.51-10.08A2 2 0 0 0 10 8V2"/><path d="M6.453 15h11.094"/><path d="M8.5 2h7"/>',
        'genre-astronomy' => '<path d="m10.065 12.493-6.18 1.318a.934.934 0 0 1-1.108-.702l-.537-2.15a1.07 1.07 0 0 1 .691-1.265l13.504-4.44"/><path d="m13.56 11.747 4.332-.924"/><path d="m16 21-3.105-6.21"/><path d="M16.485 5.94a2 2 0 0 1 1.455-2.425l1.09-.272a1 1 0 0 1 1.212.727l1.515 6.06a1 1 0 0 1-.727 1.213l-1.09.272a2 2 0 0 1-2.425-1.455z"/><path d="m6.158 8.633 1.114 4.456"/><path d="m8 21 3.105-6.21"/><circle cx="12" cy="13" r="2"/>',
        'genre-technology' => '<path d="M20 16V7a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v9m16 0H4m16 0 1.28 2.55a1 1 0 0 1-.9 1.45H3.62a1 1 0 0 1-.9-1.45L4 16"/>',
        'genre-health' => '<path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/><path d="M3.22 12H9.5l.5-1 2 4.5 2-7 1.5 3.5h5.27"/>',
        'genre-sports' => '<path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6"/><path d="M18 9h1.5a2.5 2.5 0 0 0 0-5H18"/><path d="M4 22h16"/><path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20.24 7 22"/><path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20.24 17 22"/><path d="M18 2H6v7a6 6 0 0 0 12 0V2Z"/>',
        'genre-psychology' => '<path d="M12 5a3 3 0 1 0-5.997.125 4 4 0 0 0-2.526 5.77 4 4 0 0 0 .556 6.588A4 4 0 1 0 12 18Z"/><path d="M12 5a3 3 0 1 1 5.997.125 4 4 0 0 1 2.526 5.77 4 4 0 0 1-.556 6.588A4 4 0 1 1 12 18Z"/><path d="M15 13a4.5 4.5 0 0 1-3-4 4.5 4.5 0 0 1-3 4"/><path d="M17.599 6.5a3 3 0 0 0 .399-1.375"/><path d="M6.003 5.125A3 3 0 0 0 6.401 6.5"/><path d="M3.477 10.896a4 4 0 0 1 .585-.396"/><path d="M19.938 10.5a4 4 0 0 1 .585.396"/><path d="M6 18a4 4 0 0 1-1.967-.516"/><path d="M19.967 17.484A4 4 0 0 1 18 18"/>',
        'genre-religion' => '<path d="M10 9h4"/><path d="M12 7v5"/><path d="M14 22v-4a2 2 0 0 0-4 0v4"/><path d="M18 22V5.618a1 1 0 0 0-.553-.894l-4.553-2.277a2 2 0 0 0-1.788 0L6.553 4.724A1 1 0 0 0 6 5.618V22"/><path d="m18 7 3.447 1.724a1 1 0 0 1 .553.894V20a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V9.618a1 1 0 0 1 .553-.894L6 7"/>',
        'genre-business' => '<path d="M16 20V4a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/><rect width="20" height="14" x="2" y="6" rx="2"/>',
        'genre-money' => '<path d="M19 5c-1.5 0-2.8 1.4-3 2-3.5-1.5-11-.3-11 5 0 1.8 0 3 2 4.5V20h4v-2h3v2h4v-4c1-.5 1.7-1 2-2h2v-4h-2c0-1-.5-1.5-1-2V5z"/><path d="M2 9v1c0 1.1.9 2 2 2h1"/><path d="M16 11h.01"/>',
        'genre-politics' => '<path d="m16 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1Z"/><path d="m2 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1Z"/><path d="M7 21h10"/><path d="M12 3v18"/><path d="M3 7h2c2 0 5-1 7-2 2 1 5 2 7 2h2"/>',
        'genre-education' => '<path d="M21.42 10.922a1 1 0 0 0-.019-1.838L12.83 5.18a2 2 0 0 0-1.66 0L2.6 9.08a1 1 0 0 0 0 1.832l8.57 3.908a2 2 0 0 0 1.66 0z"/><path d="M22 10v6"/><path d="M6 12.5V16a6 3 0 0 0 12 0v-3.5"/>',
        'genre-languages' => '<path d="m5 8 6 6"/><path d="m4 14 6-6 2-3"/><path d="M2 5h12"/><path d="M7 2h1"/><path d="m22 22-5-10-5 10"/><path d="M14 18h6"/>',
        'genre-comics' => '<path d="M4 14a1 1 0 0 1-.78-1.63l9.9-10.2a.5.5 0 0 1 .86.46l-1.92 6.02A1 1 0 0 0 13 10h7a1 1 0 0 1 .78 1.63l-9.9 10.2a.5.5 0 0 1-.86-.46l1.92-6.02A1 1 0 0 0 11 14z"/>',
        'genre-picture-book' => '<path d="m20 13.7-2.1-2.1a2 2 0 0 0-2.8 0L9.7 17"/><path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H19a1 1 0 0 1 1 1v18a1 1 0 0 1-1 1H6.5a1 1 0 0 1 0-5H20"/><circle cx="10" cy="8" r="2"/>',
        'genre-animals' => '<circle cx="11" cy="4" r="2"/><circle cx="18" cy="8" r="2"/><circle cx="20" cy="16" r="2"/><path d="M9 10a5 5 0 0 1 5 5v3.5a3.5 3.5 0 0 1-6.84 1.045Q6.52 17.48 4.46 16.84A3.5 3.5 0 0 1 5.5 10Z"/>',
        'genre-garden' => '<path d="M7 20h10"/><path d="M10 20c5.5-2.5.8-6.4 3-10"/><path d="M9.5 9.4c1.1.8 1.8 2.2 2.3 3.7-2 .4-3.5.4-4.8-.3-1.2-.6-2.3-1.9-3-4.2 2.8-.5 4.4 0 5.5.8z"/><path d="M14.1 6a7 7 0 0 0-1.1 4c1.9-.1 3.3-.6 4.3-1.4 1-1 1.6-2.3 1.7-4.6-2.7.1-4 1-4.9 2z"/>',
        'genre-crafts' => '<circle cx="6" cy="6" r="3"/><path d="M8.12 8.12 12 12"/><path d="M20 4 8.12 15.88"/><circle cx="6" cy="18" r="3"/><path d="M14.8 14.8 20 20"/>',
        'genre-photography' => '<path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3l-2.5-3z"/><circle cx="12" cy="13" r="3"/>',
        'genre-film' => '<path d="M20.2 6 3 11l-.9-2.4c-.3-1.1.3-2.2 1.3-2.5l13.5-4c1.1-.3 2.2.3 2.5 1.3Z"/><path d="m6.2 5.3 3.1 3.9"/><path d="m12.4 3.4 3.1 4"/><path d="M3 11h18v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2Z"/>',
        'genre-games' => '<path d="M15.39 4.39a1 1 0 0 0 1.68-.474 2.5 2.5 0 1 1 3.014 3.015 1 1 0 0 0-.474 1.68l1.683 1.682a2.414 2.414 0 0 1 0 3.414L19.61 15.39a1 1 0 0 1-1.68-.474 2.5 2.5 0 1 0-3.014 3.015 1 1 0 0 1 .474 1.68l-1.683 1.682a2.414 2.414 0 0 1-3.414 0L8.61 19.61a1 1 0 0 0-1.68.474 2.5 2.5 0 1 1-3.014-3.015 1 1 0 0 0 .474-1.68l-1.683-1.682a2.414 2.414 0 0 1 0-3.414L4.39 8.61a1 1 0 0 1 1.68.474 2.5 2.5 0 1 0 3.014-3.015 1 1 0 0 1-.474-1.68l1.683-1.682a2.414 2.414 0 0 1 3.414 0z"/>',
        'genre-adventure' => '<path d="m16.24 7.76-1.804 5.411a2 2 0 0 1-1.265 1.265L7.76 16.24l1.804-5.411a2 2 0 0 1 1.265-1.265z"/><circle cx="12" cy="12" r="10"/>',
        'genre-outdoors' => '<path d="m8 3 4 8 5-5 5 15H2L8 3z"/>',
        'genre-war' => '<polyline points="14.5 17.5 3 6 3 3 6 3 17.5 14.5"/><line x1="13" x2="19" y1="19" y2="13"/><line x1="16" x2="20" y1="16" y2="20"/><line x1="19" x2="21" y1="21" y2="19"/><polyline points="14.5 6.5 18 3 21 3 21 6 17.5 9.5"/><line x1="5" x2="9" y1="14" y2="18"/><line x1="7" x2="4" y1="17" y2="20"/><line x1="3" x2="5" y1="19" y2="21"/>',
        'genre-mythology' => '<path d="M22 20v-9H2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2Z"/><path d="M18 11V4H6v7"/><path d="M15 22v-4a3 3 0 0 0-3-3a3 3 0 0 0-3 3v4"/><path d="M22 11V9"/><path d="M2 11V9"/><path d="M6 4V2"/><path d="M18 4V2"/><path d="M10 4V2"/><path d="M14 4V2"/>',
        'genre-sea' => '<path d="M12 22V8"/><path d="M5 12H2a10 10 0 0 0 20 0h-3"/><circle cx="12" cy="5" r="3"/>',
        'genre-vehicles' => '<path d="M19 17h2c.6 0 1-.4 1-1v-3c0-.9-.7-1.7-1.5-1.9C18.7 10.6 16 10 16 10s-1.3-1.4-2.2-2.3c-.5-.4-1.1-.7-1.8-.7H5c-.6 0-1.1.4-1.4.9l-1.4 2.9A3.7 3.7 0 0 0 2 12v4c0 .6.4 1 1 1h2"/><circle cx="7" cy="17" r="2"/><path d="M9 17h6"/><circle cx="17" cy="17" r="2"/>',
        'genre-architecture' => '<path d="M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18Z"/><path d="M6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2"/><path d="M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2"/><path d="M10 6h4"/><path d="M10 10h4"/><path d="M10 14h4"/><path d="M10 18h4"/>',
        'genre-fashion' => '<path d="M20.38 3.46 16 2a4 4 0 0 1-8 0L3.62 3.46a2 2 0 0 0-1.34 2.23l.58 3.47a1 1 0 0 0 .99.84H6v10c0 1.1.9 2 2 2h8a2 2 0 0 0 2-2V10h2.15a1 1 0 0 0 .99-.84l.58-3.47a2 2 0 0 0-1.34-2.23z"/>',
        'genre-short-stories' => '<path d="M13.4 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-7.4"/><path d="M2 6h4"/><path d="M2 10h4"/><path d="M2 14h4"/><path d="M2 18h4"/><path d="M21.378 5.626a1 1 0 1 0-3.004-3.004l-5.01 5.012a2 2 0 0 0-.506.854l-.837 2.87a.5.5 0 0 0 .62.62l2.87-.837a2 2 0 0 0 .854-.506z"/>',
        'genre-journalism' => '<path d="M4 22h16a2 2 0 0 0 2-2V4a2 2 0 0 0-2-2H8a2 2 0 0 0-2 2v16a2 2 0 0 1-2 2Zm0 0a2 2 0 0 1-2-2v-9c0-1.1.9-2 2-2h2"/><path d="M18 14h-8"/><path d="M15 18h-5"/><path d="M10 6h8v4h-8V6Z"/>',
        'genre-dictionary' => '<path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H19a1 1 0 0 1 1 1v18a1 1 0 0 1-1 1H6.5a1 1 0 0 1 0-5H20"/><path d="m8 13 4-7 4 7"/><path d="M9.1 11h5.7"/>',
        'genre-maths' => '<rect width="16" height="20" x="4" y="2" rx="2"/><line x1="8" x2="16" y1="6" y2="6"/><line x1="16" x2="16" y1="14" y2="18"/><path d="M16 10h.01"/><path d="M12 10h.01"/><path d="M8 10h.01"/><path d="M12 14h.01"/><path d="M8 14h.01"/><path d="M12 18h.01"/><path d="M8 18h.01"/>',
        'genre-world' => '<circle cx="12" cy="12" r="10"/><path d="M12 2a14.5 14.5 0 0 0 0 20 14.5 14.5 0 0 0 0-20"/><path d="M2 12h20"/>',
        'genre-regional' => '<path d="M20 10c0 4.993-5.539 10.193-7.399 11.799a1 1 0 0 1-1.202 0C9.539 20.193 4 14.993 4 10a8 8 0 0 1 16 0"/><circle cx="12" cy="10" r="3"/>',
        'genre-family' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'genre-seasons' => '<path d="m17 14 3 3.3a1 1 0 0 1-.7 1.7H4.7a1 1 0 0 1-.7-1.7L7 14h-.3a1 1 0 0 1-.7-1.7L9 9h-.2A1 1 0 0 1 8 7.3L12 3l4 4.3a1 1 0 0 1-.8 1.7H15l3 3.3a1 1 0 0 1-.7 1.7H17Z"/><path d="M12 22v-3"/>',
        'genre-audiobooks' => '<path d="M3 14h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-7a9 9 0 0 1 18 0v7a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3"/>',
        'genre-food' => '<path d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 0 0 2-2V2"/><path d="M7 2v20"/><path d="M21 15V2a5 5 0 0 0-5 5v6c0 1.1.9 2 2 2h3Zm0 0v7"/>',
        'genre-self-help' => '<path d="M9.937 15.5A2 2 0 0 0 8.5 14.063l-6.135-1.582a.5.5 0 0 1 0-.962L8.5 9.936A2 2 0 0 0 9.937 8.5l1.582-6.135a.5.5 0 0 1 .963 0L14.063 8.5A2 2 0 0 0 15.5 9.937l6.135 1.581a.5.5 0 0 1 0 .964L15.5 14.063a2 2 0 0 0-1.437 1.437l-1.582 6.135a.5.5 0 0 1-.963 0z"/><path d="M20 3v4"/><path d="M22 5h-4"/><path d="M4 17v2"/><path d="M5 18H3"/>',
        'search'    => '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
        'scan-line' => '<path d="M3 7V5a2 2 0 0 1 2-2h2"/><path d="M17 3h2a2 2 0 0 1 2 2v2"/><path d="M21 17v2a2 2 0 0 1-2 2h-2"/><path d="M7 21H5a2 2 0 0 1-2-2v-2"/><path d="M7 12h10"/>',
        'menu'      => '<line x1="4" x2="20" y1="6" y2="6"/><line x1="4" x2="20" y1="12" y2="12"/><line x1="4" x2="20" y1="18" y2="18"/>',
        'close'     => '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
        'moon'      => '<path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/>',
        'sun'       => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/>',
        'download'  => '<path d="M12 4v12m0 0l-4-4m4 4l4-4"/><path d="M4 16v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/>',
        'upload'    => '<path d="M12 16V4m0 0l-4 4m4-4l4 4"/><path d="M4 16v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/>',
        'member_preview' => '<path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/>',
        'logout'    => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" x2="9" y1="12" y2="12"/>',
    ];

    return '<svg class="icon' . ($class ? ' ' . $class : '') . '" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" '
         . 'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$name] ?? '') . '</svg>';
}

/** URL of a file in public/assets/ with its modification time as cache buster. */
function asset(string $path): string
{
    $file = FCPATH . 'assets/' . $path;

    return base_url('assets/' . $path) . (is_file($file) ? '?v=' . filemtime($file) : '');
}

/** Theme chosen by the user (cookie set by assets/js/theme.js): 'light', 'dark' or '' = follow the system. */
function theme(): string
{
    $t = service('request')->getCookie('librarious_theme');

    return in_array($t, ['light', 'dark'], true) ? $t : '';
}

/** Dark mode toggle button (state is handled by assets/js/theme.js). */
function theme_toggle(string $extraClass = ''): string
{
    return '<button type="button" class="icon-btn theme-toggle ' . esc($extraClass) . '" data-theme-toggle aria-pressed="false" '
         . 'aria-label="' . esc(t('Dark mode')) . '" title="' . esc(t('Dark mode')) . '">'
         . icon('moon', 'i-moon') . icon('sun', 'i-sun') . '</button>';
}

/** Logo (or initial) and name of the library. */
function club_brand(): string
{
    $logo  = logo_url();
    $image = $logo
        ? '<img src="' . esc($logo) . '" alt="">'
        : '<span class="brand-initial">' . esc(mb_strtoupper(mb_substr(club_name(), 0, 1))) . '</span>';

    return '<div class="brand">' . $image . '<span class="brand-name">' . esc(club_name()) . '</span></div>';
}

function credit(): string
{
    // Same text in every language on purpose. The logo (janrei.de) is drawn in the footer's text colour, so it suits
    // the light and the dark theme and takes the accent colour on hover like the text.
    return '<a href="https://janrei.de" target="_blank" rel="noopener noreferrer">Made by '
         . '<svg class="credit-logo" viewBox="0 0 550 550" role="img" aria-label="Jan" focusable="false">'
         . '<path fill="currentColor" fill-rule="evenodd" transform="matrix(2.583905 0 0 3.319226 -507.897094 -513.324357)" '
         . 'd="M239.133,287.213L239.133,320.353L196.562,320.353L196.562,287.213L239.133,287.213ZM239.133,287.213L239.133,254.073L196.562,254.073L196.562,187.792L239.133,187.792L239.133,220.932L281.704,220.932L281.704,187.792L239.133,187.792L239.133,154.652L366.847,154.652L366.847,187.792L324.276,187.792L324.276,220.932L366.847,220.932L366.847,187.792L409.418,187.792L409.418,254.073L366.847,254.073L366.847,287.213L324.276,287.213L324.276,254.073L281.704,254.073L281.704,287.213L239.133,287.213ZM324.276,287.213L324.276,320.353L281.704,320.353L281.704,287.213L324.276,287.213ZM366.847,287.213L409.418,287.213L409.418,320.353L388.15,303.783L366.881,320.353L366.847,320.353L366.847,287.213Z"/></svg>'
         . '<span class="visually-hidden"> (' . esc(t('opens in a new tab')) . ')</span></a>';
}

/** Links to the imprint and privacy policy, as far as they are set (Settings → Legal notices). Empty string if none. */
function legal_links(): string
{
    $links = '';
    foreach (LEGAL_LINKS as $key => $label) {
        $href = setting($key);
        if ($href !== '' && valid_web_url($href)) {
            $links .= '<a href="' . esc($href) . '" target="_blank" rel="noopener noreferrer">' . esc(t($label))
                    . '<span class="visually-hidden"> (' . esc(t('opens in a new tab')) . ')</span></a>';
        }
    }

    return $links === '' ? '' : '<nav class="legal-links" aria-label="' . esc(t('Legal notices')) . '">' . $links . '</nav>';
}

/** Staff in the member view (Auth::readerMode()): a bar on the members' pages with the way back. */
function member_view_banner(): string
{
    if (! service('auth')->inMemberView()) {
        return '';
    }

    return '<form method="post" data-test-allowed action="' . esc(url('member_preview')) . '" class="member-view-bar" role="note">' . csrf_field()
        . '<input type="hidden" name="off" value="1"><span>' . icon('member_preview') . esc(t('You are seeing the member view.')) . '</span>'
        . '<button type="submit" class="btn btn-sm">' . esc(t('Back to administration')) . '</button></form>';
}

/** The notice on every page of a test version (.env: librarious.testMode). */
function test_banner(): string
{
    if (! test_mode()) {
        return '';
    }

    return '<div class="alert alert-warning" role="note"><strong>' . esc(t('Test version')) . '</strong> – '
        . esc(t('Look around as you like: nothing can be changed or deleted, and no book data is looked up online. No e-mails are sent – login codes appear here instead.')) . '</div>';
}

/** The flash messages waiting in the session. Errors interrupt screen readers (alert), the rest is announced politely. */
function render_flashes(): string
{
    $html = '';
    foreach (take_flashes() as [$type, $msg]) {
        $html .= '<div class="alert alert-' . esc($type) . '" role="' . ($type === 'error' ? 'alert' : 'status') . '">' . esc($msg) . '</div>';
    }

    return $html;
}

// ---------------------------------------------------------------- forms

/** Open a form section: title + description on the left, a 12-column field grid on the right. */
function form_section_start(string $title, string $description = '', int $level = 2): string
{
    $h = 'h' . max(2, min(4, $level));

    return '<div class="form-section"><div class="form-section-head">'
        . ($title !== '' ? "<{$h}>" . esc($title) . "</{$h}>" : '')
        . ($description !== '' ? '<p>' . esc($description) . '</p>' : '')
        . '</div><div class="form-grid">';
}

function form_section_end(): string
{
    return "</div></div>\n";
}

/**
 * A form field with label, help text and error. Width via 'span' (1–12 columns, default 6) or 'wide' => true (12).
 * 'suggestions' => [...] offers values to pick from while typing (a <datalist>; free text stays possible).
 * Errors and help texts are linked via aria-describedby, invalid fields get aria-invalid.
 */
function form_field(string $name, array $f, string $value, ?string $error = null): string
{
    return view_cell(FormFieldCell::class, ['name' => $name, 'field' => $f, 'value' => $value, 'error' => $error]);
}

/**
 * IBAN field: the stored value is never put into the page. It shows the masked IBAN; typing a new one replaces it,
 * leaving it empty keeps it. (Administrators can reveal the full IBAN in the member's detail view – logged.)
 */
function iban_field(array $f, ?array $member, ?string $error, string $entered = ''): string
{
    return view_cell(IbanFieldCell::class, ['field' => $f, 'masked' => $member ? member_iban_masked($member) : '', 'error' => $error, 'entered' => $entered]);
}

/**
 * ✕ in the corner of an upload preview (logo, book cover – see assets/js/upload.js): takes back a chosen file, or
 * marks the stored image for removal. $field: name of the hidden "remove" field ('1' = remove on save), only when an
 * image is stored – without one the button only appears once a file is chosen.
 */
function upload_remove_button(string $label, ?string $field): string
{
    return ($field !== null ? '<input type="hidden" name="' . esc($field) . '" value="0" data-upload-remove>' : '')
        . '<button type="button" class="upload-remove" data-upload-clear data-label-stored="' . esc($label) . '" data-label-file="'
        . esc(t('Remove the chosen image')) . '" aria-label="' . esc($label) . '" title="' . esc($label) . '"' . ($field === null ? ' hidden' : '') . '>'
        . icon('close') . '</button>';
}



// ---------------------------------------------------------------- books and loans

/** Book cover, or a placeholder with the title. $size: 'sm' (lists) or 'lg' (detail page). */
function book_cover(array $title, string $size = 'sm'): string
{
    $url = BookData::coverUrl($title);
    if ($url) {
        return '<img class="cover cover-' . esc($size) . '" src="' . esc($url) . '" alt="" loading="lazy">';
    }

    return generated_cover($title, $size);
}

/**
 * Fallback cover of a book without a cover image: a typographic cover in one of four publisher-style layouts (classic,
 * large title, classics series with frame and label, printed motif), with paper grain, light and the hinge near the
 * spine. Colour, layout and motif come from a hash of the title, so a book looks the same everywhere – also in the
 * book form's preview before it has an ID. Everything is sized in cqi (percent of the cover's width, see books.css),
 * so the same cover works from the lists to the book page.
 */
function generated_cover(array $title, string $size = 'sm'): string
{
    // background, text, accent (rules and motifs), paper (label of the classics series)
    $palettes = [
        ['#9a2e26', '#f4ede0', '#e7c36a', '#f2ecdf'], // red
        ['#1f2b44', '#eee8da', '#d0ad5f', '#efe9dc'], // navy
        ['#191919', '#f2eee6', '#d65a3c', '#efe9dc'], // black
        ['#f1eee7', '#1b1b1b', '#b3311f', '#ffffff'], // white
        ['#e5d9c1', '#2a2420', '#7d2f23', '#f6f1e6'], // cream
        ['#d8a42f', '#1a1a1a', '#1a1a1a', '#f4ecd9'], // mustard
        ['#d6632c', '#fbf6ee', '#1a1a1a', '#f6efe3'], // orange
        ['#25402f', '#ece5d3', '#d0ad5f', '#ece6d6'], // fir green
        ['#5b1e2b', '#f0e5d7', '#d0ad5f', '#efe6d8'], // bordeaux
        ['#1f5661', '#f1ece2', '#e4b24c', '#efeadf'], // petrol
        ['#a9c1d3', '#14233a', '#b3311f', '#f3f1ea'], // light blue
        ['#d8a59a', '#2a1a18', '#1f2b44', '#f6efe8'], // old rose
        ['#25479d', '#f6f3ec', '#f2c84b', '#f3efe6'], // cobalt
    ];
    $name                        = trim((string) $title['title']);
    $author                      = trim(explode(',', (string) ($title['authors'] ?? ''))[0]);
    $genre                       = trim((string) ($title['genre'] ?? ''));
    [$bg, $ink, $accent, $paper] = $palettes[crc32('palette:' . $name) % count($palettes)];
    $layout                      = ['classic', 'large', 'frame', 'motif'][crc32('layout:' . $name) % 4];
    $shade                       = round(0.93 + (crc32('shade:' . $name) % 1000) / 1000 * 0.12, 3); // like different print runs

    // Average character widths (last-but-two argument) measured for Cormorant Garamond (serif layouts) and Instrument Sans (motif)
    $fontSize = match ($layout) {
        'large' => cover_title_size($name, 80, 4, 0.53, 11, 24),
        'frame' => cover_title_size($name, 58, 3, 0.5, 6.5, 11),
        'motif' => cover_title_size($name, 82, 2, 0.74, 4.8, 8),
        default => cover_title_size($name, 78, 3, 0.51, 8, 15),
    };
    $t  = '<span class="cv-title cv-text" style="font-size:' . $fontSize . 'cqi">' . esc(mb_strimwidth($name, 0, 80, '…')) . '</span>';
    $by = $author !== '' ? '<span class="cv-author cv-text">' . esc($author) . '</span>' : '';

    $body = match ($layout) {
        'large' => '<span class="cv-large">' . $t . '<span class="cv-foot cv-text">' . ($by ?: '<span></span>')
            . ($genre !== '' ? '<span class="cv-genre">' . esc($genre) . '</span>' : '') . '</span></span>',
        'frame' => '<span class="cv-frame-outer"></span><span class="cv-frame-inner"></span>'
            . '<span class="cv-label">' . $t . '<span class="cv-label-rule"></span>' . $by . '</span>',
        'motif' => '<svg class="cv-motif" viewBox="0 0 100 96" preserveAspectRatio="xMidYMid meet" focusable="false">'
            . cover_motif(crc32('motif:' . $name) % 4, $ink, $accent) . '</svg><span class="cv-halftone"></span>'
            . '<span class="cv-motif-text">' . $t . $by . '</span>',
        default => '<span class="cv-classic">' . $by . '<span class="cv-rule"></span>' . $t . '</span>',
    };

    return '<span class="cover cover-' . esc($size) . ' cover-placeholder cv-layout-' . $layout . '" aria-hidden="true"'
        . ' style="--cv-bg:' . $bg . ';--cv-ink:' . $ink . ';--cv-accent:' . $accent . ';--cv-paper:' . $paper . ';--cv-shade:' . $shade . '">'
        . '<span class="cv-art">' . $body . '</span>'
        . '<span class="cv-grain"></span><span class="cv-light"></span><span class="cv-hinge"></span></span>';
}

/**
 * Title size in cqi (percent of the cover width), so the title fits in at most $lines lines of $width cqi and its
 * longest word fits on one line. $cw is the average character width of the font in em.
 */
function cover_title_size(string $title, float $width, int $lines, float $cw, float $min, float $max): float
{
    $length  = max(1, mb_strlen($title));
    $longest = max(array_map('mb_strlen', preg_split('/\s+/u', $title) ?: [$title]));
    $size    = min($max, ($width * $lines) / ($length * $cw), $width / (max(1, $longest) * $cw));

    return round(max($min, $size), 2);
}

/** Screen-printed motif, slightly off register: a layer in the text colour under the shape in the accent colour. */
function cover_motif(int $motif, string $ink, string $accent): string
{
    $shape = match ($motif) {
        0       => '<circle cx="50" cy="50" r="29"/>',
        1       => '<path d="M14 74 A36 36 0 0 1 86 74 Z"/><rect x="14" y="79" width="72" height="3"/>',
        2       => '<rect x="24" y="30" width="12" height="52"/><rect x="44" y="18" width="12" height="64"/><rect x="64" y="40" width="12" height="42"/>',
        default => '<path d="M29 84 V50 A21 21 0 0 1 71 50 V84 Z"/>',
    };

    return '<g transform="translate(2.2 1.6)" fill="' . $ink . '" opacity=".85">' . $shape . '</g><g fill="' . $accent . '">' . $shape . '</g>';
}

/** State of a loan row (or a copy row joined with its open loan): available, reserved, lent or overdue. */
function loan_state(array $row): string
{
    return LoanModel::state($row);
}

/** Link to the member of a loan (or copy row with its loan); "deleted" once the loan is detached from the member. */
function member_link(array $row, bool $lastNameFirst = false): string
{
    if (! $row['member_id']) {
        return '<span class="muted">' . esc(t('deleted')) . '</span>';
    }
    $name = match (true) {
        (bool) $row['anonymised_at'] => t('Anonymised member'),
        $lastNameFirst               => $row['last_name'] . ', ' . $row['first_name'],
        default                      => $row['first_name'] . ' ' . $row['last_name'],
    };

    return '<a href="' . esc(member_url((int) $row['member_id'])) . '">' . esc($name) . '</a>';
}

/** Column heading that sorts a list by $column (and reverses on the second click), keeping the other parameters. */
function sort_link(string $page, string $column, string $label, string $sort, string $dir, array $params): string
{
    $newDir = $sort === $column && $dir === 'asc' ? 'desc' : 'asc';
    $arrow  = $sort === $column ? icon($dir === 'asc' ? 'chevron-up' : 'chevron-down', 'sort-icon') : ''; // aria-sort on the <th> says it

    return '<a href="' . esc(url($page, ['sort' => $column, 'dir' => $newDir] + $params)) . '">' . esc($label) . $arrow . '</a>';
}

function loan_state_badge(string $state): string
{
    return '<span class="badge badge-' . esc($state) . '">' . esc(t(LoanModel::STATES[$state] ?? $state)) . '</span>';
}


// ---------------------------------------------------------------- reader layout (member accounts)

/** At most this many books per shelf – the rest is behind the "Show all" slide at the end. */
const SHELF_MAX = 12;

/** Does the signed-in user get the reader front end? */
function reader_mode(): bool
{
    return service('auth')->readerMode();
}

/** Availability of a title as a small status pill (copies_total / copies_available from TitleModel::countColumns()). */
function reader_availability(array $t): string
{
    $copies     = (int) $t['copies_total'];
    $avail      = (int) $t['copies_available'];
    [$class, $label] = match (true) {
        $copies === 0 => ['none', t('No copies')],
        $avail > 0    => ['yes', t('Available')],
        default       => ['no', t('Not available')],
    };

    return '<span class="avail avail-' . $class . '">' . esc($label) . '</span>';
}




/** style attribute that tints an element in a genre's colour (CSS --tint, see GenreStyle::tint()). */
function genre_tint_style(string $color): string
{
    return ' style="--tint: ' . esc(GenreStyle::tint($color)) . '"';
}

/**
 * A tile on the members' start page: a genre with its icon and colour (Settings → Genres, App\Libraries\GenreStyle),
 * or – with $color '' – the neutral "All books" tile.
 */
function reader_genre_tile(string $name, string $href, string $icon, string $color = ''): string
{
    $attrs = $color === '' ? ' genre-tile-all"' : '"' . genre_tint_style($color);

    return '<a class="genre-tile' . $attrs . ' href="' . esc($href) . '">'
        . '<span class="genre-tile-icon" aria-hidden="true">' . icon($icon) . '</span>'
        . '<span class="genre-tile-name">' . esc($name) . '</span></a>';
}
