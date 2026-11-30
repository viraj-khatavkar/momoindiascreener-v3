<template>
    <div class="mx-auto max-w-6xl text-slate-900">
        <Head title="Backtest methodology" />

        <header class="grid items-center gap-7 border-b border-slate-200 pb-8 lg:grid-cols-[1.25fr_1fr] lg:gap-14 lg:pb-10">
            <div>
                <h1 class="text-4xl font-semibold tracking-tight text-slate-950 sm:text-5xl">Backtest methodology</h1>
                <p class="mt-4 max-w-xl text-base leading-7 text-slate-600">
                    Follow a stock from its ranking signal to the trade log, and see how daily portfolio values become the returns and risk figures in
                    your results.
                </p>
                <label for="methodology-search" class="sr-only">Search formulas and trading rules</label>
                <div class="relative mt-6 max-w-lg">
                    <MagnifyingGlassIcon aria-hidden="true" class="pointer-events-none absolute top-3.5 left-4 size-5 text-slate-500" />
                    <input
                        id="methodology-search"
                        v-model="query"
                        type="search"
                        placeholder="Search formulas and trading rules"
                        class="h-12 w-full rounded-lg border border-slate-300 bg-white pr-11 pl-12 text-base text-slate-900 placeholder:text-slate-500 focus:border-purple-600 focus:ring-1 focus:ring-purple-600 focus:outline-none [&::-webkit-search-cancel-button]:hidden"
                    />
                    <button
                        v-if="query"
                        type="button"
                        aria-label="Clear search"
                        class="absolute inset-y-0 right-0 grid w-11 cursor-pointer place-items-center rounded-lg text-slate-500 hover:text-purple-700 focus-visible:outline-2 focus-visible:outline-purple-600"
                        @click="clearSearch"
                    >
                        <XMarkIcon class="size-5" aria-hidden="true" />
                    </button>
                </div>
            </div>

            <div class="min-w-0 rounded-2xl border border-purple-200 bg-purple-50/65 p-5 sm:p-6">
                <h2 class="flex items-center gap-2 text-base font-semibold text-purple-950">
                    <CalendarDaysIcon class="size-5 text-purple-700" aria-hidden="true" />
                    A Thursday rebalance
                </h2>
                <fieldset class="mt-3">
                    <legend class="sr-only">Execution timing for this example</legend>
                    <div class="inline-flex max-w-full rounded-lg border border-purple-200 bg-white p-1">
                        <label v-for="option in timingOptions" :key="option.value" class="cursor-pointer">
                            <input v-model="timing" type="radio" name="example-timing" :value="option.value" class="peer sr-only" />
                            <span
                                class="block rounded-md px-2.5 py-1.5 text-sm font-medium text-slate-600 peer-checked:bg-purple-800 peer-checked:text-white peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-purple-700 sm:px-3"
                                >{{ option.label }}</span
                            >
                        </label>
                    </div>
                </fieldset>
                <p class="mt-3 min-h-12 text-sm leading-6 text-slate-700" aria-live="polite">
                    <template v-if="timing === 'next'"
                        >Friday is a market holiday. Thursday’s closing signal fills at <strong>Monday’s close</strong>, assuming that is the next
                        trading session.</template
                    >
                    <template v-else
                        >The engine reads Thursday’s closing signal and fills the trade at <strong>Thursday’s close</strong>. Friday’s holiday comes
                        after the trade.</template
                    >
                </p>
            </div>
        </header>

        <div class="mt-6 grid items-start gap-6 lg:mt-9 lg:grid-cols-[13rem_minmax(0,1fr)] lg:gap-12">
            <aside class="hidden lg:sticky lg:top-24 lg:block">
                <h2 class="text-sm font-semibold text-slate-900">On this page</h2>
                <nav aria-label="Methodology topics" class="mt-3 flex flex-col border-l border-slate-200">
                    <a
                        v-for="section in visibleSections"
                        :key="section.id"
                        :href="'#' + section.id"
                        :aria-current="activeTopic === section.id ? 'location' : undefined"
                        :class="
                            activeTopic === section.id
                                ? 'border-purple-700 bg-purple-50 font-semibold text-purple-800'
                                : 'border-transparent text-slate-600 hover:border-purple-300 hover:text-purple-800'
                        "
                        class="-ml-px rounded-r-md border-l-2 px-3 py-2 text-sm leading-5 focus-visible:outline-2 focus-visible:outline-purple-600"
                        >{{ section.title }}</a
                    >
                </nav>
            </aside>

            <div class="min-w-0">
                <details v-if="visibleSections.length" ref="mobileTopics" class="mb-5 rounded-lg border border-slate-200 bg-white lg:hidden">
                    <summary
                        class="cursor-pointer rounded-lg px-4 py-3 text-sm font-semibold focus-visible:outline-2 focus-visible:outline-purple-700"
                    >
                        On this page
                    </summary>
                    <nav aria-label="Methodology topics" class="grid gap-1 border-t border-slate-200 p-2 sm:grid-cols-2">
                        <a
                            v-for="section in visibleSections"
                            :key="section.id"
                            :href="'#' + section.id"
                            class="rounded-md px-3 py-2 text-sm text-purple-800 hover:bg-purple-50 focus-visible:outline-2 focus-visible:outline-purple-600"
                            @click="closeMobileTopics"
                            >{{ section.title }}</a
                        >
                    </nav>
                </details>

                <div class="mb-5 flex flex-wrap items-center justify-between gap-2 text-sm">
                    <p role="status" class="text-slate-600">
                        {{ searchTerms.length ? resultLabel : `${visibleIds.length} entries in ${sections.length} topics` }}
                    </p>
                    <button
                        v-if="visibleSections.length"
                        type="button"
                        class="cursor-pointer rounded-sm font-semibold text-purple-700 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-purple-600"
                        @click="toggleAll"
                    >
                        {{ allOpen ? 'Collapse all' : 'Expand all' }}
                    </button>
                </div>
                <div v-if="!visibleSections.length" class="rounded-xl border border-slate-200 bg-slate-50 p-6">
                    <p class="text-slate-700">Try a term such as “CAGR”, “holiday” or “charges”.</p>
                    <button
                        type="button"
                        class="mt-3 cursor-pointer rounded-sm text-sm font-semibold text-purple-700 hover:underline focus-visible:outline-2 focus-visible:outline-purple-600"
                        @click="clearSearch"
                    >
                        Show all topics
                    </button>
                </div>

                <section
                    v-for="section in visibleSections"
                    :id="section.id"
                    :key="section.id"
                    :aria-labelledby="'title-' + section.id"
                    class="mb-9 scroll-mt-32 sm:scroll-mt-24"
                >
                    <h2 :id="'title-' + section.id" class="mb-3 text-xl font-semibold tracking-tight text-slate-950 sm:text-2xl">
                        {{ section.title }}
                    </h2>
                    <div class="divide-y divide-slate-200 overflow-hidden rounded-xl border border-slate-200 bg-white">
                        <article v-for="entry in section.entries" :id="entry.id" :key="entry.id" class="scroll-mt-32 sm:scroll-mt-24">
                            <h3>
                                <button
                                    type="button"
                                    :aria-expanded="openEntries.has(entry.id)"
                                    :aria-controls="'body-' + entry.id"
                                    class="flex w-full cursor-pointer items-center justify-between gap-4 px-4 py-3.5 text-left text-base font-semibold text-slate-800 hover:bg-slate-50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-purple-700 sm:px-5"
                                    @click="toggleEntry(entry.id)"
                                >
                                    {{ entry.title }}
                                    <ChevronDownIcon
                                        aria-hidden="true"
                                        class="size-4 shrink-0 text-slate-500"
                                        :class="{ 'rotate-180': openEntries.has(entry.id) }"
                                    />
                                </button>
                            </h3>
                            <div v-show="openEntries.has(entry.id)" :id="'body-' + entry.id" class="space-y-3 px-4 pb-5 sm:px-5">
                                <p class="max-w-prose text-sm leading-6 text-slate-700">{{ entry.description }}</p>
                                <pre
                                    v-if="entry.formula"
                                    class="rounded-md border-l-2 border-purple-400 bg-slate-50 px-3 py-2.5 font-mono text-xs leading-6 break-words whitespace-pre-wrap text-slate-800 sm:text-sm"
                                ><code>{{ entry.formula }}</code></pre>
                                <p class="max-w-prose text-sm leading-6 text-slate-600">
                                    <strong class="block font-semibold text-slate-800">Worked example</strong>
                                    {{ entry.example }}
                                </p>
                                <a
                                    :href="'#' + entry.id"
                                    :aria-label="'Link to ' + entry.title"
                                    class="inline-flex items-center gap-1.5 rounded-sm text-xs font-semibold text-purple-700 hover:underline focus-visible:outline-2 focus-visible:outline-purple-700"
                                >
                                    <LinkIcon class="size-3.5" aria-hidden="true" /> Link to this entry
                                </a>
                            </div>
                        </article>
                    </div>
                </section>
            </div>
        </div>
    </div>
