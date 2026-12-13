/*! LaraFire: stands in for Bootstrap's data-bs-* behaviours (modal, dropdown, collapse, alert
 * dismiss) when the host layout ships no Bootstrap JS, e.g. Foundation 3.x. Only elements inside
 * .larafire-ui are handled; with window.bootstrap present this does nothing. */
(function () {
    'use strict';

    if (window.__larafireHostJs) {
        return;
    }
    window.__larafireHostJs = true;

    var inScope = function (el) {
        return !!(el && el.closest && el.closest('.larafire-ui'));
    };
    var bootstrapPresent = function () {
        return !!(window.bootstrap && window.bootstrap.Modal);
    };
    var targetOf = function (el) {
        var selector = el.getAttribute('data-bs-target') || el.getAttribute('href');
        if (!selector || selector.charAt(0) !== '#') {
            return null;
        }
        try {
            return document.querySelector(selector);
        } catch (e) {
            return null;
        }
    };

    /* ---------- modal ---------- */
    var backdrop = null;
    var openModal = null;

    function showModal(modal) {
        if (openModal) {
            hideModal(openModal);
        }
        backdrop = document.createElement('div');
        backdrop.className = 'modal-backdrop fade';
        document.body.appendChild(backdrop);
        modal.style.display = 'block';
        modal.removeAttribute('aria-hidden');
        modal.setAttribute('aria-modal', 'true');
        document.body.classList.add('modal-open');
        // Next frame, so the fade transition runs.
        window.requestAnimationFrame(function () {
            backdrop && backdrop.classList.add('show');
            modal.classList.add('show');
        });
        openModal = modal;
        var focusable = modal.querySelector('input, select, textarea, button:not(.btn-close)');
        if (focusable) {
            setTimeout(function () { focusable.focus(); }, 50);
        }
    }

    function hideModal(modal) {
        modal.classList.remove('show');
        modal.style.display = 'none';
        modal.setAttribute('aria-hidden', 'true');
        modal.removeAttribute('aria-modal');
        document.body.classList.remove('modal-open');
        if (backdrop) {
            backdrop.remove();
            backdrop = null;
        }
        if (openModal === modal) {
            openModal = null;
        }
    }

    /* ---------- dropdown ---------- */
    function closeDropdowns(except) {
        document.querySelectorAll('.larafire-ui .dropdown-menu.show').forEach(function (menu) {
            if (menu === except) {
                return;
            }
            menu.classList.remove('show');
            var toggle = menu.parentElement && menu.parentElement.querySelector('[data-bs-toggle="dropdown"]');
            toggle && toggle.setAttribute('aria-expanded', 'false');
        });
    }

    document.addEventListener('click', function (event) {
        if (bootstrapPresent()) {
            return;
        }

        var trigger = event.target.closest('[data-bs-toggle], [data-bs-dismiss]');

        // Click outside any open dropdown closes it; a click on a menu item too.
        if (!trigger || trigger.getAttribute('data-bs-toggle') !== 'dropdown') {
            closeDropdowns(null);
        }

        // Click on the dimmed area around a modal dialog.
        if (openModal && event.target === openModal && openModal.getAttribute('data-bs-backdrop') !== 'static') {
            hideModal(openModal);

            return;
        }

        if (!trigger || !inScope(trigger)) {
            return;
        }

        var toggle = trigger.getAttribute('data-bs-toggle');
        var dismiss = trigger.getAttribute('data-bs-dismiss');

        if (toggle === 'modal') {
            event.preventDefault();
            var modal = targetOf(trigger);
            modal && showModal(modal);
        } else if (toggle === 'dropdown') {
            event.preventDefault();
            var menu = trigger.parentElement && trigger.parentElement.querySelector('.dropdown-menu');
            if (menu) {
                var open = !menu.classList.contains('show');
                closeDropdowns(menu);
                menu.classList.toggle('show', open);
                trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
            }
        } else if (toggle === 'collapse') {
            event.preventDefault();
            var panel = targetOf(trigger);
            if (panel) {
                var expanded = !panel.classList.contains('show');
                panel.classList.toggle('show', expanded);
                trigger.setAttribute('aria-expanded', expanded ? 'true' : 'false');
                trigger.classList.toggle('collapsed', !expanded);
            }
        } else if (dismiss === 'modal') {
            event.preventDefault();
            var current = trigger.closest('.modal');
            current && hideModal(current);
        } else if (dismiss === 'alert') {
            event.preventDefault();
            var alert = trigger.closest('.alert');
            alert && alert.remove();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (bootstrapPresent() || event.key !== 'Escape') {
            return;
        }
        closeDropdowns(null);
        if (openModal && openModal.getAttribute('data-bs-keyboard') !== 'false') {
            hideModal(openModal);
        }
    });
})();
