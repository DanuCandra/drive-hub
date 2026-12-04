<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue';
import UiMobileGreeting from '@/components/app/UiMobileGreeting.vue';
import UiMobileHomeMotion from '@/components/app/UiMobileHomeMotion.vue';
import UiMobileState from '@/components/app/UiMobileState.vue';
import { useAuthStore } from '@/stores/auth';

const props = defineProps<{
    section: 'home' | 'service' | 'history';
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
            <UiMobileState
                state="empty"
                :title="portal === 'driver' ? 'Clock In belum tersedia' : 'Clock Out belum tersedia'"
            />
        </UiMobileHomeMotion>
    </section>
    <section v-else class="ui-mobile-standard">
        <UiMobileState
            state="empty"
            :title="section === 'service' ? 'Drive In belum tersedia' : 'Riwayat belum tersedia'"
        />
    </section>
</template>