</template>

<script setup lang="ts">
import { CalendarDaysIcon, ChevronDownIcon, LinkIcon, MagnifyingGlassIcon, XMarkIcon } from '@heroicons/vue/24/outline';
import { Head } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';

interface Entry {
    id: string;
    title: string;
    description: string;
    formula?: string;
    example: string;
}

interface Section {
    id: string;
    title: string;
    entries: Entry[];
}

const props = defineProps<{ sections: Section[] }>();
const timingOptions = [
    { value: 'same', label: 'Same day' },
    { value: 'next', label: 'Next trading day' },
] as const;
const timing = ref<'same' | 'next'>('next');
const query = ref('');
const mobileTopics = ref<HTMLDetailsElement | null>(null);
const searchTerms = computed(() => query.value.trim().toLowerCase().split(/\s+/).filter(Boolean));
const visibleSections = computed(() => {
    if (!searchTerms.value.length) return props.sections;
    return props.sections
        .map((section) => ({
            ...section,
            entries: section.entries.filter((entry) => {
                const text = [section.title, entry.title, entry.description, entry.formula, entry.example].join(' ').toLowerCase();
                return searchTerms.value.every((term) => text.includes(term));
            }),
        }))
        .filter((section) => section.entries.length);
});
const visibleIds = computed(() => visibleSections.value.flatMap((section) => section.entries.map((entry) => entry.id)));
const resultLabel = computed(() => `${visibleIds.value.length} matching ${visibleIds.value.length === 1 ? 'entry' : 'entries'}`);
const firstEntries = () => new Set(props.sections.map((section) => section.entries[0].id));
const openEntries = ref(firstEntries());
const allOpen = computed(() => visibleIds.value.length > 0 && visibleIds.value.every((id) => openEntries.value.has(id)));
const activeTopic = ref(props.sections[0]?.id);

