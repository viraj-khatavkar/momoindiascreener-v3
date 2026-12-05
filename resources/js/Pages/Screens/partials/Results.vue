<template>
    <div v-if="visible" class="relative mt-6" :aria-busy="loading || undefined">
        <!-- Results Toolbar -->
        <div class="flex flex-wrap items-center gap-x-4 gap-y-3">
            <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-gray-600">
                <span>
                    <span class="font-semibold text-gray-900">
                        {{ displayedRows.length === results.length ? results.length : `${displayedRows.length} of ${results.length}` }}
                    </span>
                    {{ results.length === 1 ? 'stock' : 'stocks' }}
                </span>
                <template v-if="results.length > 0">
                    <span class="text-gray-300">·</span>
                    <span>as of {{ formatDate(results[0].date) }}</span>
                </template>
                <span class="text-gray-300">·</span>
                <span v-if="isMultiFactor">
                    Screen ranking: combined rank of
                    {{ factorColumns.map((factor) => screenFactorLabel(factor.key)).join(' + ') }}
                </span>
                <span v-else>
                    Screen ranking: {{ screenFactorLabel(screen.sort_by) }}
                    {{ screen.sort_direction === 'asc' ? '↑' : '↓' }}
                </span>
                <span
                    v-if="screen.apply_historical_date"
                    class="inline-flex items-center rounded-md bg-amber-50 px-2 py-1 text-xs font-medium text-amber-800 ring-1 ring-amber-600/20 ring-inset"
                >
                    Historical date
                </span>
                <button
                    v-if="clientSort"
                    type="button"
                    class="cursor-pointer font-semibold text-purple-600 hover:text-purple-500"
                    @click="clientSort = null"
                >
                    Reset custom sort
                </button>
            </div>

            <div class="flex w-full flex-wrap items-center gap-3 lg:ms-auto lg:w-auto">
                <div v-if="results.length > 0" class="relative w-full sm:w-auto">
                    <MagnifyingGlassIcon class="pointer-events-none absolute top-1/2 left-2.5 h-4 w-4 -translate-y-1/2 text-gray-400" />
                    <input
                        v-model="searchQuery"
                        type="search"
                        name="results_search"
                        aria-label="Find a stock by symbol or name"
                        placeholder="Find symbol or name"
                        class="h-11 w-full rounded-md bg-white py-2 pr-3 pl-8 text-base/6 text-gray-900 outline-1 -outline-offset-1 outline-gray-300 placeholder:text-gray-400 focus:outline-2 focus:-outline-offset-2 focus:outline-purple-600 sm:h-10 sm:w-56 sm:text-sm/6"
                    />
                </div>
                <button
                    v-if="displayedRows.length"
                    type="button"
                    :aria-pressed="mobileTableView"
                    class="inline-flex min-h-11 cursor-pointer items-center gap-1.5 rounded-md px-3 py-2 text-sm font-semibold ring-1 ring-inset focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-purple-600 md:hidden"
                    :class="
                        mobileTableView ? 'bg-purple-50 text-purple-700 ring-purple-300' : 'bg-white text-gray-900 ring-gray-300 hover:bg-gray-50'
                    "
                    @click="mobileTableView = !mobileTableView"
                >
                    <TableCellsIcon class="h-4 w-4" aria-hidden="true" />
                    Table view
                </button>
                <template v-if="showActions">
                    <button
                        v-if="availableColumns"
                        type="button"
                        :disabled="actionsDisabled"
                        class="inline-flex min-h-11 cursor-pointer items-center gap-1.5 rounded-md bg-white px-3 py-2 text-sm font-semibold text-gray-900 ring-1 ring-gray-300 ring-inset hover:bg-gray-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-purple-600 disabled:cursor-not-allowed disabled:opacity-50 sm:min-h-10"
                        @click="columnsPanelOpen = true"
                    >
                        <TableCellsIcon class="h-4 w-4 text-gray-400" />
                        Edit Columns
                    </button>
                    <a
                        :href="actionsDisabled ? undefined : `/screens/${screen.id}/csv`"
                        :aria-disabled="actionsDisabled || undefined"
                        :tabindex="actionsDisabled ? -1 : undefined"
                        :class="{ 'pointer-events-none opacity-50': actionsDisabled }"
                        target="_blank"
                        class="inline-flex min-h-11 items-center gap-1.5 rounded-md bg-white px-3 py-2 text-sm font-semibold text-gray-900 ring-1 ring-gray-300 ring-inset hover:bg-gray-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-purple-600 sm:min-h-10"
                    >
                        <ArrowDownTrayIcon class="h-4 w-4 text-gray-400" />
                        Export
                    </a>
                </template>
            </div>
        </div>

        <div class="mt-3 flex flex-wrap justify-between gap-2 text-xs text-gray-500">
            <p>
                Display order: <span class="font-medium text-gray-700">{{ displayOrder }}</span
                >. Screen ranks stay unchanged.
            </p>
            <p v-if="showActions">
                {{
                    actionsDisabled
                        ? 'Save or discard changes before you export or edit columns.'
                        : 'CSV includes all matches from the saved rules in screen rank order.'
                }}
            </p>
        </div>
        <div v-if="results.length" class="mt-4 grid gap-4 sm:grid-cols-2 md:hidden">
            <SelectInput v-model="mobileSortColumn" label="Sort results by" name="results_sort" :options="sortOptions" show-selected-label />
            <SelectInput
                v-model="mobileSortDirection"
                label="Display direction"
                name="results_direction"
                :options="directionOptions"
                :disabled="!clientSort"
            />
        </div>

        <WarningAlert v-for="warning in valuationFilterWarnings" :key="warning" class="mt-4">
            {{ warning }}
        </WarningAlert>

        <!-- No results at all -->
        <div v-if="results.length === 0" class="mt-4 rounded-lg border border-dashed border-gray-300 px-6 py-16 text-center">
            <EmptyScreenFunnel />
            <p class="mt-3 text-sm font-semibold text-gray-900">No stocks matched your filters</p>
            <p class="mt-1 text-sm text-gray-500">
                {{
                    showActions
                        ? 'Open Rules to review the filters, then select Save and Apply.'
                        : 'Open Rules to review this example, or try another example screen.'
                }}
            </p>
        </div>

        <!-- Search matched nothing -->
        <div v-else-if="displayedRows.length === 0" class="mt-4 rounded-lg border border-dashed border-gray-300 px-6 py-16 text-center">
            <MagnifyingGlassIcon class="mx-auto h-10 w-10 text-gray-400" />
            <p class="mt-3 text-sm font-semibold text-gray-900">No stocks match “{{ searchQuery }}”</p>
            <button type="button" class="mt-1 cursor-pointer text-sm font-semibold text-purple-600 hover:text-purple-500" @click="searchQuery = ''">
                Clear search
            </button>
        </div>

        <template v-else>
            <div class="mt-4 md:block" :class="{ hidden: !mobileTableView }">
                <div class="max-h-[calc(100dvh-8rem)] overflow-auto rounded-lg border border-gray-300">
                    <table aria-label="Screen results" class="min-w-full border-separate border-spacing-0">
                        <thead>
                            <tr>
                                <th
                                    scope="col"
                                    class="sticky top-0 z-20 w-20 min-w-20 border-b border-gray-300 bg-gray-50 px-3 py-3 text-left text-sm font-semibold text-gray-900 md:left-0 md:z-30"
                                >
                                    <button
                                        type="button"
                                        class="cursor-pointer"
                                        title="Screen rank — click to restore screen order"
                                        @click="clientSort = null"
                                    >
                                        Screen Rank
                                    </button>
                                </th>
                                <th
                                    scope="col"
                                    class="sticky top-0 z-20 border-b border-gray-300 bg-gray-50 px-3 py-3 text-left text-sm font-semibold text-gray-900"
                                    :aria-sort="ariaSort('name')"
                                >
                                    <SortHeaderButton :direction="sortDirectionFor('name')" @toggle="toggleSort('name')">Name</SortHeaderButton>
                                </th>
                                <th
                                    scope="col"
                                    class="sticky top-0 z-20 border-r border-b border-gray-300 bg-gray-50 px-3 py-3 text-left text-sm font-semibold text-gray-900 md:left-20 md:z-30"
                                    :aria-sort="ariaSort('symbol')"
                                >
                                    <SortHeaderButton :direction="sortDirectionFor('symbol')" @toggle="toggleSort('symbol')">Symbol</SortHeaderButton>
                                </th>
                                <th
                                    v-for="factor in factorColumns"
                                    :key="factor.rankKey"
                                    scope="col"
                                    class="sticky top-0 z-20 border-b border-gray-300 bg-gray-50 px-3 py-3 text-right text-sm font-semibold whitespace-nowrap text-gray-900"
                                    :aria-sort="ariaSort(factor.key)"
                                >
                                    <SortHeaderButton align="right" :direction="sortDirectionFor(factor.key)" @toggle="toggleSort(factor.key)">
                                        {{ screenFactorLabel(factor.key) }}
                                        <span class="font-normal text-gray-400">
                                            {{ factor.direction === 'asc' ? '↑' : '↓' }}
                                        </span>
                                    </SortHeaderButton>
                                </th>
                                <th
                                    v-for="column in visibleColumns"
                                    :key="column.name"
                                    scope="col"
                                    class="sticky top-0 z-20 border-b border-gray-300 bg-gray-50 px-3 py-3 text-sm font-semibold whitespace-nowrap text-gray-900"
                                    :class="screenColumnAlignClass(column.name)"
                                    :aria-sort="ariaSort(column.name)"
                                >
                                    <SortHeaderButton
                                        :align="isTextScreenColumn(column.name) ? 'left' : 'right'"
                                        :direction="sortDirectionFor(column.name)"
                                        @toggle="toggleSort(column.name)"
                                    >
                                        {{ column.display_name }}
                                    </SortHeaderButton>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <template v-for="row in displayedRows" :key="row.item.id">
                                <tr class="group hover:bg-gray-50">
                                    <td
                                        class="w-20 min-w-20 border-b border-gray-200 bg-white px-3 py-2.5 text-sm whitespace-nowrap text-gray-500 tabular-nums group-last:border-b-0 group-hover:bg-gray-50 md:sticky md:left-0 md:z-10"
                                    >
                                        <button
                                            type="button"
                                            :class="rankButtonClass"
                                            :aria-label="`Rank receipt for ${row.item.symbol}, screen rank ${row.screenRank}`"
                                            :aria-expanded="receiptId === row.item.id"
                                            :aria-controls="receiptId === row.item.id ? `rank-receipt-${row.item.id}` : undefined"
                                            @click="toggleReceipt(row.item.id)"
                                        >
                                            {{ row.screenRank }}
                                        </button>
                                    </td>
                                    <td class="border-b border-gray-200 px-3 py-2.5 text-sm group-last:border-b-0">
                                        <Link
                                            :href="`/instruments/${row.item.symbol}`"
                                            :title="row.item.name"
                                            class="inline-block max-w-64 truncate align-middle font-medium text-gray-900 hover:text-purple-600"
                                        >
                                            {{ row.item.name }}
                                        </Link>
                                    </td>
                                    <td
                                        class="border-r border-b border-gray-200 bg-white px-3 py-2.5 text-sm font-semibold whitespace-nowrap text-gray-900 group-last:border-b-0 group-hover:bg-gray-50 md:sticky md:left-20 md:z-10"
                                    >
                                        <Link :href="`/instruments/${row.item.symbol}`" class="hover:text-purple-600">
                                            {{ row.item.symbol }}
                                        </Link>
                                    </td>
                                    <td
                                        v-for="factor in factorColumns"
                                        :key="`${row.item.id}-${factor.rankKey}`"
                                        class="border-b border-gray-200 px-3 py-2.5 text-right text-sm whitespace-nowrap tabular-nums group-last:border-b-0"
                                        :class="screenCellClass(factor.key, row.item[factor.key])"
                                    >
                                        {{ formatScreenCellValue(factor.key, row.item[factor.key]) }}
                                        <span v-if="isMultiFactor && row.item[factor.rankKey] != null" class="ml-1 text-xs text-gray-400">
                                            #{{ row.item[factor.rankKey] }}
                                        </span>
                                    </td>
                                    <td
                                        v-for="column in visibleColumns"
                                        :key="`${row.item.id}-${column.name}`"
                                        class="border-b border-gray-200 px-3 py-2.5 text-sm whitespace-nowrap tabular-nums group-last:border-b-0"
                                        :class="[screenColumnAlignClass(column.name), screenCellClass(column.name, row.item[column.name])]"
                                    >
                                        {{ formatScreenCellValue(column.name, row.item[column.name]) }}
                                    </td>
                                </tr>
                                <tr v-if="receiptId === row.item.id" :id="`rank-receipt-${row.item.id}`">
                                    <td :colspan="3 + factorColumns.length + visibleColumns.length" class="border-b border-gray-200 py-2">
                                        <div class="sticky left-0 w-[min(24rem,85vw)] px-3">
                                            <RankReceipt :item="row.item" :factors="factorColumns" :rank="row.screenRank" :count="results.length" />
                                        </div>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Mobile View -->
            <div v-if="!mobileTableView" class="mt-4 md:hidden">
                <p class="mb-2 text-xs text-gray-500">Row values: {{ mobileValueLabel }}</p>
                <Disclosure v-for="row in displayedRows" :key="row.item.id" v-slot="{ open }" as="div" class="border-b border-gray-200">
                    <div class="flex items-center gap-1">
                        <button
                            type="button"
                            :class="rankButtonClass"
                            :aria-label="`Rank receipt for ${row.item.symbol}, screen rank ${row.screenRank}`"
                            :aria-expanded="receiptId === row.item.id"
                            :aria-controls="receiptId === row.item.id ? `mobile-rank-receipt-${row.item.id}` : undefined"
                            @click="toggleReceipt(row.item.id)"
                        >
                            {{ row.screenRank }}
                        </button>
                        <DisclosureButton
                            class="flex min-w-0 flex-1 cursor-pointer items-center gap-3 rounded py-3 text-left focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-purple-600"
                        >
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-semibold text-gray-900">
                                    {{ row.item.symbol }}
                                </span>
                                <span class="block truncate text-xs text-gray-500">
                                    {{ row.item.name }}
                                </span>
                            </span>
                            <span class="shrink-0 text-sm tabular-nums" :class="screenCellClass(mobileValueColumn, row.item[mobileValueColumn])">
                                {{ formatScreenCellValue(mobileValueColumn, row.item[mobileValueColumn]) }}
                            </span>
                            <ChevronDownIcon :class="[open ? 'rotate-180' : '', 'h-5 w-5 shrink-0 text-gray-400']" />
                        </DisclosureButton>
                    </div>
                    <RankReceipt
                        v-if="receiptId === row.item.id"
                        :id="`mobile-rank-receipt-${row.item.id}`"
                        class="mb-3"
                        :item="row.item"
                        :factors="factorColumns"
                        :rank="row.screenRank"
                        :count="results.length"
                    />
                    <DisclosurePanel class="pb-4 pl-10">
                        <div class="flex flex-col gap-3">
                            <template v-if="isMultiFactor">
                                <div v-for="factor in factorColumns" :key="factor.rankKey" class="flex items-center justify-between gap-4">
                                    <span class="text-sm text-gray-500">
                                        {{ screenFactorLabel(factor.key) }}
                                    </span>
                                    <span class="shrink-0 text-right text-sm tabular-nums" :class="screenCellClass(factor.key, row.item[factor.key])">
                                        {{ formatScreenCellValue(factor.key, row.item[factor.key]) }}
                                        <span v-if="row.item[factor.rankKey] != null" class="text-xs text-gray-400">
                                            #{{ row.item[factor.rankKey] }}
                                        </span>
                                    </span>
                                </div>
                            </template>
                            <div v-for="column in visibleColumns" :key="column.name" class="flex items-center justify-between gap-4">
                                <span class="text-sm text-gray-500">{{ column.display_name }}</span>
                                <span class="shrink-0 text-right text-sm tabular-nums" :class="screenCellClass(column.name, row.item[column.name])">
                                    {{ formatScreenCellValue(column.name, row.item[column.name]) }}
                                </span>
                            </div>
                        </div>
                        <Link
                            :href="`/instruments/${row.item.symbol}`"
                            class="mt-3 inline-flex items-center text-sm font-semibold text-purple-600 hover:text-purple-500"
                        >
                            View {{ row.item.symbol }} details →
                        </Link>
                    </DisclosurePanel>
                </Disclosure>
            </div>
        </template>

        <!-- Loading overlay (last in DOM so it paints above the sticky grid header) -->
        <div v-if="loading" class="absolute inset-0 z-30 flex items-start justify-center rounded-lg bg-white/60">
            <div class="mt-24 h-8 w-8 animate-spin rounded-full border-2 border-gray-300 border-t-purple-600" />
        </div>

        <ColumnsPanel
            v-if="availableColumns"
            :open="columnsPanelOpen"
            :screen="screen"
            :available-columns="availableColumns"
            @close="columnsPanelOpen = false"
        />
    </div>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Disclosure, DisclosureButton, DisclosurePanel } from '@headlessui/vue';
