import { createInertiaApp } from '@inertiajs/vue3';
import type { DefineComponent } from 'vue';
import { createApp, h } from 'vue';
import '../css/app.css';
import AdminLayout from './AdminLayout.vue';
import AppLayout from './AppLayout.vue';
import './bootstrap';
import { useHolidaySeasonClock } from './utils/holidaySeason';

createInertiaApp({
    resolve: (name) => {
        const pages = import.meta.glob<DefineComponent>('./Pages/**/*.vue', { eager: true });
        let page = pages[`./Pages/${name}.vue`];
        page.default.layout = page.default.layout || (name.startsWith('Admin/') ? AdminLayout : AppLayout);
        return page;
    },
    setup({ el, App, props, plugin }) {
        createApp({
            setup() {
                useHolidaySeasonClock();
                return () => h(App, props);
            },
        })
            .use(plugin)
            .mount(el);
    },
    progress: {
        delay: 10,
        color: '#7e22ce',
        showSpinner: true,
    },
});
