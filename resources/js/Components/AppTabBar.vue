<script setup>
// Bottom tab bar inside the TIAMO app, same as on the website; only "Bestellen" lives here.
import { t } from '@/lib/i18n';
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();

// heroicons outline, same paths as the website's Icon.vue
const ICONS = {
    start: 'M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12Z',
    order: 'M15.75 10.5V6a3.75 3.75 0 1 0-7.5 0v4.5m11.356-1.993 1.263 12c.07.665-.45 1.243-1.119 1.243H4.25a1.125 1.125 0 0 1-1.12-1.243l1.264-12A1.125 1.125 0 0 1 5.513 7.5h12.974c.576 0 1.059.435 1.119 1.007Z',
    events: 'M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5',
    news: 'M8.25 6.75h12M8.25 12h12m-12 5.25h12M3.75 6.75h.007v.008H3.75V6.75Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0ZM3.75 12h.007v.008H3.75V12Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm-.375 5.25h.007v.008H3.75v-.008Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z',
    magazin: 'M12 6.042A8.967 8.967 0 0 0 6 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 0 1 6 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 0 1 6-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0 0 18 18a8.967 8.967 0 0 0-6 2.292m0-14.25v14.25',
};

// website paths per locale (magazine slug differs)
const tabs = computed(() => {
    const locale = page.props.locale === 'en' ? 'en' : 'de';
    const website = page.props.brand.website;
    return [
        { key: 'start', label: t('Start'), href: `${website}/${locale}` },
        { key: 'order', label: t('Bestellen'), href: '/', active: true },
        { key: 'events', label: t('Termine'), href: `${website}/${locale}/events` },
        { key: 'news', label: 'News', href: `${website}/${locale}/news` },
        { key: 'magazin', label: t('Magazin'), href: `${website}/${locale}/${locale === 'en' ? 'magazine' : 'magazin'}` },
    ];
});
</script>

<template>
    <nav class="fixed inset-x-0 bottom-0 z-[15] border-t border-carbone/10 bg-crema/95 pb-[env(safe-area-inset-bottom)] backdrop-blur" :aria-label="t('App-Navigation')">
        <ul class="mx-auto grid h-16 max-w-xl grid-cols-5">
            <li v-for="tab in tabs" :key="tab.key">
                <a
                    :href="tab.href"
                    class="flex h-full flex-col items-center justify-center gap-1 text-[11px] font-semibold"
                    :class="tab.active ? 'text-rosso' : 'text-carbone/60'"
                    :aria-current="tab.active ? 'page' : undefined"
                >
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path :d="ICONS[tab.key]" />
                    </svg>
                    {{ tab.label }}
                </a>
            </li>
        </ul>
    </nav>
</template>
