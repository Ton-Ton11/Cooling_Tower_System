import '../css/index.css';
import '../css/app.css';
import './bootstrap';

import { createInertiaApp, router } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';

const appName = import.meta.env.VITE_APP_NAME || '';

if (typeof window !== 'undefined') {
    let lastPathname = window.location.pathname;

    // Force a live server check on browser Back/Forward route transitions
    // so cached Inertia history states cannot flash or bypass authentication.
    window.addEventListener(
        'popstate',
        (event) => {
            if (window.location.pathname !== lastPathname) {
                event.stopImmediatePropagation();
                window.location.reload();
            }
        },
        true,
    );

    // Guard against browser bfcache restoration after logout or back navigation.
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            window.location.reload();
        }
    });

    router.on('navigate', (event) => {
        lastPathname = window.location.pathname;
        const csrfToken = event?.detail?.page?.props?.csrf_token;
        if (csrfToken) {
            const meta = document.querySelector('meta[name="csrf-token"]');
            if (meta) {
                meta.setAttribute('content', csrfToken);
            }
        }
    });
}

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.jsx`,
            import.meta.glob('./Pages/**/*.jsx'),
        ),
    setup({ el, App, props }) {
        const root = createRoot(el);

        root.render(<App {...props} />);
    },
    progress: {
        color: '#2563EB',
    },
});
