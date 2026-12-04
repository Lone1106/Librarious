<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\GenreStyle;
use App\Models\AuditModel;
use App\Models\GenreModel;

/**
 * Genres: the list books pick their genre from (book form) – members browse by it on their start page, where up to
 * GenreModel::MAX_FEATURED genres are tiles with their own icon and colour. Administrators only.
 * Renaming moves the books along, deleting leaves them without a genre.
 */
class Genres extends BaseController
{
    public function index()
    {
        $genres = model(GenreModel::class);
        $errors = [];

        if ($this->isPost()) {
            $action = post('action');

            if ($action === 'featured') {
                // The genres on the members' start page: the checked boxes, at most GenreModel::MAX_FEATURED
                $checked = array_values(array_filter(array_map('intval', (array) ($this->request->getPost('featured') ?? []))));
                $errors += $this->validationErrors(['featured' => $checked], ['featured' => [
                    'rules'  => 'max_count[' . GenreModel::MAX_FEATURED . ']',
                    'errors' => ['max_count' => t('Choose at most {max} genres for the members\' start page.', ['max' => GenreModel::MAX_FEATURED])],
                ]]);
                if (! $errors) {
                    $before = $genres->featured();
                    $genres->setFeatured($checked);
                    $after = $genres->featured();
                    if ($before !== $after) {
                        audit('genre.featured', null, null, null, ['featured' => [implode(', ', $before), implode(', ', $after)]]);
                    }
                    flash('success', t('Start page genres saved.'));

                    return $this->redirectTo('genres');
                }
            }

            $genre = $genres->findGenre((int) post('id'));
            if ($genre && $action === 'delete') {
                $genres->remove($genre);
                audit('genre.deleted', 'genre', (int) $genre['id'], $genre['name'], ['books' => (string) $genre['books']]);
                flash('success', t('Genre "{name}" deleted.', ['name' => $genre['name']]));

                return $this->redirectTo('genres');
            }
            if (! $errors) {
                return $this->redirectTo('genres');
            }
        }

        return view('pages/genres', [
            'title'   => t('Genres'),
            'active'  => 'genres',
            'genres'  => $genres->withBookCounts(),
            'errors'  => $errors,
            // After a failed save the boxes show what was checked
            'checked' => isset($errors['featured']) ? array_map('intval', (array) $this->request->getPost('featured')) : null,
            'max'     => GenreModel::MAX_FEATURED,
        ]);
    }

    /** A new genre, or name, icon and colour of an existing one. */
    public function edit(?string $id = null)
    {
        $genres = model(GenreModel::class);
        $genre  = $id !== null ? $genres->findGenre((int) $id) : null;
        if ($id !== null && ! $genre) {
            flash('error', t('Genre not found.'));

            return $this->redirectTo('genres');
        }
        $data   = $genre ? array_intersect_key($genre, array_flip(['name', 'icon', 'color'])) : $genres->defaults();
        $errors = [];

        if ($this->isPost()) {
            [$data, $errors] = $genres->validateGenre($this->request->getPost(['name', 'icon', 'color']), $genre ? (int) $genre['id'] : null);
            if (! $errors) {
                $savedId = $genres->saveGenre($data, $genre);
                if (! $genre) {
                    audit('genre.created', 'genre', $savedId, $data['name']);
                } elseif ($diff = AuditModel::diff($genre, $data, ['name', 'icon', 'color'])) {
                    audit('genre.updated', 'genre', $savedId, $data['name'], $diff);
                }
                flash('success', $genre ? t('Genre "{name}" saved.', ['name' => $data['name']]) : t('Genre "{name}" added.', ['name' => $data['name']]));

                return $this->redirectTo('genres');
            }
        }

        return view('pages/genre_edit', [
            'title'  => $genre ? t('Edit: {name}', ['name' => $genre['name']]) : t('New genre'),
            'active' => 'genres',
            'genre'  => $genre,
            'data'   => $data,
            'errors' => $errors,
            'icons'  => GenreStyle::ICONS,
        ]);
    }
}
