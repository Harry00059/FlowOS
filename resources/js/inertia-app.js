import '../css/app.css';
import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';

const pages = import.meta.glob('./Pages/**/*.vue', { eager: true });

createInertiaApp({
    title: (title) => (title ? `${title} · SST Ventures OS` : 'SST Ventures OS'),
    resolve: (name) => {
        const path = `./Pages/${name}.vue`;
        const mod = pages[path];
        if (!mod?.default) {
            throw new Error(`Unknown Inertia page: ${name} (missing ${path})`);
        }

        return mod.default;
    },
    setup({ el, App, props, plugin }) {
        const app = createApp({ render: () => h(App, props) });
        app.use(plugin);
        app.mount(el);
    },
    progress: {
        color: '#63adf2',
        showSpinner: true,
    },
});
