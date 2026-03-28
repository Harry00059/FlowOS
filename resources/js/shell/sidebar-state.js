/**
 * Shell sidebar width mode: expanded | rail. Persists as localStorage key ui.sidebar.
 */
(function () {
    'use strict';

    const STORAGE_KEY = 'ui.sidebar';
    const valid = ['rail', 'expanded'];

    function currentMode() {
        return document.body.getAttribute('data-sidebar') === 'rail' ? 'rail' : 'expanded';
    }

    function applyMode(mode) {
        if (!valid.includes(mode)) {
            mode = 'expanded';
        }
        document.body.setAttribute('data-sidebar', mode);
        try {
            localStorage.setItem(STORAGE_KEY, mode);
        } catch (e) {
            /* ignore */
        }
        updateToggle();
    }

    function toggle() {
        applyMode(currentMode() === 'rail' ? 'expanded' : 'rail');
    }

    function updateToggle() {
        var btn = document.querySelector('.sst-sidebar-toggle');
        if (!btn) {
            return;
        }
        var rail = currentMode() === 'rail';
        btn.setAttribute('aria-pressed', rail ? 'true' : 'false');
        var label = rail ? 'Expand sidebar' : 'Collapse sidebar';
        btn.setAttribute('aria-label', label);
        btn.setAttribute('title', label);
    }

    function addToggle() {
        if (document.querySelector('.sst-sidebar-toggle')) {
            return;
        }
        var topbar = document.querySelector('.admin-topbar');
        if (!topbar) {
            return;
        }
        var right = topbar.querySelector('.admin-topbar-right');
        if (!right) {
            return;
        }
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'admin-tb-btn sst-sidebar-toggle';
        btn.innerHTML =
            '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><line x1="9" y1="3" x2="9" y2="21"/></svg>';
        btn.addEventListener('click', toggle);
        var theme = right.querySelector('.sst-theme-toggle');
        if (theme) {
            theme.insertAdjacentElement('afterend', btn);
        } else {
            right.insertBefore(btn, right.firstChild);
        }
        updateToggle();
    }

    function init() {
        try {
            const saved = localStorage.getItem(STORAGE_KEY);
            if (valid.includes(saved)) {
                document.body.setAttribute('data-sidebar', saved);
            }
        } catch (e) {
            /* ignore */
        }
        addToggle();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
