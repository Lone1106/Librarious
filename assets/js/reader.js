/**
 * Reader layout (member accounts):
 *  - Shelves become Swiper sliders (assets/vendor/swiper). The markup is a plain list that scrolls sideways,
 *    so without JavaScript – or if Swiper fails to load – the books are still all reachable.
 *  - The account menu (<details> in the top bar) closes on a click outside and on Escape.
 */
(function () {
    'use strict';

    // ---------------------------------------------------------------- shelves
    var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    document.querySelectorAll('[data-shelf]').forEach(function (shelf) {
        var viewport = shelf.querySelector('[data-shelf-viewport]');
        var track = shelf.querySelector('[data-shelf-track]');
        var prev = shelf.querySelector('[data-shelf-prev]');
        var next = shelf.querySelector('[data-shelf-next]');
        if (typeof window.Swiper !== 'function' || !viewport || !track) return;

        viewport.classList.add('swiper');
        track.classList.add('swiper-wrapper');
        Array.prototype.forEach.call(track.children, function (li) { li.classList.add('swiper-slide'); });
        prev.parentNode.hidden = false;

        new window.Swiper(viewport, {
            slidesPerView: 'auto',
            spaceBetween: 16,
            breakpoints: { 721: { spaceBetween: 22 } },
            speed: reduceMotion ? 0 : 450,
            watchOverflow: true,      // nothing to slide → arrows get "swiper-button-lock" (hidden in CSS)
            grabCursor: true,
            freeMode: { enabled: true, momentumBounce: false },
            mousewheel: { forceToAxis: true },
            navigation: { prevEl: prev, nextEl: next, addIcons: false },
            a11y: {
                prevSlideMessage: prev.getAttribute('aria-label'),
                nextSlideMessage: next.getAttribute('aria-label'),
                slideRole: 'listitem', // keep the list semantics of <ul>/<li>
                slideLabelMessage: null
            }
        });
    });

    // ---------------------------------------------------------------- account menu
    var menu = document.querySelector('[data-user-menu]');
    if (!menu) return;
    var toggle = menu.querySelector('summary');
    toggle.setAttribute('aria-haspopup', 'true');
    menu.addEventListener('toggle', function () {
        toggle.setAttribute('aria-expanded', menu.open ? 'true' : 'false');
    });
    toggle.setAttribute('aria-expanded', 'false');
    document.addEventListener('click', function (ev) {
        if (menu.open && !menu.contains(ev.target)) menu.open = false;
    });
    document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape' && menu.open) {
            menu.open = false;
            toggle.focus();
        }
    });
})();