import { ArrowDownTrayIcon, ChevronDownIcon, MagnifyingGlassIcon, TableCellsIcon } from '@heroicons/vue/20/solid';
import EmptyScreenFunnel from './EmptyScreenFunnel.vue';
import RankReceipt, { type RankFactor } from './RankReceipt.vue';
import { Link } from '@inertiajs/vue3';
import WarningAlert from '@/Components/Alerts/WarningAlert.vue';
import SelectInput from '@/Components/Form/SelectInput.vue';
import ColumnsPanel from '@/Pages/Screens/partials/ColumnsPanel.vue';
import SortHeaderButton from '@/Pages/Screens/partials/SortHeaderButton.vue';
import { formatDate } from '@/utils/format';
import { screenFactorLabel } from '@/utils/screenSortByDisplayName';
import { formatScreenCellValue, isTextScreenColumn, screenCellClass, screenCellSortValue, screenColumnAlignClass } from '@/utils/screenColumnFormat';
import type { Screen } from '@/types/app/Models/Screen';
import type { BacktestNseInstrumentPriceResource } from '@/types/app/Resources/BacktestNseInstrumentPriceResource';
import type { ScreenColumnGroup } from '@/types/ScreenColumnGroup';
import type { ScreenResultColumn } from '@/types/ScreenResultColumn';

