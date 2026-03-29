import { observeWithSharedObserver } from './observers';

export function prefersReducedMotion() {
    if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
        return false;
    }

    return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

export function isMotionDebugEnabled() {
    return typeof window !== 'undefined' && window.__FLOWOS_DEBUG_ANIMATIONS__ === true;
}

export function logMotionDebug(...args) {
    if (!isMotionDebugEnabled()) {
        return;
    }
    // eslint-disable-next-line no-console
    console.debug('[flowos-motion]', ...args);
}

export function addManagedWindowListener(event, handler, options) {
    window.addEventListener(event, handler, options);
    logMotionDebug('listener:add', event);

    return () => {
        window.removeEventListener(event, handler, options);
        logMotionDebug('listener:remove', event);
    };
}

export function revealClassByViewport(selector = '.sst-reveal,.sst-reveal-left,.sst-reveal-scale') {
    if (prefersReducedMotion() || typeof window === 'undefined') {
        return () => {};
    }

    const nodes = Array.from(document.querySelectorAll(selector));
    if (!nodes.length) {
        return () => {};
    }

    nodes.forEach((node) => {
        node.setAttribute('data-motion', 'managed');
        node.setAttribute('data-state', 'entering');
    });

    return observeWithSharedObserver(nodes, (entry, observer) => {
        if (!entry.isIntersecting) {
            return;
        }
        entry.target.classList.add('revealed', 'is-visible');
        entry.target.setAttribute('data-state', 'visible');
        observer.unobserve(entry.target);
        logMotionDebug('reveal:visible', entry.target);
    });
}
