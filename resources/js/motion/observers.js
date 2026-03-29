let sharedObserver = null;
const callbacks = new Map();

function getSharedObserver() {
    if (sharedObserver) {
        return sharedObserver;
    }

    sharedObserver = new IntersectionObserver(
        (entries) => {
            entries.forEach((entry) => {
                const cb = callbacks.get(entry.target);
                if (cb) {
                    cb(entry, sharedObserver);
                }
            });
        },
        { threshold: 0.12 }
    );

    return sharedObserver;
}

export function observeWithSharedObserver(elements, onIntersect) {
    const observer = getSharedObserver();
    const nodes = Array.from(elements || []);

    nodes.forEach((node) => {
        callbacks.set(node, onIntersect);
        observer.observe(node);
    });

    return () => {
        nodes.forEach((node) => {
            observer.unobserve(node);
            callbacks.delete(node);
        });
    };
}
