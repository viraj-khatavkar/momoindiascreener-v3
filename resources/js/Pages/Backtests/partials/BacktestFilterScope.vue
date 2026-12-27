<template>
    <fieldset class="min-w-0">
        <legend :class="hasEnabledFlag ? 'text-sm font-medium text-gray-900' : 'sr-only'">{{ label }}</legend>
        <div class="flex flex-wrap items-center gap-x-4">
            <label v-for="side in sides" :key="side" class="flex min-h-10 cursor-pointer items-center gap-2 text-sm text-gray-700">
                <input
                    type="checkbox"
                    :name="field + '_' + side"
                    :checked="checked(side)"
                    class="size-4 cursor-pointer rounded accent-purple-600 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-purple-600"
                    @change="toggle(side)"
                />
                {{ side === 'entry' ? 'Entry' : 'Exit' }}
            </label>
            <span v-if="scope === 'off' && !hasEnabledFlag" class="text-xs text-gray-500">Off</span>
        </div>
    </fieldset>
</template>

<script setup lang="ts">
import { computed } from 'vue';
import type { FilterScopes } from '@/types/app/Models/Backtest';

const props = withDefaults(defineProps<{ label: string; field: string; enabled?: boolean }>(), { enabled: undefined });
const scopes = defineModel<FilterScopes | null>({ required: true });
const emit = defineEmits<{ 'update:enabled': [enabled: boolean] }>();
const sides = ['entry', 'exit'] as const;
type Side = (typeof sides)[number];
const hasEnabledFlag = computed(() => props.enabled !== undefined);
const scope = computed(() => (props.enabled === false ? 'off' : (scopes.value?.[props.field] ?? 'both')));

function checked(side: Side): boolean {
    return scope.value === 'both' || scope.value === side;
}

function toggle(side: Side): void {
    const entry = side === 'entry' ? !checked('entry') : checked('entry');
    const exit = side === 'exit' ? !checked('exit') : checked('exit');
    const updated = { ...scopes.value };
    // Moving averages already store a separate enabled flag for each condition.
    if ((entry && exit) || (hasEnabledFlag.value && !entry && !exit)) {
        delete updated[props.field];
    } else {
        updated[props.field] = entry ? 'entry' : exit ? 'exit' : 'off';
    }
    scopes.value = Object.keys(updated).length ? updated : null;
    if (hasEnabledFlag.value) emit('update:enabled', entry || exit);
}
</script>
