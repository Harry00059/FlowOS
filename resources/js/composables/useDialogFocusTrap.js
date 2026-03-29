import { onBeforeUnmount, watch } from 'vue';

const FOCUSABLE =
    'a[href], button:not([disabled]), textarea:not([disabled]), input:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])';

/**
 * Lightweight focus trap for a dialog/panel. When active, keeps Tab cycling inside the container.
 * @param {import('vue').Ref<HTMLElement | null>} containerRef
 * @param {import('vue').Ref<boolean> | import('vue').ComputedRef<boolean>} active
 */
export function useDialogFocusTrap(containerRef, active) {
    let previousActive = null;

    function focusables() {
        const root = containerRef.value;
        if (!root) {
            return [];
        }
        return [...root.querySelectorAll(FOCUSABLE)].filter((el) => el.offsetParent !== null || el === document.activeElement);
    }

    function onKeydown(e) {
        if (e.key !== 'Tab' || !containerRef.value) {
            return;
        }
        const els = focusables();
        if (els.length === 0) {
            return;
        }
        const first = els[0];
        const last = els[els.length - 1];
        if (e.shiftKey) {
            if (document.activeElement === first) {
                e.preventDefault();
                last.focus();
            }
        } else if (document.activeElement === last) {
            e.preventDefault();
            first.focus();
        }
    }

    let removeListener = () => {};

    watch(
        active,
        (is) => {
            removeListener();
            removeListener = () => {};
            if (is) {
                previousActive = document.activeElement;
                document.addEventListener('keydown', onKeydown, true);
                removeListener = () => document.removeEventListener('keydown', onKeydown, true);
                requestAnimationFrame(() => {
                    const els = focusables();
                    (els[0] || containerRef.value)?.focus?.();
                });
            } else {
                const prev = previousActive;
                previousActive = null;
                if (prev && typeof prev.focus === 'function') {
                    try {
                        prev.focus();
                    } catch {
                        //
                    }
                }
            }
        },
        { flush: 'post' },
    );

    onBeforeUnmount(() => {
        removeListener();
    });
}
