<script setup lang="ts">
import { computed } from 'vue';
import UiMobileHomeMotion from './UiMobileHomeMotion.vue';

const props = defineProps<{ name: string; now: Date }>();
const displayName = computed(() => props.name.trim());
const nameSize = computed(() => {
    const length = [...displayName.value].length;
    if (length > 30) return 'compact';
    if (length > 18) return 'medium';
    return undefined;
});
const dateFormat = new Intl.DateTimeFormat('id-ID', {
    timeZone: 'Asia/Jakarta',
    weekday: 'short',
    day: 'numeric',
    month: 'short',
});
const timeFormat = new Intl.DateTimeFormat('id-ID', {
    timeZone: 'Asia/Jakarta',
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
    hourCycle: 'h23',
});
const hourFormat = new Intl.DateTimeFormat('id-ID', {
    timeZone: 'Asia/Jakarta',
    hour: 'numeric',
    hourCycle: 'h23',
});
const greeting = computed(() => {
    const hour = Number(hourFormat.format(props.now));
    if (hour < 11) return 'Selamat pagi';
    if (hour < 15) return 'Selamat siang';
    if (hour < 18) return 'Selamat sore';
    return 'Selamat malam';
});
</script>

<template>
    <div class="ui-mobile-hero">
        <UiMobileHomeMotion area="greeting" class="ui-mobile-greeting">
            <div class="ui-mobile-greeting-full-name">
                <p>{{ greeting }},</p>
                <h1 :data-name-size="nameSize">{{ displayName }}</h1>
            </div>
            <div class="ui-mobile-greeting-clock">
                <time :datetime="now.toISOString()">{{ dateFormat.format(now) }}</time>
                <span>{{ timeFormat.format(now) }} WIB</span>
            </div>
        </UiMobileHomeMotion>
    </div>
</template>
