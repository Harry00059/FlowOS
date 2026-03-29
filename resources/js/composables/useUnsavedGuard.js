import { onBeforeUnmount, onMounted } from 'vue';
import { router } from '@inertiajs/vue3';

/** @param {() => boolean} isDirty */
export function useUnsavedGuard(isDirty) {
    function onBeforeUnload(e) {
        if (isDirty()) {
            e.preventDefault();
            e.returnValue = '';
        }
    }

    let offRouter = () => {};

    onMounted(() => {
        window.addEventListener('beforeunload', onBeforeUnload);
        offRouter = router.on('before', (event) => {
            if (isDirty() && !window.confirm('Discard unsaved changes?')) {
                return false;
            }
        });
    });

    onBeforeUnmount(() => {
        window.removeEventListener('beforeunload', onBeforeUnload);
        offRouter();
    });
}
