<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue';
import UiMobileDriverClockIn from '@/components/app/UiMobileDriverClockIn.vue';
import UiMobileDriverReturn from '@/components/app/UiMobileDriverReturn.vue';
import UiMobileGreeting from '@/components/app/UiMobileGreeting.vue';
import UiMobileHomeMotion from '@/components/app/UiMobileHomeMotion.vue';
import UiMobileUserClockOut from '@/components/app/UiMobileUserClockOut.vue';
import { useAuthStore } from '@/stores/auth';

const props = defineProps<{
    section: 'home' | 'service';
    portal: 'driver' | 'user';
}>();
const auth = useAuthStore();
const now = ref(new Date());
let clock: ReturnType<typeof setInterval> | undefined;

onMounted(() => {
    if (props.section === 'home') clock = setInterval(() => (now.value = new Date()), 1000);
});
onUnmounted(() => clearInterval(clock));
</script>

<template>
    <section v-if="section === 'home'" class="ui-mobile-dashboard">
        <UiMobileGreeting :name="auth.account?.name ?? 'DriveHub'" :now="now" />
        <UiMobileHomeMotion area="content" class="ui-mobile-dashboard-content">
            <UiMobileDriverClockIn v-if="portal === 'driver'" />
            <UiMobileUserClockOut v-else />
        </UiMobileHomeMotion>
    </section>
    <section v-else-if="portal === 'driver'" class="ui-mobile-standard">
        <UiMobileDriverReturn />
    </section>
</template>
