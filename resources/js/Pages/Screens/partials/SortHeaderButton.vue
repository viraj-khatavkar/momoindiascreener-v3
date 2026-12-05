<template>
    <button
        type="button"
        class="group/th w-full cursor-pointer whitespace-nowrap"
        :class="align === 'right' ? 'text-right' : 'text-left'"
        @click="$emit('toggle')"
    >
        <span><slot /></span>
        <ChevronDownIcon v-if="direction === 'desc'" class="ml-1 inline-block h-4 w-4 align-middle text-purple-600" />
        <ChevronUpIcon v-else-if="direction === 'asc'" class="ml-1 inline-block h-4 w-4 align-middle text-purple-600" />
        <ChevronUpDownIcon v-else class="ml-1 inline-block h-4 w-4 align-middle text-gray-400 opacity-0 group-hover/th:opacity-100" />
    </button>
</template>

<script setup lang="ts">
import { ChevronDownIcon, ChevronUpDownIcon, ChevronUpIcon } from '@heroicons/vue/20/solid';

withDefaults(
    defineProps<{
        direction: 'asc' | 'desc' | null;
        align?: 'left' | 'right';
    }>(),
    {
        align: 'left',
    },
);

defineEmits<{
    toggle: [];
}>();
</script>
