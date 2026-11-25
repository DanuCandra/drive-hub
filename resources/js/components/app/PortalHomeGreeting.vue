<script setup lang="ts">
import { computed, onMounted, onBeforeUnmount, ref } from 'vue';
import { portalClock } from '@/lib/portal-clock';

defineProps<{ name: string; heading?: boolean }>();
const now = ref(new Date());
const clock = computed(() => portalClock(now.value));
const tick = () => {
    now.value = new Date();
};
let timer: ReturnType<typeof setInterval> | undefined;
onMounted(() => {
    tick();
    timer = setInterval(tick, 1000);
    document.addEventListener('visibilitychange', tick);
});
onBeforeUnmount(() => {
    clearInterval(timer);
    document.removeEventListener('visibilitychange', tick);
});
</script>

<template>
    <header class="portal-home-greeting">
        <div class="portal-greeting-row">
            <component :is="heading ? 'h1' : 'p'" :class="{ 'portal-page-title': heading }">
                {{ clock.greeting }}<template v-if="name">, {{ name }}</template>
            </component>
            <slot />
        </div>
        <div class="portal-date-clock">
            <time :datetime="now.toISOString()">{{ clock.date }}</time>
            <time :datetime="now.toISOString()" aria-live="off"
                >{{ clock.time }} <span>WIB</span></time
            >
        </div>
    </header>
</template>
