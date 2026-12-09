<template>
    <div class="group/holiday inline-flex items-center" :class="{ 'lg:fixed lg:right-6 lg:bottom-6 lg:z-30': inCorner }">
        <button
            ref="trigger"
            type="button"
            :aria-label="holidayEffectsHidden ? 'Show holiday effects' : 'Open holiday surprise'"
            :aria-haspopup="holidayEffectsHidden ? undefined : 'dialog'"
            :title="inCorner ? 'Open holiday surprise' : undefined"
            class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-sm text-sm text-gray-600 hover:text-purple-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-purple-700"
            :class="{ 'lg:size-12 lg:rounded-full lg:border lg:border-gray-200 lg:bg-white lg:shadow-sm lg:hover:border-purple-300': inCorner }"
            @click="activate"
        >
            <HolidayTreeArt v-if="!holidayEffectsHidden" class="w-4" :class="{ 'lg:w-7': inCorner }" />
            <span :class="{ 'lg:sr-only': inCorner }">{{ holidayEffectsHidden ? 'Show holiday effects' : 'Holiday surprise' }}</span>
        </button>
        <button
            v-if="!holidayEffectsHidden"
            type="button"
            aria-label="Hide holiday effects for the season"
            title="Hide holiday effects for the season"
            class="inline-grid size-11 cursor-pointer place-items-center rounded-full text-gray-500 hover:text-gray-900 focus-visible:outline-purple-700"
            :class="{
                'lg:absolute lg:-top-2 lg:-right-2 lg:size-6 lg:border lg:border-gray-200 lg:bg-white lg:opacity-0 lg:group-focus-within/holiday:opacity-100 lg:group-hover/holiday:opacity-100 lg:pointer-coarse:opacity-100':
                    inCorner,
            }"
            @click="hideForSeason"
        >
            <XMarkIcon aria-hidden="true" class="size-3.5" />
        </button>

        <TransitionRoot
            as="template"
            :show="open"
            leave="motion-safe:transition-opacity motion-safe:duration-300"
            leave-from="opacity-100"
            leave-to="opacity-0"
        >
            <Dialog as="div" class="relative z-50" :initial-focus="dismissButton" @close="dismiss">
                <DialogPanel class="winter-stage fixed inset-0 isolate overflow-hidden" :class="{ 'has-greeting': revealed }">
                    <DialogTitle class="sr-only">Winter holiday surprise</DialogTitle>
                    <DialogDescription class="sr-only">
                        Three snowballs roll into a snowman. As a star winds its light around a fir, he tips his hat and a little heart rises into the
                        sky.
                    </DialogDescription>
                    <HolidayScene :origin="origin" :still="still" @ready="showGreeting" />
                    <HolidayFlurry v-if="open && !still" class="z-10" :settled="revealed" />

                    <div role="status" aria-live="polite" aria-atomic="true" class="greeting-space pointer-events-none absolute z-20 text-center">
                        <div v-if="revealed" class="holiday-greeting">
                            <h2 class="font-serif text-[clamp(2.75rem,7vw,5.5rem)] leading-none tracking-tight text-[#fff2d2] italic">
                                Happy holidays!
                            </h2>
                            <p class="mx-auto mt-3 max-w-88 text-sm leading-relaxed text-white sm:text-base">
                                Wishing you warmth, good company, and a bright new year.
                            </p>
                            <p class="mt-2 font-serif text-sm text-amber-100 italic sm:text-base">From Viraj at momoindiascreener</p>
                        </div>
                    </div>

                    <button
                        ref="dismissButton"
                        type="button"
                        aria-label="Close holiday surprise"
                        class="absolute top-[max(0.75rem,env(safe-area-inset-top))] right-3 z-30 grid size-11 cursor-pointer place-items-center rounded-full bg-slate-900/60 text-white hover:bg-slate-900/80 focus-visible:outline-2 focus-visible:outline-amber-200 sm:right-6"
                        @click="dismiss"
                    >
                        <XMarkIcon aria-hidden="true" class="size-5" />
                    </button>
                    <div class="absolute inset-x-3 bottom-[max(1rem,env(safe-area-inset-bottom))] z-30 flex justify-center gap-2">
                        <button v-if="!revealed" ref="skipButton" type="button" class="scene-control" @click="skip">Skip animation</button>
                        <button v-else ref="returnButton" type="button" class="scene-control font-semibold" @click="dismiss">Back to site</button>
                        <button type="button" class="scene-control" @click="hideForSeason">Hide for the season</button>
                    </div>
                </DialogPanel>
            </Dialog>
        </TransitionRoot>
    </div>
