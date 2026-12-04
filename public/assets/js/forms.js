/**
 * Form helpers
 * - After a failed submit, focus the first invalid field (its error text is linked via aria-describedby)
 * - "Today" button next to date fields: <button data-today="input-id">
 * - Genre form (data-genre-style): the picked colour tints the form right away; the icon dropdown (data-icon-picker)
 *   shows the chosen icon in its button and closes after a choice, on Escape and on a click outside
 */
(function () {
    'use strict';

    var firstInvalid = document.querySelector('[aria-invalid="true"]');
    if (firstInvalid) {
        firstInvalid.focus();
    }

    document.addEventListener('click', function (ev) {
        var btn = ev.target.closest('[data-today]');
        if (!btn) return;
        var input = document.getElementById(btn.getAttribute('data-today'));
        if (!input) return;
        var d = new Date();
        var pad = function (n) { return (n < 10 ? '0' : '') + n; };
        input.value = d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
        input.dispatchEvent(new Event('change', { bubbles: true }));
    });

    var genreForm = document.querySelector('[data-genre-style]');
    if (genreForm) {
        var color = genreForm.querySelector('input[name=color]');
        if (color) {
            color.addEventListener('input', function () { genreForm.style.setProperty('--tint', color.value); });
        }
    }

    document.querySelectorAll('[data-icon-picker]').forEach(function (picker) {
        var current = picker.querySelector('[data-icon-current]');
        var close = function () {
            if (!picker.open) return;
            picker.open = false;
            picker.querySelector('summary').focus();
        };
        picker.addEventListener('change', function (ev) {
            var box = ev.target.closest('.icon-choice');
            if (!box || !current) return;
            current.innerHTML = '';
            current.appendChild(box.querySelector('.icon').cloneNode(true));
            var name = document.createElement('span');
            name.textContent = box.querySelector('.icon-choice-name').textContent;
            current.appendChild(name);
        });
        // A click (not arrow keys, which move between the radios) picks the icon and closes the panel
        picker.addEventListener('click', function (ev) {
            if (ev.target.matches('.icon-choice input') && ev.detail > 0) close();
        });
        picker.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape' || (ev.key === 'Enter' && ev.target.matches('.icon-choice input'))) {
                ev.preventDefault();
                close();
            }
        });
        document.addEventListener('click', function (ev) {
            if (picker.open && !picker.contains(ev.target)) picker.open = false;
        });
    });
})();
