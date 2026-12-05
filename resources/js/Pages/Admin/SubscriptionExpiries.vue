<template>
    <div class="space-y-6">
        <Head title="Subscription expiries" />

        <header>
            <h1 class="text-2xl font-bold tracking-tight text-slate-950">Subscription expiries</h1>
            <p class="mt-2 text-sm text-slate-600">Website plans ending within 15 days of {{ dayjs(today).format('D MMM YYYY') }} (India time).</p>
        </header>

        <div class="grid items-start gap-6 xl:grid-cols-2">
            <section
                v-for="group in groups"
                :key="group.title"
                :aria-label="group.title"
                class="min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"
            >
                <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-4 py-4 sm:px-5">
                    <h2 class="text-lg font-semibold text-slate-950">{{ group.title }}</h2>
                    <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-sm font-medium text-slate-700">{{ group.members.length }}</span>
                </div>
                <table v-if="group.members.length" :aria-label="group.title" class="w-full text-left text-sm">
                    <thead class="bg-slate-50 text-slate-600">
                        <tr>
                            <th scope="col" class="px-4 py-2.5 font-medium sm:px-5">Member</th>
                            <th scope="col" class="px-4 py-2.5 text-right font-medium whitespace-nowrap sm:px-5">Plan end date</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="member in group.members" :key="member.id">
                            <td class="px-4 py-3 wrap-anywhere sm:px-5">
                                <div class="font-medium text-slate-900">{{ member.name }}</div>
                                <div class="text-slate-600">{{ member.email }}</div>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap text-slate-700 tabular-nums sm:px-5">
                                <time :datetime="member.plan_ends_at">{{ dayjs(member.plan_ends_at).format('D MMM YYYY') }}</time>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p v-else class="px-4 py-6 text-sm text-slate-600 sm:px-5">{{ group.empty }}</p>
            </section>
        </div>
    </div>
</template>

<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import dayjs from 'dayjs';
import { computed } from 'vue';

interface Member {
    id: number;
    name: string;
    email: string;
    plan_ends_at: string;
}

const props = defineProps<{ today: string; recentlyEnded: Member[]; endingSoon: Member[] }>();

const groups = computed(() => [
    { title: 'Recently ended', members: props.recentlyEnded, empty: 'No plans ended in this period.' },
    { title: 'Ending soon', members: props.endingSoon, empty: 'No plans end in the next 15 days.' },
]);
</script>
