<script setup lang="ts">
import { ref, watch } from 'vue';
import { Eye, EyeOff } from '@lucide/vue';
import UiMobileButton from './UiMobileButton.vue';
import UiMobileField from './UiMobileField.vue';

defineOptions({ inheritAttrs: false });
defineProps<{ label: string; error?: string; hint?: string; disabled?: boolean }>();
const value = defineModel<string>({ default: '' });
const visible = ref(false);
watch(value, (next) => {
    if (!next) visible.value = false;
});
</script>

<template>
    <UiMobileField
        v-model="value"
        v-bind="$attrs"
        :label="label"
        :type="visible ? 'text' : 'password'"
        :error="error"
        :hint="hint"
        :disabled="disabled"
        :spellcheck="false"
        autocapitalize="none"
    >
        <template #trailing>
            <UiMobileButton
                class="ui-mobile-password-toggle"
                variant="quiet"
                icon
                :aria-label="`Tampilkan ${label.toLocaleLowerCase('id-ID')}`"
                :aria-pressed="visible"
                :disabled="disabled"
                @click="visible = !visible"
            >
                <EyeOff v-if="visible" :size="20" aria-hidden="true" />
                <Eye v-else :size="20" aria-hidden="true" />
            </UiMobileButton>
        </template>
    </UiMobileField>
</template>
