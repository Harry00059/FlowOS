const prefersReducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

function enter(el, opts = {}) {
    if (!el || prefersReducedMotion()) {
        return;
    }

    const keyframes = [
        { opacity: 0, transform: 'translateY(10px) scale(0.99)' },
        { opacity: 1, transform: 'translateY(0) scale(1)' },
    ];

    el.animate(keyframes, {
        duration: opts.duration || 220,
        easing: opts.easing || 'cubic-bezier(0.22, 1, 0.36, 1)',
        fill: 'both',
    });
}

export const motion = {
    enter,
};