type ResultItem = BacktestNseInstrumentPriceResource & Record<string, any>;

interface ResultRow {
    item: ResultItem;
    screenRank: number;
}

const props = withDefaults(
    defineProps<{
        screen: Screen;
        results: ResultItem[];
        columns: ScreenResultColumn[];
        availableColumns?: ScreenColumnGroup[];
        visible?: boolean;
        valuationFilterWarnings?: string[];
        showActions?: boolean;
        loading?: boolean;
        actionsDisabled?: boolean;
    }>(),
    {
        showActions: true,
        visible: true,
        loading: false,
        valuationFilterWarnings: () => [],
    },
);

const isMultiFactor = computed(() => props.screen.apply_factor_two || props.screen.apply_factor_three);

const factorColumns = computed<RankFactor[]>(() => {
    const factors: RankFactor[] = [
        {
            key: props.screen.sort_by,
            direction: props.screen.sort_direction,
            rankKey: 'factor_one_rank',
        },
    ];

    if (props.screen.apply_factor_two) {
        factors.push({
            key: props.screen.factor_two_sort_by,
            direction: props.screen.factor_two_sort_direction,
            rankKey: 'factor_two_rank',
        });
    }

    if (props.screen.apply_factor_three) {
        factors.push({
            key: props.screen.factor_three_sort_by,
            direction: props.screen.factor_three_sort_direction,
            rankKey: 'factor_three_rank',
        });
    }

    return factors;
});

