<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { motion, useReducedMotion } from 'motion-v';
import { Check } from '@lucide/vue';
import UiMobileSheet from './UiMobileSheet.vue';
import { useUiMobileStore } from '@/stores/ui-mobile';
import type { UiMobileRole } from '@/lib/ui-mobile-storage';

const props = defineProps<{ portal: UiMobileRole }>();
const preview = useUiMobileStore();
const route = useRoute();
const router = useRouter();
const open = ref(false);
const reduced = useReducedMotion();
const options = ['driver', 'user'] as const;
const initials = computed(() =>
    preview.profiles[props.portal].name
        .split(' ')
        .map((part) => part[0])
        .slice(0, 2)
        .join(''),
);
async function choose(role: UiMobileRole): Promise<void> {
    open.value = false;
    await router.push({ name: `ui-mobile-${role}` });
}
watch(
    () => route.path,
    () => {
        open.value = false;
    },
);
</script>

<template>
    <motion.button
        type="button"
        class="ui-mobile-header-avatar"
        aria-label="Pilih portal"
        aria-haspopup="dialog"
        :aria-expanded="open"
        :while-press="reduced ? undefined : { scale: 0.92 }"
        @click="open = true"
        >{{ initials }}</motion.button
    >
    <UiMobileSheet
        v-model:open="open"
        title="Pilih portal"
        description="Buka portal Driver atau User."
    >
        <button
            v-for="role in options"
            :key="role"
            type="button"
            class="ui-mobile-choice"
            :aria-current="portal === role ? 'true' : undefined"
            @click="choose(role)"
        >
            <span class="ui-mobile-choice-avatar" aria-hidden="true">{{
                preview.profiles[role].name.slice(0, 1)
            }}</span><span
                ><strong>{{ preview.profiles[role].name }}</strong
                ><small>{{ role === 'driver' ? 'Driver' : 'User' }}</small></span
            ><Check :size="20" :style="{ opacity: portal === role ? 1 : 0 }" aria-hidden="true" />
        </button>
    </UiMobileSheet>
</template>
