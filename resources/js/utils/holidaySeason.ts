import { computed, onMounted, onUnmounted, readonly, shallowRef } from 'vue';

const startsAt = Date.parse('2026-12-09T00:00:00+05:30');
const endsAt = Date.parse('2027-01-03T00:00:00+05:30');
const preferenceKey = 'momo:holiday-hidden:2026';
const active = shallowRef(false);
const hidden = shallowRef(false);

export const holidaySeasonActive = readonly(active);
export const holidayEffectsHidden = readonly(hidden);
export const holidayEffectsEnabled = computed(() => active.value && !hidden.value);

export function setHolidayEffectsHidden(value: boolean) {
    hidden.value = value;
    try {
        if (value) window.localStorage.setItem(preferenceKey, '1');
        else window.localStorage.removeItem(preferenceKey);
    } catch {
        // The preference still applies to this visit when storage is unavailable.
    }
}

export function useHolidaySeasonClock() {
    let timer: number | undefined;

    function refresh() {
        window.clearTimeout(timer);
        const now = Date.now();
        active.value = now >= startsAt && now < endsAt;

        if (now < endsAt) {
            const nextBoundary = now < startsAt ? startsAt : endsAt;
            // A browser timeout accepts at most a signed 32-bit millisecond delay.
            timer = window.setTimeout(refresh, Math.min(nextBoundary - now, 2_147_483_647));
        }
    }

    function readPreference() {
        try {
            hidden.value = window.localStorage.getItem(preferenceKey) === '1';
        } catch {
            // Keep the current in-memory preference.
        }
    }

    function syncPreference(event: StorageEvent) {
        if (event.key === preferenceKey || event.key === null) readPreference();
    }

    onMounted(() => {
        readPreference();
        refresh();
        window.addEventListener('pageshow', refresh);
        window.addEventListener('storage', syncPreference);
        document.addEventListener('visibilitychange', refresh);
    });
    onUnmounted(() => {
        window.clearTimeout(timer);
        window.removeEventListener('pageshow', refresh);
        window.removeEventListener('storage', syncPreference);
        document.removeEventListener('visibilitychange', refresh);
    });
}
