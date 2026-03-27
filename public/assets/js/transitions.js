/**
 * SST Ventures OS — Page Transitions
 * AOD-inspired polish: main content rises + blur clears; sidebar stays fixed.
 * MPA View Transitions: assets/css/page-transitions.css (linked from layout).
 * Laravel: shell uses .admin-main / .admin-page / .admin-sidebar (see adapters below).
 */
(function () {
    'use strict';

    var NAV_PENDING_KEY = 'sst-nav-pending';

    // ── View Transitions API: skipped transitions reject with AbortError (normal) ──
    (function viewTransitionAbortHandling() {
        function attachSafeCatch(vt) {
            if (!vt || typeof vt !== 'object') return;
            ['ready', 'finished', 'updateCallbackDone'].forEach(function (key) {
                try {
                    var p = vt[key];
                    if (p && typeof p.then === 'function') {
                        p.catch(function (err) {
                            if (err && err.name !== 'AbortError') {
                                console.warn('View transition "' + key + '":', err);
                            }
                        });
                    }
                } catch (e) {
                    /* ignore */
                }
            });
        }
        if (typeof Document !== 'undefined' && typeof Document.prototype.startViewTransition === 'function') {
            var orig = Document.prototype.startViewTransition;
            Document.prototype.startViewTransition = function (updateCallback) {
                var vt = orig.call(this, updateCallback);
                attachSafeCatch(vt);
                return vt;
            };
        }
        window.addEventListener('unhandledrejection', function (e) {
            var r = e.reason;
            if (!r || r.name !== 'AbortError') return;
            var msg = String(r.message || '');
            if (/transition|skipped|skip|view transition/i.test(msg)) {
                e.preventDefault();
            }
        });
    })();

    var SEL = {
        topbar: '.topbar, .admin-topbar',
        mainEnter: '.main, .admin-page',
        sidebar: '.sidebar, .admin-sidebar',
        navLink: '.sb-item, .nav-item, .mob-nav-item, .admin-nav-link',
    };

    // ── Inject transition styles ──────────────────────────────────
    var style = document.createElement('style');
    style.textContent = `
    @media (prefers-reduced-motion: no-preference) {
      .main.sst-page-enter,
      .admin-page.sst-page-enter {
        animation: sst-page-rise 0.52s cubic-bezier(0.22, 1, 0.36, 1) forwards !important;
        will-change: opacity, transform, filter;
      }
      @keyframes sst-page-rise {
        from { opacity: 0; transform: translateY(14px); filter: blur(7px); }
        to   { opacity: 1; transform: translateY(0); filter: blur(0); }
      }
    }
    @media (prefers-reduced-motion: reduce) {
      .main.sst-page-enter, .admin-page.sst-page-enter { animation: none !important; }
    }

    body.sst-leaving {
      opacity: 0;
      transition: opacity .18s cubic-bezier(0.22, 1, 0.36, 1);
      pointer-events: none;
    }

    .sb-item.nav-loading::after,
    .admin-nav-link.nav-loading::after,
    .mob-nav-item.nav-loading::after {
      content: '';
      position: absolute;
      right: 10px; top: 50%;
      transform: translateY(-50%);
      width: 6px; height: 6px;
      border-radius: 50%;
      background: var(--accent);
      animation: sst-pulse .7s infinite;
    }
    .admin-nav-link { position: relative; }
    @keyframes sst-pulse {
      0%,100% { opacity:1; transform:translateY(-50%) scale(1); }
      50%      { opacity:.4; transform:translateY(-50%) scale(.6); }
    }

    #sst-progress {
      position: fixed;
      top: 0; left: 0;
      height: 2px;
      width: 0%;
      background: linear-gradient(90deg, var(--accent), var(--accent-secondary), #10B981);
      z-index: 99999;
      transition: width .3s ease;
      border-radius: 0 2px 2px 0;
      box-shadow: 0 0 8px rgba(255,238,50,.6);
    }
    #sst-progress.done {
      width: 100% !important;
      opacity: 0;
      transition: width .2s ease, opacity .3s ease .1s;
    }

    .sidebar { transition: width .35s cubic-bezier(0.4, 0, 0.2, 1), min-width .35s cubic-bezier(0.4, 0, 0.2, 1); }
    .main { transition: margin-left .35s cubic-bezier(0.4, 0, 0.2, 1); }
    .admin-sidebar { transition: width .35s cubic-bezier(0.4, 0, 0.2, 1), min-width .35s cubic-bezier(0.4, 0, 0.2, 1); }
    .admin-main { transition: margin-left .35s cubic-bezier(0.4, 0, 0.2, 1); }

    .sidebar { overflow-y: auto; overflow-x: hidden; scrollbar-width: none; -ms-overflow-style: none; }
    .sidebar::-webkit-scrollbar { display: none; }
    .sb-section { scrollbar-width: none; -ms-overflow-style: none; min-height: 0; padding: 8px 10px 8px !important; flex: 0 0 auto !important; overflow-y: visible !important; }
    .sb-section::-webkit-scrollbar { display: none; }
    .sb-label { margin-bottom: 8px !important; }
    body.sidebar-collapsed .sidebar { width: 72px !important; min-width: 72px !important; }
    body.sidebar-collapsed .main { margin-left: 72px !important; }
    body.sidebar-collapsed .sb-logo > div,
    body.sidebar-collapsed .sb-label,
    body.sidebar-collapsed .sb-item .sb-badge,
    body.sidebar-collapsed .sb-user > div:not(.sb-avatar),
    body.sidebar-collapsed .sb-user-name,
    body.sidebar-collapsed .sb-user-role,
    body.sidebar-collapsed .sb-logout { opacity: 0; visibility: hidden; max-width: 0; min-width: 0; overflow: hidden; transition: opacity .2s ease, max-width .25s ease, visibility .2s; }
    body.sidebar-collapsed .sb-logo { justify-content: center; align-items: center; padding: 16px; overflow: hidden; }
    body.sidebar-collapsed .sb-logo img { flex-shrink: 0 !important; }
    body.sidebar-collapsed .sb-label { display: none !important; }
    body.sidebar-collapsed .sb-item { position: relative; width: 100%; min-width: 0; min-height: 40px; gap: 0; justify-content: center; align-items: center; padding: 12px; margin-bottom: 4px; overflow: hidden; transition: padding .2s ease, min-height .2s ease; }
    body.sidebar-collapsed .sb-item svg { width: 16px !important; height: 16px !important; min-width: 16px; flex-shrink: 0 !important; margin: 0 !important; flex: 0 0 16px; }
    body.sidebar-collapsed .sb-section { padding: 6px 8px 6px !important; min-height: 0; flex: 0 0 auto !important; transition: padding .2s ease; }
    body.sidebar-collapsed .sb-more-toggle { display: none !important; }
    body.sidebar-collapsed .sb-more { display: none !important; }
    body.sidebar-collapsed .sb-footer { padding: 8px; flex-shrink: 0; margin-top: auto; }
    body.sidebar-collapsed .sb-user { width: 100%; min-width: 0; justify-content: center; align-items: center; padding: 10px; overflow: hidden; gap: 0; }
    body.sidebar-collapsed .sb-user .sb-avatar { margin: 0 !important; width: 32px !important; height: 32px !important; min-width: 32px !important; min-height: 32px !important; flex-shrink: 0 !important; font-size: 12px !important; display: flex !important; align-items: center !important; justify-content: center !important; }
    .sb-logo > div, .sb-label, .sb-item .sb-badge, .sb-user > div:not(.sb-avatar), .sb-user-name, .sb-user-role, .sb-logout { max-width: 200px; transition: opacity .2s ease, max-width .25s ease, visibility .2s; }
    .sb-toggle {
      width: 34px;
      height: 34px;
      border-radius: 8px;
      background: var(--surface);
      border: 1px solid var(--border);
      color: var(--muted);
      cursor: pointer;
      display: flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
      transition: all .2s;
    }
    .sb-toggle:hover { background: var(--accent-bg); color: var(--accent); border-color: var(--accent-border); }
    .sb-toggle svg { transition: transform .3s cubic-bezier(0.4, 0, 0.2, 1); }
    body.sidebar-collapsed .sb-toggle svg { transform: rotate(180deg); }
    .topbar, .admin-topbar { gap: 16px; flex-wrap: nowrap; }
    .topbar-right, .admin-topbar-right { flex-wrap: nowrap; flex-shrink: 0; }
    .topbar .sb-toggle, .admin-topbar .sb-toggle { flex-shrink: 0; }
    .sidebar > .sb-toggle { position: absolute; right: 8px; top: 18px; z-index: 10; }

    body.sidebar-collapsed .admin-sidebar { width: 72px !important; min-width: 72px !important; padding-left: 8px; padding-right: 8px; }
    body.sidebar-collapsed .admin-main { margin-left: 72px !important; }
    body.sidebar-collapsed .admin-sidebar-brand > div:not(.admin-sidebar-logo),
    body.sidebar-collapsed .admin-sidebar-title,
    body.sidebar-collapsed .admin-sidebar-sub,
    body.sidebar-collapsed .admin-nav-text,
    body.sidebar-collapsed .admin-sidebar-user-text,
    body.sidebar-collapsed .admin-sidebar-footer > .admin-nav-link .admin-nav-text { opacity: 0; max-height: 0; overflow: hidden; margin: 0 !important; padding: 0 !important; }
    body.sidebar-collapsed .admin-sidebar-brand { justify-content: center; padding-bottom: 12px; }
    body.sidebar-collapsed .admin-nav-link { justify-content: center; padding: 10px 8px; }
    body.sidebar-collapsed .admin-nav-icon { margin: 0 !important; }
    body.sidebar-collapsed .admin-sidebar-user { justify-content: center; }
    body.sidebar-collapsed .admin-sidebar-avatar { margin: 0 auto !important; }

    .breadcrumb { display: flex; align-items: center; gap: 8px; font-size: 12px; color: var(--muted); margin-bottom: 20px; flex-wrap: wrap; }
    .breadcrumb a { color: var(--muted); text-decoration: none; transition: color .15s; }
    .breadcrumb a:hover { color: var(--accent); }
    .breadcrumb span { color: var(--muted); }
    .breadcrumb .bc-sep { color: var(--muted); user-select: none; }
    .sb-item-txt { display: inline-block; transition: opacity .2s ease, max-width .25s ease; }
    body.sidebar-collapsed .sb-item .sb-item-txt,
    body.sidebar-collapsed .sb-item .sb-badge { position: absolute; left: 0; top: 50%; transform: translateY(-50%); opacity: 0; pointer-events: none; width: 0; overflow: hidden; transition: opacity .25s ease; }
  `;
    document.head.appendChild(style);

    function wrapSbItemText() {
        document.querySelectorAll('.sb-item').forEach(function (el) {
            var walker = document.createTreeWalker(el, NodeFilter.SHOW_TEXT, null, false);
            var texts = [];
            while (walker.nextNode()) texts.push(walker.currentNode);
            texts.forEach(function (t) {
                if (t.textContent.trim()) {
                    var s = document.createElement('span');
                    s.className = 'sb-item-txt';
                    t.parentNode.insertBefore(s, t);
                    s.appendChild(t);
                }
            });
        });
    }

    function wrapAdminNavText() {
        document.querySelectorAll('.admin-nav-link').forEach(function (el) {
            if (el.querySelector('.admin-nav-text')) return;
            var toWrap = [];
            for (var i = 0; i < el.childNodes.length; i++) {
                var n = el.childNodes[i];
                if (n.nodeType === Node.TEXT_NODE && n.textContent.trim()) {
                    toWrap.push(n);
                }
            }
            toWrap.forEach(function (t) {
                var span = document.createElement('span');
                span.className = 'admin-nav-text';
                t.parentNode.insertBefore(span, t);
                span.appendChild(t);
            });
        });
    }

    function ensureTopbarLeft() {
        var topbar = document.querySelector(SEL.topbar);
        if (!topbar) return null;
        var left = topbar.querySelector('.topbar-left');
        if (!left) {
            left = document.createElement('div');
            left.className = 'topbar-left';
            left.style.cssText = 'display:flex;align-items:center;gap:8px;flex-shrink:0;margin-right:12px;';
            topbar.insertBefore(left, topbar.firstChild);
        }
        return left;
    }

    function initSidebarToggle() {
        var sidebar = document.querySelector(SEL.sidebar);
        if (!sidebar) return;
        if (document.querySelector('.sb-toggle')) return;

        if (document.querySelector('.sb-item')) wrapSbItemText();
        if (document.querySelector('.admin-nav-link')) wrapAdminNavText();

        var collapsed = false;
        try {
            collapsed = localStorage.getItem('sst-sidebar-collapsed') === '1';
        } catch (e) {}
        if (collapsed) document.body.classList.add('sidebar-collapsed');

        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'sb-toggle';
        btn.setAttribute('aria-label', 'Toggle sidebar');
        btn.innerHTML =
            '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 18 9 12 15 6"/></svg>';
        btn.onclick = function () {
            document.body.classList.toggle('sidebar-collapsed');
            try {
                localStorage.setItem(
                    'sst-sidebar-collapsed',
                    document.body.classList.contains('sidebar-collapsed') ? '1' : '0'
                );
            } catch (e) {}
        };

        var left = ensureTopbarLeft();
        if (left) {
            left.appendChild(btn);
        } else {
            sidebar.insertBefore(btn, sidebar.firstChild);
        }
    }

    var useLiquidProgress =
        !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var bar;
    var wrap;

    if (useLiquidProgress) {
        wrap = document.createElement('div');
        wrap.id = 'sst-progress-wrap';
        wrap.className = 'hidden';
        wrap.innerHTML = '<div class="sst-liquid-progress"></div>';
        document.body.appendChild(wrap);
        bar = wrap.querySelector('.sst-liquid-progress');
    } else {
        bar = document.createElement('div');
        bar.id = 'sst-progress';
        document.body.appendChild(bar);
    }

    function startProgress() {
        try {
            sessionStorage.setItem(NAV_PENDING_KEY, '1');
        } catch (e) {}
        if (useLiquidProgress && wrap) {
            wrap.classList.remove('hidden');
            bar.style.width = '0%';
            bar.classList.remove('done');
            bar.offsetHeight;
            setTimeout(function () {
                bar.style.width = '70%';
            }, 10);
            setTimeout(function () {
                bar.style.width = '85%';
            }, 200);
        } else {
            bar.style.width = '0%';
            bar.classList.remove('done');
            bar.offsetHeight;
            setTimeout(function () {
                bar.style.width = '70%';
            }, 10);
            setTimeout(function () {
                bar.style.width = '85%';
            }, 200);
        }
    }

    function finishProgress() {
        try {
            if (sessionStorage.getItem(NAV_PENDING_KEY) !== '1') return;
            sessionStorage.removeItem(NAV_PENDING_KEY);
        } catch (e) {
            return;
        }
        if (useLiquidProgress && wrap) {
            bar.style.width = '100%';
            bar.classList.add('done');
            setTimeout(function () {
                wrap.classList.add('hidden');
            }, 250);
            setTimeout(function () {
                bar.style.width = '0%';
                bar.classList.remove('done');
                wrap.classList.remove('hidden');
            }, 600);
        } else {
            bar.style.width = '100%';
            setTimeout(function () {
                bar.classList.add('done');
            }, 100);
            setTimeout(function () {
                bar.style.width = '0%';
                bar.classList.remove('done');
            }, 500);
        }
    }

    function initContentEnter() {
        var reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var mainEl = document.querySelector(SEL.mainEnter);
        if (mainEl && !reduced) {
            mainEl.classList.add('sst-page-enter');
            function onAnimEnd(ev) {
                if (ev.target !== mainEl || ev.animationName !== 'sst-page-rise') return;
                mainEl.removeEventListener('animationend', onAnimEnd);
                mainEl.classList.remove('sst-page-enter');
                mainEl.style.willChange = 'auto';
            }
            mainEl.addEventListener('animationend', onAnimEnd);
            setTimeout(function () {
                if (!mainEl.classList.contains('sst-page-enter')) return;
                mainEl.removeEventListener('animationend', onAnimEnd);
                mainEl.classList.remove('sst-page-enter');
                mainEl.style.willChange = 'auto';
            }, 700);
        } else if (!reduced) {
            document.body.style.opacity = '0';
            document.body.style.transition = 'opacity .3s cubic-bezier(0.22, 1, 0.36, 1)';
            requestAnimationFrame(function () {
                requestAnimationFrame(function () {
                    document.body.style.opacity = '1';
                });
            });
        }
    }

    window.addEventListener('load', function () {
        finishProgress();
    });

    function bootLayoutAndEnter() {
        initContentEnter();
        initSidebarToggle();
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bootLayoutAndEnter);
    } else {
        bootLayoutAndEnter();
    }

    function sameOriginHref(href) {
        try {
            var u = new URL(href, window.location.href);
            return u.origin === window.location.origin;
        } catch (e) {
            return false;
        }
    }

    document.addEventListener('click', function (e) {
        if (e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
        var link = e.target.closest('a[href]');
        if (!link) return;

        var href = link.getAttribute('href');
        if (!href) return;
        if (!sameOriginHref(link.href)) return;
        if (href.startsWith('#')) return;
        if (href.startsWith('javascript')) return;
        if (href.startsWith('mailto') || href.startsWith('tel')) return;
        if (link.target === '_blank') return;
        if (link.hasAttribute('download')) return;
        if (link.classList.contains('no-transition')) return;

        e.preventDefault();

        var sbItem = link.closest(SEL.navLink);
        if (sbItem) sbItem.classList.add('nav-loading');

        startProgress();
        document.body.classList.add('sst-leaving');

        setTimeout(function () {
            window.location.href = link.href;
        }, 180);
    });

    window.addEventListener('pageshow', function (e) {
        if (e.persisted) {
            document.body.classList.remove('sst-leaving');
            document.body.style.opacity = '1';
        }
    });

    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form || form.tagName !== 'FORM') return;
        if (form.id === 'filterForm') return;
        if (form.dataset.noTransition !== undefined) return;
        startProgress();
        document.body.classList.add('sst-leaving');
    });
})();
