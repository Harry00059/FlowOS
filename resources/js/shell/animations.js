/**
 * SST Ventures OS — Advanced Animations
 * 1. Magnetic | 2. Kinetic Typography | 3. Direction-Aware Hover
 * 4. Adaptive Dark Mode | 5. Liquid Progress (handled in transitions.js)
 */

(function () {
    'use strict';

    if (typeof window !== 'undefined' && window.__FLOWOS_ANIMATIONS_INIT__) {
        return;
    }
    if (typeof window !== 'undefined') {
        window.__FLOWOS_ANIMATIONS_INIT__ = true;
    }

    var _cfg = typeof window !== 'undefined' ? window.__FLOWOS_SHELL__ : null;
    if (_cfg && _cfg.features && _cfg.features.shell_animations === false) {
        return;
    }

    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;


    function runMotionEnter(el, options) {
        if (window.motion && typeof window.motion.enter === 'function') {
            return window.motion.enter(el, options);
        }
        return Promise.resolve({ skipped: true, reason: 'motion-unavailable' });
    }

    // ── 1. MAGNETIC INTERACTION ───────────────────────────────────
    function initMagnetic() {
        var els = document.querySelectorAll(
            '.sst-magnetic, .sst-theme-toggle, .sst-cp-trigger, .briefing-btn.primary, .sb-avatar, .tb-btn.sst-theme-toggle, .tb-btn.sst-cp-trigger'
        );
        var radius = 20;
        var strength = 0.15;

        els.forEach(function (el) {
            el.classList.add('sst-magnetic');
            var rect = null;

            function update(e) {
                if (!rect) rect = el.getBoundingClientRect();
                var cx = rect.left + rect.width / 2;
                var cy = rect.top + rect.height / 2;
                var dx = e.clientX - cx;
                var dy = e.clientY - cy;
                var dist = Math.sqrt(dx * dx + dy * dy);
                if (dist < radius) {
                    var pull = (radius - dist) / radius;
                    var tx = dx * strength * pull;
                    var ty = dy * strength * pull;
                    el.style.transform = 'translate(' + tx + 'px, ' + ty + 'px)';
                } else {
                    el.style.transform = '';
                }
            }

            function reset() {
                el.style.transform = '';
                rect = null;
            }

            el.addEventListener('mouseenter', function () {
                rect = el.getBoundingClientRect();
            });
            el.addEventListener('mousemove', update);
            el.addEventListener('mouseleave', reset);
        });
    }

    // ── 2. DIRECTION-AWARE HOVER ───────────────────────────────────
    function initDirectionAware() {
        var els = document.querySelectorAll('.sst-dir-hover, .stat-card, .div-card, .recent-panel, .card');
        els.forEach(function (el) {
            if (el.querySelector('.sst-dir-overlay')) return;
            var overlay = document.createElement('div');
            overlay.className = 'sst-dir-overlay';
            el.appendChild(overlay);

            var getDirection = function (e) {
                var rect = el.getBoundingClientRect();
                var x = e.clientX - rect.left;
                var y = e.clientY - rect.top;
                var w = rect.width;
                var h = rect.height;
                var fromTop = y < h * 0.25;
                var fromBottom = y > h * 0.75;
                var fromLeft = x < w * 0.25;
                var fromRight = x > w * 0.75;
                if (fromTop) return 'top';
                if (fromBottom) return 'bottom';
                if (fromLeft) return 'left';
                if (fromRight) return 'right';
                return x < w / 2 ? 'left' : 'right';
            };

            el.addEventListener('mouseenter', function (e) {
                overlay.classList.remove('from-top', 'from-bottom', 'from-left', 'from-right');
                overlay.classList.add('from-' + getDirection(e));
            });
        });
    }

    // ── 3. ADAPTIVE DARK MODE TRANSITION ───────────────────────────
    function initThemeTransition() {
        if (window.SST_SHELL_PHASE2) return;
        var btn = document.querySelector('.sst-theme-toggle');
        if (!btn) return;

        var overlay = document.createElement('div');
        overlay.className = 'sst-theme-overlay';
        overlay.innerHTML = '<div class="sst-theme-overlay-mask"></div>';
        document.body.appendChild(overlay);
        var mask = overlay.querySelector('.sst-theme-overlay-mask');

        btn.addEventListener(
            'click',
            function (e) {
                e.preventDefault();
                e.stopPropagation();
                var rect = btn.getBoundingClientRect();
                var cx = rect.left + rect.width / 2;
                var cy = rect.top + rect.height / 2;
                var isDark = document.documentElement.getAttribute('data-theme') === 'dark';
                mask.style.width = '1px';
                mask.style.height = '1px';
                mask.style.left = cx - 0.5 + 'px';
                mask.style.top = cy - 0.5 + 'px';
                mask.style.background = isDark ? '#f0f4f8' : '#202020';
                overlay.classList.remove('expanding');
                overlay.offsetHeight;
                runMotionEnter(mask, {
                    priority: 10,
                    duration: 240,
                    from: { opacity: '0.15', transform: 'scale(0.7)' },
                    to: { opacity: '1', transform: 'scale(1)' },
                });
                overlay.classList.add('expanding');

                setTimeout(function () {
                    var theme = isDark ? 'light' : 'dark';
                    document.documentElement.setAttribute('data-theme', theme);
                    try {
                        localStorage.setItem('sst-theme', theme);
                    } catch (x) {}
                    btn.innerHTML =
                        theme === 'dark'
                            ? '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>'
                            : '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="5"/><path d="M12 1v2M12 21v2M4.22 4.22l1.42 1.42M18.36 18.36l1.42 1.42M1 12h2M21 12h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"/></svg>';
                    btn.setAttribute('aria-label', theme === 'dark' ? 'Switch to light theme' : 'Switch to dark theme');
                    mask.style.width = '400vmax';
                    mask.style.height = '400vmax';
                    mask.style.left = 'calc(' + cx + 'px - 200vmax)';
                    mask.style.top = 'calc(' + cy + 'px - 200vmax)';
                    overlay.classList.remove('expanding');
                    setTimeout(function () {
                        overlay.style.visibility = 'hidden';
                    }, 50);
                    setTimeout(function () {
                        overlay.style.visibility = '';
                    }, 400);
                }, 350);
            },
            true
        );
    }

    // ── Init (after app.js has run) ─────────────────────────────────
    function run() {
        initMagnetic();
        initDirectionAware();
        setTimeout(initThemeTransition, 100);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', run);
    } else {
        run();
    }
})();
