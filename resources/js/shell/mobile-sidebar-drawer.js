/**
 * Mobile shell drawer (<768px): body[data-mobile-sidebar="open"|"closed"].
 * Does not touch data-sidebar (rail/expanded) or sidebar-state.js.
 */
(function () {
    'use strict';

    const MQ = '(max-width: 768px)';
    const ATTR = 'data-mobile-sidebar';

    function isMobileDrawer() {
        return typeof window.matchMedia === 'function' && window.matchMedia(MQ).matches;
    }

    function setOpen(open) {
        document.body.setAttribute(ATTR, open ? 'open' : 'closed');
        const overlay = document.querySelector('[data-shell-mobile-overlay]');
        const btn = document.querySelector('.sst-mobile-sidebar-toggle');
        if (overlay) {
            overlay.setAttribute('aria-hidden', open ? 'false' : 'true');
            overlay.toggleAttribute('inert', !open);
        }
        if (btn) {
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            const label = open ? 'Close menu' : 'Open menu';
            btn.setAttribute('aria-label', label);
            btn.setAttribute('title', label);
        }
        if (open) {
            document.body.classList.add('shell-mobile-drawer-open');
        } else {
            document.body.classList.remove('shell-mobile-drawer-open');
        }
    }

    function close() {
        setOpen(false);
    }

    function toggle() {
        if (!isMobileDrawer()) {
            return;
        }
        const cur = document.body.getAttribute(ATTR) === 'open';
        setOpen(!cur);
    }

    function ensureToggleButton() {
        if (document.querySelector('.sst-mobile-sidebar-toggle')) {
            return;
        }
        const actions = document.querySelector('.shell-topbar__actions.admin-topbar-right')
            || document.querySelector('.admin-topbar-right');
        if (!actions) {
            return;
        }
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'admin-tb-btn sst-mobile-sidebar-toggle';
        btn.setAttribute('aria-expanded', 'false');
        btn.setAttribute('aria-controls', 'shell-main-sidebar');
        btn.innerHTML =
            '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>';
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            toggle();
        });
        actions.insertBefore(btn, actions.firstChild);
    }

    function onSidebarNavClick(e) {
        const aside = e.target.closest('aside.admin-sidebar.shell-sidebar');
        if (!aside || !isMobileDrawer()) {
            return;
        }
        if (e.target.closest('a[href], button[type="submit"]')) {
            close();
        }
    }

    function onBreakpointChange() {
        if (!isMobileDrawer()) {
            close();
        }
    }

    function init() {
        if (!document.body.classList.contains('app-shell')) {
            return;
        }
        if (!document.body.hasAttribute(ATTR)) {
            document.body.setAttribute(ATTR, 'closed');
        }
        ensureToggleButton();
        setOpen(document.body.getAttribute(ATTR) === 'open');

        const overlay = document.querySelector('[data-shell-mobile-overlay]');
        if (overlay) {
            overlay.addEventListener('click', close);
        }

        const sidebar = document.querySelector('aside.admin-sidebar.shell-sidebar');
        if (sidebar) {
            sidebar.addEventListener('click', onSidebarNavClick);
        }

        if (typeof window.matchMedia === 'function') {
            const mql = window.matchMedia(MQ);
            const handler = () => onBreakpointChange();
            if (mql.addEventListener) {
                mql.addEventListener('change', handler);
            } else {
                mql.addListener(handler);
            }
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
