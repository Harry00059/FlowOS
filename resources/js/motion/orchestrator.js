import { isMotionDebugEnabled, logMotionDebug, prefersReducedMotion } from './utilities';

const VALID_STATES = new Set(['idle', 'entering', 'visible', 'leaving']);
const DEFAULT_DURATION = 260;
const activeAnimations = new WeakMap();

function ensureElement(el) {
    if (!(el instanceof Element)) {
        throw new Error('motion: expected a DOM Element');
    }
}

function currentState(el) {
    const state = el.getAttribute('data-state') || 'idle';
    return VALID_STATES.has(state) ? state : 'idle';
}

function setState(el, state) {
    if (!VALID_STATES.has(state)) {
        return;
    }
    el.setAttribute('data-state', state);
}

function cancelActive(el) {
    const active = activeAnimations.get(el);
    if (active) {
        active.cancelled = true;
        clearTimeout(active.timer);
        activeAnimations.delete(el);
    }
}

function applyDebugOverlay(el, label, duration) {
    if (!isMotionDebugEnabled()) {
        return;
    }
    el.classList.add('motion-debug-target');
    el.setAttribute('data-motion-debug', `${label} ${duration}ms`);
    logMotionDebug('overlay', label, el);
}

function clearDebugOverlay(el) {
    if (!isMotionDebugEnabled()) {
        return;
    }
    el.removeAttribute('data-motion-debug');
    el.classList.remove('motion-debug-target');
}

function runPreset(el, preset, phase) {
    el.classList.remove('motion-fade-in', 'motion-slide-up', 'motion-scale-in');
    el.classList.add(`motion-${preset}`);
    el.classList.remove('is-entering', 'is-visible', 'is-leaving');
    el.classList.add(`is-${phase}`);
}

function schedule(el, { duration = DEFAULT_DURATION, delay = 0, signal, label }, onStart, onDone) {
    cancelActive(el);
    const task = { cancelled: false, timer: null };
    activeAnimations.set(el, task);

    const totalDelay = Math.max(0, delay);
    task.timer = window.setTimeout(() => {
        if (task.cancelled || signal?.aborted) {
            return;
        }
        onStart();
        task.timer = window.setTimeout(() => {
            if (task.cancelled || signal?.aborted) {
                return;
            }
            onDone();
            activeAnimations.delete(el);
            clearDebugOverlay(el);
            logMotionDebug('done', label, el);
        }, Math.max(1, duration));
    }, totalDelay);

    return () => {
        task.cancelled = true;
        clearTimeout(task.timer);
        activeAnimations.delete(el);
        clearDebugOverlay(el);
    };
}

function transitionGuard(el, targetState) {
    const state = currentState(el);
    if (state === targetState) {
        logMotionDebug('guard:skip', state, el);
        return false;
    }
    return true;
}

export const motion = {
    enter(el, opts = {}) {
        ensureElement(el);
        if (!transitionGuard(el, 'entering')) {
            return () => {};
        }
        if (prefersReducedMotion()) {
            setState(el, 'visible');
            el.classList.remove('is-entering', 'is-leaving');
            el.classList.add('is-visible');
            return () => {};
        }

        const preset = opts.preset || 'fade-in';
        const duration = Number(opts.duration ?? DEFAULT_DURATION);
        const delay = Number(opts.delay ?? 0);
        applyDebugOverlay(el, `enter:${preset}`, duration);
        logMotionDebug('start', 'enter', preset, { duration, delay });

        return schedule(
            el,
            { duration, delay, signal: opts.signal, label: `enter:${preset}` },
            () => {
                setState(el, 'entering');
                runPreset(el, preset, 'entering');
            },
            () => {
                setState(el, 'visible');
                el.classList.remove('is-entering');
                el.classList.add('is-visible');
            }
        );
    },

    leave(el, opts = {}) {
        ensureElement(el);
        if (!transitionGuard(el, 'leaving')) {
            return () => {};
        }
        if (prefersReducedMotion()) {
            setState(el, 'idle');
            el.classList.remove('is-entering', 'is-visible', 'is-leaving');
            el.classList.add('is-idle');
            return () => {};
        }

        const preset = opts.preset || 'fade-in';
        const duration = Number(opts.duration ?? DEFAULT_DURATION);
        const delay = Number(opts.delay ?? 0);
        applyDebugOverlay(el, `leave:${preset}`, duration);

        return schedule(
            el,
            { duration, delay, signal: opts.signal, label: `leave:${preset}` },
            () => {
                setState(el, 'leaving');
                runPreset(el, preset, 'leaving');
            },
            () => {
                setState(el, 'idle');
                el.classList.remove('is-leaving');
                el.classList.add('is-idle');
            }
        );
    },

    async sequence(steps = []) {
        for (const step of steps) {
            if (!step?.el) {
                continue;
            }
            await new Promise((resolve) => {
                const cancel = (step.type === 'leave' ? this.leave : this.enter)(step.el, step.options || {});
                const ms = Number(step.options?.duration ?? DEFAULT_DURATION) + Number(step.options?.delay ?? 0);
                window.setTimeout(() => {
                    cancel?.();
                    resolve();
                }, Math.max(1, ms));
            });
        }
    },

    fadeIn(el, options = {}) {
        return this.enter(el, { ...options, preset: 'fade-in' });
    },
    slideUp(el, options = {}) {
        return this.enter(el, { ...options, preset: 'slide-up' });
    },
    scaleIn(el, options = {}) {
        return this.enter(el, { ...options, preset: 'scale-in' });
    },

    routeChange(el) {
        if (!(el instanceof Element)) {
            return;
        }
        this.enter(el, { preset: 'slide-up', duration: 240 });
    },
};
