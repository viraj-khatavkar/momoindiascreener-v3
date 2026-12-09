<template>
    <svg
        viewBox="0 8 468 48"
        width="468"
        height="48"
        role="img"
        aria-label="momoindiascreener"
        class="brand-logo block h-auto shrink-0"
        @pointerdown="tapLogo"
    >
        <use href="/images/momo-logo.svg?v=2#momo-lettering" />
        <g transform="translate(4 17) scale(.44)" fill="#7515d9" :class="{ tapped }">
            <g class="upper-dot">
                <use href="/images/momo-logo.svg?v=2#momo-upper-dot" />
                <path
                    v-if="holidayEffectsEnabled"
                    class="snow-cap"
                    d="M205.5 16c.4-6.2 5.6-12 13.1-12 7 0 12.2 4.2 13.4 10.3-2.3 1.1-4.3.4-6.2-.4-1.6-.6-2.5 3.3-4.8 3.1-2.2-.2-2.1-3-4.3-2.8-3.6.4-6.1 3.2-11.2 1.8Z"
                    fill="#f4efff"
                    stroke="#bda9d5"
                    stroke-width="1.5"
                />
            </g>
            <use class="lower-dot" href="/images/momo-logo.svg?v=2#momo-lower-dot" @animationend="tapped = false" @animationcancel="tapped = false" />
            <g v-if="holidayEffectsEnabled" class="snow-flecks" fill="#b197d0" aria-hidden="true">
                <circle cx="208" cy="11" r="2.3" style="--dx: -13px; --dy: -10px" />
                <circle cx="222" cy="7" r="1.8" style="--dx: 6px; --dy: -16px" />
                <circle cx="231" cy="12" r="2.1" style="--dx: 14px; --dy: -7px" />
            </g>
        </g>
    </svg>
</template>

<script setup lang="ts">
import { holidayEffectsEnabled } from '@/utils/holidaySeason';
import { ref } from 'vue';

const tapped = ref(false);

function tapLogo() {
    if (holidayEffectsEnabled.value && !window.matchMedia('(hover: hover) and (pointer: fine)').matches) return;
    tapped.value = window.matchMedia('(prefers-reduced-motion: no-preference)').matches;
}
</script>

<style scoped>
.snow-flecks circle {
    opacity: 0;
}
@media (prefers-reduced-motion: no-preference) {
    .tapped .upper-dot,
    a:focus-visible .upper-dot {
        animation: tap-dot 740ms ease-in-out;
    }
    .tapped .lower-dot,
    a:focus-visible .lower-dot {
        animation: rebound-dot 740ms ease-in-out;
    }
}
@media (hover: hover) and (prefers-reduced-motion: no-preference) {
    .brand-logo:hover .upper-dot {
        animation: tap-dot 740ms 180ms ease-in-out;
    }
    .brand-logo:hover .lower-dot {
        animation: rebound-dot 740ms 180ms ease-in-out;
    }
    .brand-logo:hover .snow-flecks circle,
    a:focus-visible .snow-flecks circle {
        animation: shake-off-snow 650ms 240ms ease-out both;
    }
}
@keyframes shake-off-snow {
    0% {
        opacity: 0;
    }
    18% {
        opacity: 0.8;
    }
    100% {
        opacity: 0;
        transform: translate(var(--dx), var(--dy));
    }
}
@keyframes tap-dot {
    0%,
    100% {
        transform: translateY(0);
    }
    22% {
        transform: translateY(-14px);
    }
    36% {
        transform: translateY(8px);
    }
    63% {
        transform: translateY(-4px);
    }
}
@keyframes rebound-dot {
    0%,
    35%,
    100% {
        transform: translateY(0);
    }
    58% {
        transform: translateY(23px);
    }
    77% {
        transform: translateY(-5px);
    }
    91% {
        transform: translateY(1.5px);
    }
}
</style>
