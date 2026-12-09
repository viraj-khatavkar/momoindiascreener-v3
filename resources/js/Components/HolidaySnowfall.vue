<template>
    <div
        v-if="visible"
        aria-hidden="true"
        class="holiday-snow pointer-events-none absolute top-0 right-1 -z-10 h-6 w-20 overflow-hidden lg:right-32 lg:h-20 lg:w-48"
    >
        <i
            v-for="([left, top, size, delay], index) in flakes"
            :key="left"
            class="flake absolute text-purple-300"
            :style="{ left: left + '%', top: top + '%', fontSize: size + 'px', animationDelay: delay + 'ms' }"
            >{{ index % 2 ? '·' : '✻' }}</i
        >
    </div>
</template>

<script lang="ts">
let shownInTab = false;
</script>

<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue';

const flakes = [
    [5, 10, 9, 0],
    [20, 28, 13, 250],
    [38, 8, 7, 480],
    [55, 18, 15, 120],
    [73, 26, 9, 620],
    [88, 3, 15, 350],
];
const visible = ref(false);
let timer: number | undefined;

onMounted(() => {
    if (shownInTab) return;
    shownInTab = true;
    try {
        const key = 'momo:holiday-snow:2026';
        if (window.sessionStorage.getItem(key)) return;
        window.sessionStorage.setItem(key, '1');
    } catch {
        // The in-memory flag still covers Inertia visits when storage is unavailable.
    }
    visible.value = true;
    timer = window.setTimeout(() => {
        visible.value = false;
    }, 4000);
});

onUnmounted(() => window.clearTimeout(timer));
</script>

<style scoped>
.flake {
    opacity: 0.55;
    font-style: normal;
    line-height: 1;
}
@media (prefers-reduced-motion: no-preference) {
    .flake {
        animation: home-snow 3.35s ease-in-out both;
    }
    @keyframes home-snow {
        0% {
            opacity: 0;
            transform: translate(0, -3px);
        }
        25%,
        60% {
            opacity: 0.7;
        }
        100% {
            opacity: 0;
            transform: translate(8px, 26px);
        }
    }
}
</style>
