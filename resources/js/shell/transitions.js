/**
 * SST Ventures OS — Page Transitions
 * AOD-inspired polish: main content rises + blur clears; sidebar stays fixed.
 * MPA View Transitions: assets/css/page-transitions.css (linked from layout).
 * Laravel: shell uses .admin-main / .admin-page / .admin-sidebar (see adapters below).
 */
(function () {
    'use strict';

    if (typeof window !== 'undefined' && window.__FLOWOS_TRANSITIONS_INIT__) {
        return;
    }
    if (typeof window !== 'undefined') {
        window.__FLOWOS_TRANSITIONS_INIT__ = true;
    }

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

    // Transition styles are now static in `resources/css/flowos-page-transitions.css`.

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
