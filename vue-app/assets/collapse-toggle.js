/**
 * Minimal replacement for Bootstrap 4's collapse plugin.
 *
 * Handles clicks on any element with data-toggle="collapse" and toggles the
 * "show" class on the element(s) matched by its data-target (or href).
 * Visibility comes from the existing `.collapse:not(.show) { display: none }`
 * rule, so markup rendered by Vue components keeps working unchanged.
 * Uses a single delegated listener, so it also covers elements added later.
 */
(function () {
    function resolveTargets(trigger) {
        var selector = trigger.getAttribute('data-target');
        if (!selector || selector === '#') {
            var href = trigger.getAttribute('href');
            selector = href && href.charAt(0) === '#' ? href : null;
        }
        if (!selector) {
            return [];
        }
        try {
            return Array.prototype.slice.call(document.querySelectorAll(selector));
        } catch (e) {
            return [];
        }
    }

    document.addEventListener('click', function (event) {
        var trigger = event.target && event.target.closest
            ? event.target.closest('[data-toggle="collapse"]')
            : null;
        if (!trigger) {
            return;
        }
        if (trigger.tagName === 'A') {
            event.preventDefault();
        }

        var targets = resolveTargets(trigger);
        if (targets.length === 0) {
            return;
        }

        var willShow = !targets[0].classList.contains('show');
        targets.forEach(function (el) {
            el.classList.toggle('show', willShow);
        });
        trigger.setAttribute('aria-expanded', willShow ? 'true' : 'false');
    });
})();