function toggleEntry(id: string) {
    if (openEntries.value.has(id)) openEntries.value.delete(id);
    else openEntries.value.add(id);
}

function toggleAll() {
    openEntries.value = allOpen.value ? new Set() : new Set(visibleIds.value);
}

function clearSearch() {
    query.value = '';
    document.getElementById('methodology-search')?.focus();
}

function closeMobileTopics() {
    if (mobileTopics.value) mobileTopics.value.open = false;
}

let frame = 0;
function updateTopic() {
    let current = visibleSections.value[0]?.id;
    for (const section of visibleSections.value) {
        const top = document.getElementById(section.id)?.getBoundingClientRect().top;
        if (top === undefined || top > 112) break;
        current = section.id;
    }
    activeTopic.value = current;
    frame = 0;
}

function onScroll() {
    if (!frame) frame = requestAnimationFrame(updateTopic);
}

async function revealHash() {
    const id = window.location.hash.slice(1);
    if (!id) return;
    if (visibleIds.value.includes(id)) {
        openEntries.value.add(id);
        await nextTick();
    }
    document.getElementById(id)?.scrollIntoView();
}

watch(
    query,
    () => {
        openEntries.value = searchTerms.value.length ? new Set(visibleIds.value) : firstEntries();
        onScroll();
    },
    { flush: 'post' },
);

onMounted(() => {
    revealHash();
    updateTopic();
    window.addEventListener('scroll', onScroll, { passive: true });
    window.addEventListener('hashchange', revealHash);
});
onUnmounted(() => {
    window.removeEventListener('scroll', onScroll);
    window.removeEventListener('hashchange', revealHash);
    cancelAnimationFrame(frame);
});
</script>