const visibleColumns = computed(() => props.columns.filter((column) => !factorColumns.value.some((factor) => factor.key === column.name)));

const searchQuery = ref('');
const mobileTableView = ref(false);
const clientSort = ref<{ column: string; direction: 'asc' | 'desc' } | null>(null);
const columnsPanelOpen = ref(false);
const receiptId = ref<number | null>(null);
const rankButtonClass =
    'inline-flex min-h-11 min-w-11 cursor-pointer items-center rounded text-sm font-medium text-purple-700 underline decoration-dotted underline-offset-4 focus-visible:outline-2 focus-visible:outline-purple-600 md:min-h-8 md:min-w-8';
function toggleReceipt(id: number): void {
    receiptId.value = receiptId.value === id ? null : id;
}
watch(
    () => props.results,
    () => {
        receiptId.value = null;
    },
);
const sortOptions = computed(() =>
    [
        { id: '', name: 'Screen Rank' },
        { id: 'name', name: 'Name' },
        { id: 'symbol', name: 'Symbol' },
        ...factorColumns.value.map((factor) => ({ id: factor.key, name: screenFactorLabel(factor.key) })),
        ...visibleColumns.value.map((column) => ({ id: column.name, name: column.display_name })),
    ].filter((option, index, options) => options.findIndex((item) => item.id === option.id) === index),
);
const directionOptions = computed(() =>
    !clientSort.value
        ? [{ id: 'asc', name: 'Rank 1 first' }]
        : isTextScreenColumn(clientSort.value.column)
          ? [
                { id: 'asc', name: 'A to Z' },
                { id: 'desc', name: 'Z to A' },
            ]
          : [
                { id: 'asc', name: 'Lowest to Highest' },
                { id: 'desc', name: 'Highest to Lowest' },
            ],
);
const mobileSortColumn = computed({
    get: () => clientSort.value?.column ?? '',
    set: (column: string) => {
        clientSort.value = column ? { column, direction: isTextScreenColumn(column) ? 'asc' : 'desc' } : null;
    },
});
const mobileSortDirection = computed({
    get: () => clientSort.value?.direction ?? 'asc',
    set: (direction: 'asc' | 'desc') => {
        if (clientSort.value) clientSort.value = { ...clientSort.value, direction };
    },
});
const displayOrder = computed(() => {
    if (!clientSort.value) return 'Screen Rank';
    const label = sortOptions.value.find((option) => option.id === clientSort.value?.column)?.name ?? clientSort.value.column;
    return `${label} · ${directionOptions.value.find((option) => option.id === clientSort.value?.direction)?.name}`;
});
const mobileValueColumn = computed(() =>
    clientSort.value && !isTextScreenColumn(clientSort.value.column) ? clientSort.value.column : props.screen.sort_by,
);
const mobileValueLabel = computed(() => sortOptions.value.find((option) => option.id === mobileValueColumn.value)?.name);

