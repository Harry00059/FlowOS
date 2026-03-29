function prefersReducedMotion() {
    return typeof window !== 'undefined' && typeof window.matchMedia === 'function'
        ? window.matchMedia('(prefers-reduced-motion: reduce)').matches
        : false;
}

export const motionPresets = {
    chatMessageIn(el) {
        if (!el || prefersReducedMotion() || typeof el.animate !== 'function') {
            return;
        }
        el.animate(
            [
                { opacity: 0, transform: 'translateY(8px) scale(0.99)' },
                { opacity: 1, transform: 'translateY(0) scale(1)' },
            ],
            { duration: 180, easing: 'cubic-bezier(0.2, 0.8, 0.2, 1)' }
        );
    },
    subtleRetryPulse(el) {
        if (!el || prefersReducedMotion() || typeof el.animate !== 'function') {
            return;
        }
        el.animate(
            [
                { transform: 'scale(1)', opacity: 0.9 },
                { transform: 'scale(1.03)', opacity: 1 },
                { transform: 'scale(1)', opacity: 0.9 },
            ],
            { duration: 450, easing: 'ease-out' }
        );
    },
};
