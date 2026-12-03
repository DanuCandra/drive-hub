<script setup lang="ts">
import { computed, nextTick, reactive, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import UiMobileButton from './UiMobileButton.vue';
import UiMobilePasswordField from './UiMobilePasswordField.vue';
import UiMobileSheet from './UiMobileSheet.vue';
import { apiErrors, apiMessage } from '@/services/http';
import { useAuthStore } from '@/stores/auth';
import { useUiMobileStore } from '@/stores/ui-mobile';
import type { UiMobileRole } from '@/lib/ui-mobile-storage';

const props = defineProps<{ role: UiMobileRole; live?: boolean }>();
const open = defineModel<boolean>('open', { default: false });
const auth = props.live ? useAuthStore() : null;
const preview = props.live ? null : useUiMobileStore();
const fields = ['current', 'next', 'confirmation'] as const;
const passwords = reactive({ current: '', next: '', confirmation: '' });
const errors = reactive({ current: '', next: '', confirmation: '' });
const saving = ref(false);
const sheetOpen = computed({
    get: () => open.value,
    set: (value: boolean) => {
        if (!saving.value) open.value = value;
    },
});

watch(open, (isOpen) => {
    if (isOpen) return;
    for (const field of fields) {
        passwords[field] = '';
        errors[field] = '';
    }
});

async function focusInvalid(form: HTMLFormElement): Promise<void> {
    const invalid = fields.find((field) => errors[field]);
    if (!invalid) return;
    await nextTick();
    (form.elements.namedItem(invalid) as HTMLInputElement | null)?.focus();
}

async function submit(event: SubmitEvent): Promise<void> {
    if (!open.value || saving.value) return;
    const form = event.currentTarget as HTMLFormElement;
    errors.current = !passwords.current
        ? 'Isi kata sandi saat ini.'
        : preview && !preview.acceptsPassword(props.role, passwords.current)
          ? 'Kata sandi saat ini belum sesuai.'
          : '';
    errors.next = '';
    if ([...passwords.next].length < 8) errors.next = 'Gunakan minimal 8 karakter.';
    else if (new TextEncoder().encode(passwords.next).length > 72)
        errors.next = 'Kata sandi terlalu panjang.';
    else if (passwords.next === passwords.current) errors.next = 'Gunakan kata sandi yang berbeda.';
    errors.confirmation =
        passwords.next === passwords.confirmation && passwords.confirmation
            ? ''
            : 'Ulangi kata sandi baru dengan benar.';

    if (fields.some((field) => errors[field])) {
        await focusInvalid(form);
        return;
    }

    saving.value = true;
    try {
        if (auth) {
            await auth.changePassword(passwords.current, passwords.next, passwords.confirmation);
        } else if (!preview?.changePreviewPassword(props.role, passwords.current, passwords.next)) {
            return;
        }
        open.value = false;
        toast.success('Kata sandi diperbarui.', { id: 'ui-mobile-password' });
    } catch (reason) {
        const validation = apiErrors(reason);
        errors.current = validation.current_password?.[0] ?? '';
        errors.next = validation.password?.[0] ?? '';
        errors.confirmation = validation.password_confirmation?.[0] ?? '';
        if (!fields.some((field) => errors[field])) {
            toast.error(apiMessage(reason), { id: 'ui-mobile-password' });
        }
    } finally {
        saving.value = false;
        await focusInvalid(form);
    }
}
</script>

<template>
    <UiMobileSheet
        v-model:open="sheetOpen"
        title="Ganti kata sandi"
        description="Isi kata sandi saat ini dan kata sandi baru."
    >
        <form class="ui-mobile-form" :aria-busy="saving" novalidate @submit.prevent="submit">
            <UiMobilePasswordField
                v-model="passwords.current"
                name="current"
                :autocomplete="live ? 'current-password' : 'off'"
                label="Kata sandi saat ini"
                :error="errors.current"
                :disabled="saving"
                required
                @input="errors.current = ''"
            />
            <UiMobilePasswordField
                v-model="passwords.next"
                name="next"
                :autocomplete="live ? 'new-password' : 'off'"
                label="Kata sandi baru"
                hint="Minimal 8 karakter."
                :error="errors.next"
                :disabled="saving"
                required
                @input="
                    errors.next = '';
                    errors.confirmation = '';
                "
            />
            <UiMobilePasswordField
                v-model="passwords.confirmation"
                name="confirmation"
                :autocomplete="live ? 'new-password' : 'off'"
                label="Ulangi kata sandi baru"
                :error="errors.confirmation"
                :disabled="saving"
                required
                @input="errors.confirmation = ''"
            />
            <UiMobileButton type="submit" :loading="saving">Simpan kata sandi</UiMobileButton>
        </form>
    </UiMobileSheet>
</template>
