import '../css/app.css';
import './ui/density.js';
import { createInertiaApp } from '@inertiajs/vue3';

createInertiaApp({
    pages: './Pages',
    title: (title) => (title ? `${title} · SST Ventures OS` : 'SST Ventures OS'),
    progress: {
        color: '#63adf2',
        showSpinner: true,
    },
});
