<template>
    <section class="rounded-xl border border-slate-200 bg-white p-4 sm:p-6" aria-labelledby="liquidity-heading">
        <h2 id="liquidity-heading" class="text-sm font-semibold tracking-wide text-gray-600 uppercase">Historical liquidity cutoff</h2>
        <p class="mt-1 text-sm text-gray-600">
            Median daily traded value over one year, measured on each decision date. The count includes ties and applies the rupee floor before other filters.
        </p>
        <div v-if="selected" class="my-4 flex flex-wrap items-center gap-x-5 gap-y-2 text-sm tabular-nums">
            <strong class="text-gray-900">{{ formatDate(selected.date) }}</strong>
            <span class="flex items-center gap-2"><span class="w-5 border-t-2 border-dashed border-purple-600" />
                Calculated {{ rupees(selected.cutoff) }}
            </span>
            <span class="flex items-center gap-2"><span class="w-5 border-t-2 border-teal-700" />
                Effective {{ rupees(selected.effective) }}
            </span>
            <span class="flex items-center gap-2"><span class="size-2.5 rounded-sm bg-blue-400" />
                {{ selected.qualifying }} of {{ selected.universe }} qualify
            </span>
        </div>
        <div
            ref="container"
            class="h-72"
            role="img"
            aria-label="Calculated and effective liquidity cutoffs in rupees, with the number of qualifying securities below"
            @dblclick="chart?.timeScale().fitContent()"
        />
        <ChartInteractionHint class="mt-2" reset />
        <details class="mt-3">
            <summary class="cursor-pointer text-sm font-medium text-purple-700">View all decision dates</summary>
            <div class="mt-2 max-h-64 overflow-auto">
                <table class="w-full text-right text-xs whitespace-nowrap tabular-nums">
                    <thead class="sticky top-0 bg-slate-100 text-slate-700">
                        <tr><th class="p-2 text-left">Decision</th><th class="p-2">Calculated</th><th class="p-2">Effective</th><th class="p-2">Qualifying</th></tr>
                    </thead>
                    <tbody>
                        <tr v-for="point in points" :key="point.date" class="border-b border-slate-100">
                            <td class="p-2 text-left">{{ formatDate(point.date) }}</td>
                            <td class="p-2">{{ rupees(point.cutoff) }}</td>
                            <td class="p-2">{{ rupees(point.effective) }}</td>
                            <td class="p-2">{{ point.qualifying }} / {{ point.universe }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </details>
    </section>
</template>

<script setup lang="ts">
import ChartInteractionHint from '@/Components/Charts/ChartInteractionHint.vue';
import type { LiquidityPoint } from '@/types/app/Models/BacktestDailySnapshot';
import { createInteractiveChart } from '@/utils/createInteractiveChart';
import { formatCurrencyShort, formatDate } from '@/utils/format';
import { HistogramSeries, LineSeries, LineStyle, type IChartApi } from 'lightweight-charts';
import { computed, ref, watch } from 'vue';

const props = defineProps<{ points: LiquidityPoint[] }>();
const container = ref<HTMLDivElement>();
const hovered = ref<LiquidityPoint>();
const selected = computed(() => hovered.value ?? props.points.at(-1));
let chart: IChartApi | undefined;

function rupees(value: number | null): string {
    return value === null ? '—' : '₹' + value.toLocaleString('en-IN');
}

watch([container, () => props.points], ([element, points], _, onCleanup) => {
    if (!element) return;
    chart = createInteractiveChart(element, {
        autoSize: true,
        layout: { textColor: '#475569' },
        timeScale: { minBarSpacing: 0.001, lockVisibleTimeRangeOnResize: true },
        grid: { vertLines: { visible: false }, horzLines: { color: '#f1f5f9' } },
        rightPriceScale: { scaleMargins: { top: 0.08, bottom: 0.31 } },
    });
    for (const key of ['effective', 'cutoff'] as const) {
        const line = chart.addSeries(LineSeries, {
            color: key === 'effective' ? '#0f766e' : '#9333ea',
            lineWidth: key === 'effective' ? 3 : 2,
            lineStyle: key === 'effective' ? LineStyle.Solid : LineStyle.Dashed,
            priceFormat: { type: 'custom', minMove: 1, formatter: formatCurrencyShort },
            priceLineVisible: false,
            lastValueVisible: false,
            pointMarkersVisible: points.length < 12,
        });
        line.setData(points.map((p) => p[key] === null ? { time: p.date } : { time: p.date, value: p[key] }));
    }
    const count = chart.addSeries(HistogramSeries, {
        priceScaleId: 'count', color: '#60a5fa', priceLineVisible: false, lastValueVisible: false,
        priceFormat: { type: 'volume', precision: 0 },
    });
    count.priceScale().applyOptions({ scaleMargins: { top: 0.77, bottom: 0 } });
    count.setData(points.map((p) => ({ time: p.date, value: p.qualifying })));
    chart.subscribeCrosshairMove(({ time, logical }) => {
        hovered.value = logical !== undefined && time !== undefined ? points[Math.round(logical)] : undefined;
    });
    chart.timeScale().fitContent();
    onCleanup(() => {
        chart?.remove();
        chart = undefined;
        hovered.value = undefined;
    });
});
</script>