const rankedRows = computed<ResultRow[]>(() => props.results.map((item, index) => ({ item, screenRank: index + 1 })));

const displayedRows = computed<ResultRow[]>(() => {
    let rows = rankedRows.value;

    const query = searchQuery.value.trim().toLowerCase();
    if (query) {
        rows = rows.filter(({ item }) => item.symbol?.toLowerCase().includes(query) || item.name?.toLowerCase().includes(query));
    }

    const sort = clientSort.value;
    if (sort) {
        const factor = sort.direction === 'asc' ? 1 : -1;

        rows = [...rows].sort((a, b) => {
            const aValue = screenCellSortValue(a.item[sort.column]);
            const bValue = screenCellSortValue(b.item[sort.column]);

            if (aValue === null && bValue === null) {
                return 0;
            }
            if (aValue === null) {
                return 1;
            }
            if (bValue === null) {
                return -1;
            }
            if (typeof aValue === 'number' && typeof bValue === 'number') {
                return (aValue - bValue) * factor;
            }

            return String(aValue).localeCompare(String(bValue)) * factor;
        });
    }

    return rows;
});

function sortDirectionFor(column: string): 'asc' | 'desc' | null {
    return clientSort.value?.column === column ? clientSort.value.direction : null;
}

function ariaSort(column: string): 'ascending' | 'descending' | undefined {
    const direction = sortDirectionFor(column);

    if (direction === null) {
        return undefined;
    }

    return direction === 'asc' ? 'ascending' : 'descending';
}

function toggleSort(column: string): void {
    const firstDirection: 'asc' | 'desc' = isTextScreenColumn(column) ? 'asc' : 'desc';

    if (clientSort.value?.column !== column) {
        clientSort.value = { column, direction: firstDirection };
        return;
    }

    if (clientSort.value.direction === firstDirection) {
        clientSort.value = {
            column,
            direction: firstDirection === 'desc' ? 'asc' : 'desc',
        };
        return;
    }

    clientSort.value = null;
}
</script>
