/**
 * FlowOS Motion Engine (loaded by `Auth/Login.vue` alongside preloader + animations).
 * In-app motion for Inertia lives in `resources/js/motion/` — do not duplicate logic there.
 *
 * Capabilities:
 * 1) Priority-based conflict resolver      -> motion.enter(el, { priority: 10 })
 * 2) Layout transition awareness (FLIP)    -> motion.layout(el, mutate)
 * 3) Motion + data coupling layer          -> motion.bind(source, map)
 * 4) Performance budgeting                 -> queue/duration guards
 * 5) Plugin system                         -> motion.use(plugin)
 */
(function () {
    'use strict';

    if (typeof window === 'undefined' || window.motion) return;

    var defaults = {
        maxSimultaneous: 6,
        maxDuration: 900,
        minDuration: 60,
    };

    var state = {
        budget: {
            maxSimultaneous: defaults.maxSimultaneous,
            maxDuration: defaults.maxDuration,
            minDuration: defaults.minDuration,
        },
        active: 0,
        byElement: new WeakMap(),
        queue: [],
        plugins: [],
    };

    function clampDuration(ms) {
        var n = Number(ms);
        if (!isFinite(n) || n <= 0) n = 220;
        return Math.max(state.budget.minDuration, Math.min(state.budget.maxDuration, n));
    }

    function normalizePriority(priority) {
        var n = Number(priority);
        if (!isFinite(n)) return 0;
        return n;
    }

    function nextFrame(fn) {
        requestAnimationFrame(function () {
            requestAnimationFrame(fn);
        });
    }

    function cleanupEntry(entry) {
        if (!entry || entry.done) return;
        entry.done = true;
        if (entry.cancel) {
            try {
                entry.cancel();
            } catch (e) {
                // ignore
            }
        }
        state.active = Math.max(0, state.active - 1);
        pumpQueue();
    }

    function canRunNow() {
        return state.active < state.budget.maxSimultaneous;
    }

    function enqueue(task) {
        state.queue.push(task);
        state.queue.sort(function (a, b) {
            return b.priority - a.priority;
        });
        pumpQueue();
    }

    function pumpQueue() {
        while (canRunNow() && state.queue.length) {
            var task = state.queue.shift();
            task();
        }
    }

    function runWithBudget(el, priority, runner) {
        var p = normalizePriority(priority);
        var current = state.byElement.get(el);

        if (current && current.priority > p) {
            return Promise.resolve({ skipped: true, reason: 'higher-priority-active' });
        }

        if (current && current.priority <= p) {
            cleanupEntry(current);
        }

        return new Promise(function (resolve, reject) {
            var launch = function () {
                var entry = {
                    priority: p,
                    done: false,
                    cancel: null,
                };

                state.active += 1;
                state.byElement.set(el, entry);

                Promise.resolve()
                    .then(function () {
                        return runner(entry);
                    })
                    .then(function (val) {
                        cleanupEntry(entry);
                        resolve(val);
                    })
                    .catch(function (err) {
                        cleanupEntry(entry);
                        reject(err);
                    });
            };

            if (canRunNow()) {
                launch();
            } else {
                enqueue(function () {
                    launch();
                });
            }
        });
    }

    function callPlugins(hook, payload) {
        state.plugins.forEach(function (plugin) {
            if (plugin && typeof plugin[hook] === 'function') {
                try {
                    plugin[hook](payload, api);
                } catch (e) {
                    console.warn('[motion] plugin hook failed:', hook, e);
                }
            }
        });
    }

    function enter(el, opts) {
        opts = opts || {};
        if (!el) return Promise.resolve({ skipped: true, reason: 'missing-element' });

        var duration = clampDuration(opts.duration);
        var easing = opts.easing || 'cubic-bezier(0.22, 1, 0.36, 1)';
        var from = opts.from || { opacity: 0, transform: 'translateY(10px)' };
        var to = opts.to || { opacity: 1, transform: 'translateY(0)' };
        var priority = normalizePriority(opts.priority);

        return runWithBudget(el, priority, function (entry) {
            callPlugins('beforeEnter', { el: el, opts: opts });

            return new Promise(function (resolve) {
                var completed = false;
                var timer = null;

                function finish(skipped) {
                    if (completed) return;
                    completed = true;
                    if (timer) clearTimeout(timer);
                    el.removeEventListener('transitionend', onEnd);
                    el.style.transition = '';
                    callPlugins('afterEnter', { el: el, opts: opts, skipped: !!skipped });
                    resolve({ skipped: !!skipped });
                }

                function onEnd(e) {
                    if (e.target !== el) return;
                    finish(false);
                }

                entry.cancel = function () {
                    finish(true);
                };

                Object.keys(from).forEach(function (k) {
                    el.style[k] = from[k];
                });

                nextFrame(function () {
                    el.style.transition = 'all ' + duration + 'ms ' + easing;
                    el.addEventListener('transitionend', onEnd);
                    Object.keys(to).forEach(function (k) {
                        el.style[k] = to[k];
                    });
                    timer = setTimeout(function () {
                        finish(false);
                    }, duration + 34);
                });
            });
        });
    }

    function layout(el, mutate, opts) {
        opts = opts || {};
        if (!el || typeof mutate !== 'function') return Promise.resolve({ skipped: true, reason: 'invalid-layout-call' });

        var priority = normalizePriority(opts.priority);
        var duration = clampDuration(opts.duration || 280);
        var easing = opts.easing || 'cubic-bezier(0.2, 0, 0, 1)';

        return runWithBudget(el, priority, function (entry) {
            var first = el.getBoundingClientRect();
            mutate();
            var last = el.getBoundingClientRect();

            var dx = first.left - last.left;
            var dy = first.top - last.top;
            var sx = last.width ? first.width / last.width : 1;
            var sy = last.height ? first.height / last.height : 1;

            if (Math.abs(dx) < 0.5 && Math.abs(dy) < 0.5 && Math.abs(sx - 1) < 0.01 && Math.abs(sy - 1) < 0.01) {
                return Promise.resolve({ skipped: true, reason: 'no-layout-delta' });
            }

            callPlugins('beforeLayout', { el: el, opts: opts, first: first, last: last });

            return new Promise(function (resolve) {
                var done = false;
                var timer = null;

                function finish() {
                    if (done) return;
                    done = true;
                    if (timer) clearTimeout(timer);
                    el.removeEventListener('transitionend', onEnd);
                    el.style.transition = '';
                    el.style.transformOrigin = '';
                    callPlugins('afterLayout', { el: el, opts: opts });
                    resolve({ skipped: false });
                }

                function onEnd(e) {
                    if (e.target !== el) return;
                    finish();
                }

                entry.cancel = function () {
                    finish();
                };

                el.style.transformOrigin = 'top left';
                el.style.transition = 'none';
                el.style.transform = 'translate(' + dx + 'px, ' + dy + 'px) scale(' + sx + ', ' + sy + ')';

                nextFrame(function () {
                    el.style.transition = 'transform ' + duration + 'ms ' + easing;
                    el.addEventListener('transitionend', onEnd);
                    el.style.transform = 'translate(0, 0) scale(1, 1)';
                    timer = setTimeout(finish, duration + 34);
                });
            });
        });
    }

    function bind(source, map, opts) {
        opts = opts || {};
        var current = null;
        if (!map || typeof map !== 'object') return { update: function () {} };

        function resolveState() {
            if (typeof source === 'function') return source();
            if (source && typeof source === 'object' && 'value' in source) return source.value;
            return source;
        }

        function runState(next) {
            if (next === current) return;
            current = next;

            var action = map[next];
            if (typeof action === 'function') {
                action(next, api);
            }

            callPlugins('onState', { state: next, options: opts });
        }

        return {
            update: function (value) {
                runState(typeof value === 'undefined' ? resolveState() : value);
            },
            getState: function () {
                return current;
            },
        };
    }

    function configureBudget(partial) {
        partial = partial || {};
        if (typeof partial.maxSimultaneous === 'number') {
            state.budget.maxSimultaneous = Math.max(1, Math.floor(partial.maxSimultaneous));
        }
        if (typeof partial.maxDuration === 'number') {
            state.budget.maxDuration = Math.max(100, Math.floor(partial.maxDuration));
        }
        if (typeof partial.minDuration === 'number') {
            state.budget.minDuration = Math.max(0, Math.floor(partial.minDuration));
        }
        if (state.budget.minDuration > state.budget.maxDuration) {
            state.budget.minDuration = state.budget.maxDuration;
        }
        pumpQueue();
        return api.getBudget();
    }

    function use(plugin) {
        if (!plugin || state.plugins.indexOf(plugin) !== -1) return api;
        state.plugins.push(plugin);
        if (typeof plugin.install === 'function') {
            try {
                plugin.install(api);
            } catch (e) {
                console.warn('[motion] plugin install failed', e);
            }
        }
        return api;
    }

    var api = {
        enter: enter,
        layout: layout,
        bind: bind,
        use: use,
        configureBudget: configureBudget,
        getBudget: function () {
            return {
                maxSimultaneous: state.budget.maxSimultaneous,
                maxDuration: state.budget.maxDuration,
                minDuration: state.budget.minDuration,
                active: state.active,
                queued: state.queue.length,
            };
        },
    };

    window.motion = api;
})();
