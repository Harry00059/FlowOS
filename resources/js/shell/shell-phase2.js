/**
 * SST Ventures OS — Phase 2 & 3 Enhancements
 * Theme toggle, mobile sidebar, command palette, notifications, shortcuts, a11y
 */
window.SST_SHELL_PHASE2 = true;

(function () {
    'use strict';

    var SEL = {
        topbar: '.topbar, .admin-topbar',
        topbarRight: '.topbar-right, .admin-topbar-right',
        sidebar: '.sidebar, .admin-sidebar',
        navLinks: '.sb-item[href], .admin-nav-link[href], .admin-breadcrumb a[href], .breadcrumb a[href]',
        mainContent: '.admin-page, .main, .page',
        sidebarFooter: '.sb-footer, .admin-sidebar-footer',
    };

    // ── Settings (persisted) ───────────────────────────────────────
    function getSetting(key, def) {
        try {
            var v = localStorage.getItem('sst-' + key);
            return v !== null ? v : def;
        } catch (e) {
            return def;
        }
    }
    function setSetting(key, val) {
        try {
            localStorage.setItem('sst-' + key, String(val));
        } catch (e) {}
    }

    // ── Theme Toggle ───────────────────────────────────────────────
    /** Only apply when user has explicitly saved a theme (theme-init.js sets initial html otherwise). */
    function initTheme() {
        try {
            var v = localStorage.getItem('sst-theme');
            if (v === 'light' || v === 'dark') {
                document.documentElement.setAttribute('data-theme', v);
            }
        } catch (e) {}
    }
    function toggleTheme() {
        var theme = document.documentElement.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
        document.documentElement.setAttribute('data-theme', theme);
        setSetting('theme', theme);
        updateThemeToggleIcon();
    }
    function updateThemeToggleIcon() {
        var btn = document.querySelector('.sst-theme-toggle');
        if (!btn) return;
        var isDark = document.documentElement.getAttribute('data-theme') === 'dark';
        btn.innerHTML = isDark
            ? '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>'
            : '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="5"/><path d="M12 1v2M12 21v2M4.22 4.22l1.42 1.42M18.36 18.36l1.42 1.42M1 12h2M21 12h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"/></svg>';
        btn.setAttribute('aria-label', isDark ? 'Switch to light theme' : 'Switch to dark theme');
    }
    function ensureTopbarRight() {
        var topbar = document.querySelector(SEL.topbar);
        if (!topbar) return null;
        var right = topbar.querySelector(SEL.topbarRight);
        if (!right) {
            right = document.createElement('div');
            right.className = 'topbar-right';
            right.style.cssText = 'margin-left:auto;display:flex;align-items:center;gap:8px;flex-wrap:nowrap;flex-shrink:0;';
            topbar.appendChild(right);
        }
        return right;
    }
    function insertAfterTopbarRight(el, afterSelector) {
        var right = ensureTopbarRight();
        if (!right) return;
        var ref = right.querySelector(afterSelector);
        if (ref && ref.nextSibling) right.insertBefore(el, ref.nextSibling);
        else if (ref) right.appendChild(el);
        else right.insertBefore(el, right.firstChild);
    }

    function addThemeToggle() {
        if (document.querySelector('.sst-theme-toggle')) return;
        var btn = document.createElement('button');
        btn.className = 'tb-btn sst-theme-toggle';
        btn.type = 'button';
        btn.onclick = toggleTheme;
        var right = ensureTopbarRight();
        if (right) {
            right.insertBefore(btn, right.firstChild);
        } else {
            var footer = document.querySelector(SEL.sidebarFooter);
            if (footer) {
                var wrap = document.createElement('div');
                wrap.className = 'sst-theme-wrap';
                wrap.style.cssText =
                    'display:flex;justify-content:center;padding:8px 0;border-bottom:1px solid var(--sidebar-border);margin-bottom:8px;';
                wrap.appendChild(btn);
                footer.insertBefore(wrap, footer.firstChild);
                btn.className = 'tb-btn sst-theme-toggle';
                btn.style.cssText = 'background:var(--sidebar-hover);border:1px solid var(--sidebar-border);color:var(--sidebar-text);';
            }
        }
        updateThemeToggleIcon();
    }

    function addCommandPaletteTrigger() {
        if (document.querySelector('.sst-cp-trigger')) return;
        var btn = document.createElement('button');
        btn.className = 'tb-btn sst-cp-trigger';
        btn.setAttribute('aria-label', 'Quick search (Ctrl+K or ⌘K)');
        btn.innerHTML =
            '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>';
        btn.onclick = openCommandPalette;
        insertAfterTopbarRight(btn, '.sst-theme-toggle');
    }

    // ── Mobile Sidebar (drawer) ────────────────────────────────────
    var overlay = null;
    function getSidebar() {
        return document.querySelector(SEL.sidebar);
    }
    function initMobileSidebar() {
        if (window.innerWidth > 768) return;
        if (document.querySelector('.sst-hamburger')) return;
        var sidebar = getSidebar();
        if (!sidebar) return;
        overlay = document.createElement('div');
        overlay.className = 'sst-sidebar-overlay';
        overlay.setAttribute('aria-hidden', 'true');
        overlay.onclick = closeMobileSidebar;
        document.body.appendChild(overlay);
        sidebar.classList.add('sst-mobile-drawer');
        var hamburger = document.createElement('button');
        hamburger.className = 'sst-hamburger';
        hamburger.setAttribute('aria-label', 'Open menu');
        hamburger.innerHTML = '<span></span><span></span><span></span>';
        hamburger.onclick = openMobileSidebar;
        var topbar = document.querySelector(SEL.topbar);
        if (topbar) topbar.insertBefore(hamburger, topbar.firstChild);
        var closeBtn = sidebar.querySelector('.sb-toggle');
        if (closeBtn)
            closeBtn.onclick = function () {
                closeMobileSidebar();
            };
    }
    function openMobileSidebar() {
        document.body.classList.add('sst-mobile-menu-open');
        if (overlay) {
            overlay.classList.add('active');
            overlay.setAttribute('aria-hidden', 'false');
        }
    }
    function closeMobileSidebar() {
        document.body.classList.remove('sst-mobile-menu-open');
        if (overlay) {
            overlay.classList.remove('active');
            overlay.setAttribute('aria-hidden', 'true');
        }
    }
    function cleanupMobileSidebar() {
        closeMobileSidebar();
        var h = document.querySelector('.sst-hamburger');
        if (h) h.remove();
        if (overlay && overlay.parentNode) overlay.parentNode.removeChild(overlay);
        overlay = null;
        var sidebar = getSidebar();
        if (sidebar) sidebar.classList.remove('sst-mobile-drawer');
    }

    // ── Command Palette ─────────────────────────────────────────────
    var paletteEl = null;
    function getNavLinks() {
        var links = [];
        document.querySelectorAll(SEL.navLinks).forEach(function (a) {
            var href = a.getAttribute('href');
            if (href && !href.startsWith('#') && !href.startsWith('javascript')) {
                var text = (a.textContent || '').trim().replace(/\s+/g, ' ');
                if (text) links.push({ href: href, text: text });
            }
        });
        return links;
    }
    function openCommandPalette() {
        if (!paletteEl) createCommandPalette();
        paletteEl.classList.add('open');
        paletteEl.querySelector('.sst-cp-input').value = '';
        paletteEl.querySelector('.sst-cp-input').focus();
        filterPalette('');
    }
    function closeCommandPalette() {
        if (paletteEl) paletteEl.classList.remove('open');
    }
    function createCommandPalette() {
        paletteEl = document.createElement('div');
        paletteEl.className = 'sst-command-palette';
        paletteEl.setAttribute('role', 'dialog');
        paletteEl.setAttribute('aria-label', 'Quick search');
        paletteEl.innerHTML =
            '<div class="sst-cp-backdrop"></div><div class="sst-cp-box"><input type="text" class="sst-cp-input" placeholder="Search or type a command..." autocomplete="off"><div class="sst-cp-results"></div><div class="sst-cp-hint">↑↓ Navigate · Enter Select · Esc Close</div></div>';
        paletteEl.querySelector('.sst-cp-backdrop').onclick = closeCommandPalette;
        var input = paletteEl.querySelector('.sst-cp-input');
        input.oninput = function () {
            filterPalette(this.value);
        };
        input.onkeydown = function (e) {
            if (e.key === 'Escape') {
                closeCommandPalette();
                e.preventDefault();
            }
            var items = paletteEl.querySelectorAll('.sst-cp-item');
            var cur = paletteEl.querySelector('.sst-cp-item.highlight');
            if (e.key === 'ArrowDown' && items.length) {
                e.preventDefault();
                var next = cur ? cur.nextElementSibling : items[0];
                if (next) {
                    items.forEach(function (i) {
                        i.classList.remove('highlight');
                    });
                    next.classList.add('highlight');
                    next.focus();
                }
            }
            if (e.key === 'ArrowUp' && items.length) {
                e.preventDefault();
                var prev = cur ? cur.previousElementSibling : items[items.length - 1];
                if (prev) {
                    items.forEach(function (i) {
                        i.classList.remove('highlight');
                    });
                    prev.classList.add('highlight');
                    prev.focus();
                }
            }
            if (e.key === 'Enter' && cur) {
                cur.click();
                e.preventDefault();
            }
        };
        document.body.appendChild(paletteEl);
    }
    function filterPalette(q) {
        var results = paletteEl.querySelector('.sst-cp-results');
        var links = getNavLinks();
        q = (q || '').toLowerCase().trim();
        var filtered = q ? links.filter(function (l) {
            return l.text.toLowerCase().indexOf(q) >= 0;
        }) : links;
        results.innerHTML = filtered
            .slice(0, 10)
            .map(function (l) {
                return '<a href="' + l.href + '" class="sst-cp-item no-transition">' + escapeHtml(l.text) + '</a>';
            })
            .join('');
        var first = results.querySelector('.sst-cp-item');
        if (first) first.classList.add('highlight');
    }
    function escapeHtml(s) {
        var d = document.createElement('div');
        d.textContent = s;
        return d.innerHTML;
    }

    // ── Keyboard Shortcuts ──────────────────────────────────────────
    function initShortcuts() {
        document.addEventListener('keydown', function (e) {
            var mod = e.ctrlKey || e.metaKey;
            if (mod && (e.key === 'k' || e.key === 'K')) {
                if (document.querySelector('.command-center-wrap')) {
                    return;
                }
                e.preventDefault();
                openCommandPalette();
            }
            if (e.key === 'Escape') {
                closeCommandPalette();
                closeMobileSidebar();
            }
        });
    }

    // ── Accessibility ───────────────────────────────────────────────
    function initA11y() {
        document.querySelectorAll('.sb-item, .tb-btn, .sb-toggle, .admin-nav-link, .admin-tb-btn').forEach(function (el) {
            if (!el.getAttribute('aria-label') && !(el.textContent || '').trim()) el.setAttribute('aria-label', 'Button');
        });
        if (!document.querySelector('.sst-skip-link')) {
            var skip = document.createElement('a');
            skip.href = '#main-content';
            skip.className = 'sst-skip-link';
            skip.textContent = 'Skip to main content';
            skip.onclick = function (e) {
                e.preventDefault();
                var m =
                    document.getElementById('main-content') ||
                    document.querySelector(SEL.mainContent) ||
                    document.querySelector('.admin-main');
                if (m) m.focus();
            };
            document.body.insertBefore(skip, document.body.firstChild);
        }
        var main =
            document.querySelector(SEL.mainContent) || document.querySelector('.main, .page') || document.querySelector('.admin-main');
        if (main && !main.id) main.id = 'main-content';
        if (main) main.setAttribute('tabindex', '-1');
    }

    // ── Inject Phase 2/3 CSS ────────────────────────────────────────
    var phaseStyle = document.createElement('style');
    phaseStyle.textContent = `
    .sst-theme-toggle, .sst-cp-trigger, .tb-btn, .sb-toggle { flex-shrink: 0; }
    .sst-theme-toggle { margin-right: 0; }
    .topbar, .admin-topbar { overflow: visible !important; }
    .topbar-right, .admin-topbar-right { overflow: visible !important; }
    .sst-hamburger { display: none; width: 40px; height: 40px; flex-direction: column; justify-content: center; align-items: center; gap: 5px; background: rgba(22,27,34,.8); border: 1px solid rgba(255,255,255,.08); border-radius: 10px; cursor: pointer; flex-shrink: 0; }
    .sst-hamburger span { width: 18px; height: 2px; background: var(--muted); border-radius: 1px; transition: all .2s; }
    .sst-sidebar-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,.5); z-index: 99; opacity: 0; transition: opacity .2s; }
    .sst-sidebar-overlay.active { display: block; opacity: 1; }
    .sst-mobile-drawer { transform: translateX(-100%); transition: transform .3s ease; }
    body.sst-mobile-menu-open .sst-mobile-drawer { transform: translateX(0); }
    .sst-command-palette { display: none; position: fixed; inset: 0; z-index: 99999; align-items: center; justify-content: center; padding: 20px; box-sizing: border-box; }
    .sst-command-palette.open { display: flex; }
    .sst-cp-backdrop { position: absolute; inset: 0; background: rgba(0,0,0,.5); }
    .sst-cp-box { position: relative; width: 100%; max-width: 520px; margin: 0 auto; background: linear-gradient(180deg,var(--surface) 0%,var(--surface2) 100%); border: 1px solid var(--border); border-radius: 12px; box-shadow: 0 24px 48px rgba(0,0,0,.4); overflow: hidden; }
    [data-theme="light"] .sst-cp-box { background: #fff; border-color: rgba(255,238,50,.3); box-shadow: 0 24px 48px rgba(0,0,0,.12); }
    [data-theme="light"] .sst-cp-input { color: #1A1A1A !important; }
    [data-theme="light"] .sst-cp-input::placeholder { color: #4A5568 !important; }
    [data-theme="light"] .sst-cp-item { color: #4A5568 !important; }
    [data-theme="light"] .sst-cp-item:hover, [data-theme="light"] .sst-cp-item.highlight { background: rgba(255,238,50,.2) !important; color: #1A1A1A !important; }
    [data-theme="light"] .sst-cp-hint { color: #4A5568 !important; border-color: rgba(255,238,50,.2) !important; }
    .sst-cp-input { width: 100%; padding: 14px 18px; font-size: 15px; background: transparent; border: none; color: var(--text); outline: none; }
    .sst-cp-input::placeholder { color: #64748B; }
    .sst-cp-results { max-height: 280px; overflow-y: auto; scrollbar-width: thin; scrollbar-color: rgba(255,255,255,.2) transparent; }
    .sst-cp-results::-webkit-scrollbar { width: 6px; }
    .sst-cp-results::-webkit-scrollbar-track { background: transparent; }
    .sst-cp-results::-webkit-scrollbar-thumb { background: rgba(255,255,255,.2); border-radius: 3px; }
    .sst-cp-item { display: block; padding: 10px 18px; color: var(--muted); text-decoration: none; transition: background .15s; }
    .sst-cp-item:hover, .sst-cp-item.highlight { background: var(--accent-bg); color: var(--text); }
    .sst-cp-hint { padding: 10px 18px; font-size: 12px; color: #64748B; border-top: 1px solid rgba(255,255,255,.06); }
    .sst-notif-wrap { position: relative; }
    .sst-notif-dot { position: absolute; top: 6px; right: 6px; width: 6px; height: 6px; background: #EF4444; border-radius: 50%; display: none; }
    .sst-notif-dropdown { display: none; position: fixed; width: 320px; max-width: calc(100vw - 24px); background: var(--surface); border: 1px solid var(--border); border-radius: 12px; box-shadow: 0 12px 32px rgba(0,0,0,.4); overflow: hidden; z-index: 99998; }
    .sst-notif-dropdown.open { display: block; }
    [data-theme="light"] .sst-notif-dropdown { background: #fff; border-color: rgba(255,238,50,.3); box-shadow: 0 12px 32px rgba(0,0,0,.12); }
    [data-theme="light"] .sst-notif-header { color: #4A5568 !important; border-color: rgba(255,238,50,.2) !important; }
    [data-theme="light"] .sst-notif-empty { color: #4A5568 !important; }
    .sst-notif-header { padding: 12px 16px; font-size: 12px; font-weight: 700; color: var(--muted); text-transform: uppercase; border-bottom: 1px solid var(--border); }
    .sst-notif-list { max-height: 280px; overflow-y: auto; }
    .sst-notif-empty { padding: 24px; text-align: center; color: #64748B; font-size: 13px; }
    .sst-skip-link { position: absolute; top: -100px; left: 12px; padding: 8px 16px; background: var(--accent); color: var(--bg); font-size: 13px; font-weight: 600; border-radius: 8px; z-index: 99999; transition: top .2s; }
    .sst-skip-link:focus { top: 12px; outline: 2px solid var(--accent-secondary); outline-offset: 2px; }
    @media (max-width: 768px) {
      .sst-hamburger { display: flex; }
      .sidebar, .admin-sidebar { display: none; }
      .sst-mobile-drawer { display: flex !important; position: fixed; top: 0; left: 0; height: 100vh; z-index: 100; box-shadow: 4px 0 24px rgba(0,0,0,.3); }
      body.sst-mobile-menu-open .sst-mobile-drawer { display: flex !important; }
      .main, .admin-main { margin-left: 0 !important; }
      .sb-toggle { display: none; }
    }
  `;
    document.head.appendChild(phaseStyle);

    // ── Performance: debounce resize ─────────────────────────────────
    var resizeTimer;
    function onResize() {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(function () {
            if (window.innerWidth <= 768) {
                if (!document.querySelector('.sst-hamburger')) initMobileSidebar();
            } else {
                cleanupMobileSidebar();
            }
        }, 100);
    }

    // ── Init ───────────────────────────────────────────────────────
    function runInit() {
        initTheme();
        addThemeToggle();
        addCommandPaletteTrigger();
        initMobileSidebar();
        initShortcuts();
        initA11y();
        window.addEventListener('resize', onResize);
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', runInit);
    } else {
        runInit();
    }
})();
