<template>
    <div aria-hidden="true" class="holiday-flurry pointer-events-none fixed inset-0 overflow-hidden motion-reduce:hidden">
        <span
            v-for="(flake, index) in flakes"
            :key="index"
            :style="flake"
            class="snow-particle"
            :class="{ crystal: index % 5 === 0, 'hidden sm:block': index >= 32 }"
            >{{ index % 5 === 0 ? '❄︎' : '' }}</span
        >
        <div v-if="settled" class="quiet-flurry absolute inset-0">
            <span
                v-for="(flake, index) in quietFlakes"
                :key="index"
                class="quiet-flake"
                :class="{ 'hidden sm:block': index >= 8 }"
                :style="flake"
            ></span>
        </div>
    </div>
</template>

<script setup lang="ts">
defineProps<{ settled: boolean }>();

const flakes = Array.from({ length: 64 }, (_, i) => ({
    left: ((i * 67 + 9) % 101) + '%',
    top: ((i * 31 + 17) % 115) - 18 + '%',
    '--size': (i % 5 === 0 ? 11 + (i % 8) : 2 + (i % 4)) + 'px',
    '--sway': ((i * 19) % 72) - 35 + 'px',
    '--fall': 26 + ((i * 13) % 32) + 'vh',
    animationDelay: ((i * 79) % 550) + 'ms',
    animationDuration: 6050 + ((i * 47) % 600) + 'ms',
}));
const quietFlakes = Array.from({ length: 14 }, (_, i) => ({
    left: ((i * 37 + 4) % 100) + '%',
    '--size': 2 + (i % 3) + 'px',
    '--sway': ((i * 41) % 58) - 28 + 'px',
    animationDuration: 19000 + ((i * 971) % 9000) + 'ms',
    animationDelay: -((i * 7121) % 22000) + 'ms',
}));
</script>

<style scoped>
.snow-particle {
    position: absolute;
    width: var(--size);
    height: var(--size);
    border-radius: 50%;
    background: #f9faff;
    box-shadow: 0 1px 3px #55497754;
    opacity: 0;
}
.crystal {
    width: auto;
    height: auto;
    background: transparent;
    box-shadow: none;
    color: #f9f8ff;
    text-shadow: 0 1px 2px #55497785;
    font-size: var(--size);
    line-height: 1;
}
@media (prefers-reduced-motion: no-preference) {
    .quiet-flurry {
        animation: winter-snow-settles 2s ease-out both;
    }
    .quiet-flake {
        position: absolute;
        top: -1vh;
        width: var(--size);
        height: var(--size);
        border-radius: 50%;
        background: #f9faff;
        animation: quiet-snowfall linear infinite;
    }
    @keyframes winter-snow-settles {
        from {
            opacity: 0;
        }
        to {
            opacity: 1;
        }
    }
    @keyframes quiet-snowfall {
        0% {
            opacity: 0;
            transform: translate3d(0, 0, 0);
        }
        12% {
            opacity: 0.65;
        }
        60% {
            transform: translate3d(var(--sway), 61vh, 0);
        }
        83% {
            opacity: 0.45;
        }
        100% {
            opacity: 0;
            transform: translate3d(0, 103vh, 0);
        }
    }
    .snow-particle {
        animation-name: holiday-drift;
        animation-timing-function: linear;
        animation-fill-mode: both;
    }
    @keyframes holiday-drift {
        0% {
            opacity: 0;
            transform: translate3d(0, -1vh, 0) rotate(-12deg);
        }
        15% {
            opacity: 0.9;
        }
        50% {
            transform: translate3d(calc(var(--sway) * -0.35), calc(var(--fall) * 0.48), 0) rotate(12deg);
        }
        78% {
            opacity: 0.8;
        }
        100% {
            opacity: 0;
            transform: translate3d(var(--sway), var(--fall), 0) rotate(32deg);
        }
    }
}
</style>