</template>

<script setup lang="ts">
import HolidayFlurry from '@/Components/HolidayFlurry.vue';
import HolidayScene from '@/Components/HolidayScene.vue';
import HolidayTreeArt from '@/Components/HolidayTreeArt.vue';
import { holidayEffectsEnabled, holidayEffectsHidden, setHolidayEffectsHidden } from '@/utils/holidaySeason';
import { Dialog, DialogDescription, DialogPanel, DialogTitle, TransitionRoot } from '@headlessui/vue';
import { XMarkIcon } from '@heroicons/vue/20/solid';
import { usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';

const page = usePage();
const inCorner = computed(() => page.component === 'Welcome' && !holidayEffectsHidden.value);
const open = ref(false);
const still = ref(false);
const revealed = ref(false);
const origin = ref({ x: 1, y: 1 });
const trigger = ref<HTMLButtonElement | null>(null);
const dismissButton = ref<HTMLButtonElement | null>(null);
const skipButton = ref<HTMLButtonElement | null>(null);
const returnButton = ref<HTMLButtonElement | null>(null);
const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

function dismiss() {
    open.value = false;
}

function activate() {
    if (holidayEffectsHidden.value) {
        setHolidayEffectsHidden(false);
        return;
    }
    const bounds = trigger.value?.getBoundingClientRect();
    if (bounds) origin.value = { x: (bounds.left + bounds.width / 2) / window.innerWidth, y: (bounds.top + bounds.height / 2) / window.innerHeight };
    revealed.value = false;
    still.value = reducedMotion.matches;
    open.value = true;
}

function showGreeting() {
    if (!open.value || revealed.value) return;
    const skipHadFocus = document.activeElement === skipButton.value;
    revealed.value = true;
    if (skipHadFocus) nextTick(() => returnButton.value?.focus({ preventScroll: true }));
}

function skip() {
    still.value = true;
}

function motionChanged(event: MediaQueryListEvent) {
    if (event.matches && open.value) skip();
}

function hideForSeason() {
    dismiss();
    setHolidayEffectsHidden(true);
    nextTick(() => trigger.value?.focus({ preventScroll: true }));
}

watch([() => page.url, holidayEffectsEnabled], dismiss);
onMounted(() => reducedMotion.addEventListener('change', motionChanged));
onUnmounted(() => {
    reducedMotion.removeEventListener('change', motionChanged);
});
</script>

<style scoped>
.winter-stage {
    background: linear-gradient(145deg, #9d9bc02e, #8da8c147);
}
.winter-stage.has-greeting {
    background-color: #293a52;
}
.greeting-space {
    inset-inline: 1rem;
    top: 21%;
    text-shadow: 0 2px 12px #14223a9c;
}
.scene-control {
    min-height: 44px;
    padding: 0.45rem 0.85rem;
    border-radius: 999px;
    border: 1px solid #d9e3eb;
    background: #fffffff0;
    color: #475263;
    font-size: 0.75rem;
    cursor: pointer;
}
.scene-control:hover {
    color: #473257;
    background: white;
}
.scene-control:focus-visible {
    outline: 2px solid #7c4c99;
    outline-offset: 2px;
}
@media (max-height: 640px) and (min-aspect-ratio: 4/3) {
    .greeting-space {
        top: 20%;
        left: 4%;
        right: auto;
        width: 35%;
    }
    .greeting-space h2 {
        font-size: clamp(2rem, 4.8vw, 3rem);
    }
}
@media (prefers-reduced-motion: no-preference) {
    .holiday-greeting {
        animation: winter-greeting 0.7s ease-out both;
    }
    @keyframes winter-greeting {
        from {
            opacity: 0;
            transform: translateY(7px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }
}
</style>
