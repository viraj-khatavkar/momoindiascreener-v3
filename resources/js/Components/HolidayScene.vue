<template>
    <canvas ref="canvas" aria-hidden="true" class="holiday-scene pointer-events-none absolute inset-0 size-full" :data-phase="phase"></canvas>
</template>

<script setup lang="ts">
import { greetingTime, hatTipStartsAt, paintWinterLandscape, paintWinterStory, snowmanStartsAt, type ScenePoint } from '@/utils/winterScene';
import { onMounted, onUnmounted, ref, watch } from 'vue';

const props = defineProps<{ origin: ScenePoint; still: boolean }>();
const emit = defineEmits<{ ready: [] }>();
const canvas = ref<HTMLCanvasElement | null>(null);
const phase = ref('arrival');
let context: CanvasRenderingContext2D | null = null;
let landscape: HTMLCanvasElement;
let observer: ResizeObserver | undefined;
let frame = 0;
let elapsed = 0;
let lastFrame = 0;
let width = 0;
let height = 0;
let finished = false;

function finish() {
    if (finished) return;
    finished = true;
    phase.value = 'settled';
    emit('ready');
}

function draw() {
    if (!context || !width || !height) return;
    const time = props.still || finished ? greetingTime : elapsed;
    paintWinterStory(context, landscape, width, height, time, props.origin);
    if (time >= greetingTime) finish();
    else phase.value = time < snowmanStartsAt ? 'arrival' : time < hatTipStartsAt ? 'building' : 'hat-tip';
}

function animate(now: number) {
    // A suspended tab should resume the story where the visitor left it.
    if (!document.hidden) elapsed = Math.min(greetingTime, elapsed + Math.min(100, Math.max(0, now - lastFrame)) / 1000);
    lastFrame = now;
    draw();
    if (!finished) frame = window.requestAnimationFrame(animate);
}

function resize() {
    const surface = canvas.value;
    if (!surface || !context) return;
    width = surface.clientWidth;
    height = surface.clientHeight;
    if (!width || !height) return;
    const ratio = Math.min(window.devicePixelRatio || 1, 2, 2560 / Math.max(width, height));
    surface.width = landscape.width = Math.round(width * ratio);
    surface.height = landscape.height = Math.round(height * ratio);
    context.setTransform(ratio, 0, 0, ratio, 0, 0);
    const background = landscape.getContext('2d');
    if (!background) {
        finish();
        return;
    }
    background.setTransform(ratio, 0, 0, ratio, 0, 0);
    paintWinterLandscape(background, width, height);
    draw();
}

onMounted(() => {
    const surface = canvas.value;
    context = surface?.getContext('2d') ?? null;
    if (!context || !surface) {
        finish();
        return;
    }
    landscape = document.createElement('canvas');
    lastFrame = performance.now();
    resize();
    observer = new ResizeObserver(resize);
    observer.observe(surface);
    if (!finished) frame = window.requestAnimationFrame(animate);
});

watch(
    () => props.still,
    (still) => {
        if (!still) return;
        window.cancelAnimationFrame(frame);
        draw();
    },
);

onUnmounted(() => {
    window.cancelAnimationFrame(frame);
    observer?.disconnect();
});
</script>
