<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import { useRouter } from 'vue-router';
import { LogOut, ChevronDown } from '@lucide/vue';
import PasswordField from '@/components/app/PasswordField.vue';
import DesignSystemButton from '@/components/app/DesignSystemButton.vue';
import AccountProfileSummary from '@/components/app/AccountProfileSummary.vue';
import { useAuthStore } from '@/stores/auth';
import { apiErrors, apiMessage } from '@/services/http';
const auth = useAuthStore();
const router = useRouter();
const current = ref('');
const password = ref('');
const confirmation = ref('');
const saving = ref(false);
const leaving = ref(false);
const expanded = ref(false);
const error = ref('');
const fields = ref<Record<string, string[]>>({});
const success = ref('');
const roleLabel = computed(
    () =>
        ({ driver: 'Driver', user: 'User', ga: 'General Affairs', it: 'Administrator IT' })[
            auth.account!.role
        ],
);
async function save(): Promise<void> {
    if (saving.value || leaving.value) return;
    saving.value = true;
    error.value = '';
    success.value = '';
    fields.value = {};
    try {
        await auth.changePassword(current.value, password.value, confirmation.value);
        current.value = '';
        password.value = '';
        confirmation.value = '';
        success.value = 'Kata sandi diperbarui.';
    } catch (reason) {
        fields.value = apiErrors(reason);
        if (!Object.keys(fields.value).length) error.value = apiMessage(reason);
        await nextTick();
        document
            .getElementById(fields.value.current_password ? 'current-password' : 'new-password')
            ?.focus();
    } finally {
        saving.value = false;
    }
}
async function signOut(): Promise<void> {
    if (saving.value || leaving.value) return;
    leaving.value = true;
    error.value = '';
    try {
        await auth.signOut();
        await router.replace('/login');
    } catch (reason) {
        error.value = apiMessage(reason);
    } finally {
        leaving.value = false;
    }
}
</script>
<template>
    <div class="portal-stack auth-account" v-if="auth.account">
        <section class="auth-identity">
            <h2 class="ds-user-name">{{ auth.account.name }}</h2>
            <dl class="auth-details">
                <div>
                    <dt>NIK</dt>
                    <dd>{{ auth.account.nik }}</dd>
                </div>
                <div>
                    <dt>Role</dt>
                    <dd>{{ roleLabel }}</dd>
                </div>
            </dl>
        </section>
        <AccountProfileSummary v-if="['driver', 'user'].includes(auth.account.role)" />
        <details
            class="auth-password-panel"
            :open="expanded"
            @toggle="expanded = ($event.target as HTMLDetailsElement).open"
        >
            <summary>Ganti kata sandi<ChevronDown class="ds-icon" aria-hidden="true" /></summary>
            <form class="portal-stack" novalidate :aria-busy="saving" @submit.prevent="save">
                <PasswordField
                    id="current-password"
                    v-model="current"
                    label="Kata sandi saat ini"
                    autocomplete="current-password"
                    :disabled="saving || leaving"
                    :error="fields.current_password?.[0]"
                />
                <PasswordField
                    id="new-password"
                    v-model="password"
                    label="Kata sandi baru"
                    autocomplete="new-password"
                    note="Minimal 8 karakter."
                    :disabled="saving || leaving"
                    :error="fields.password?.[0]"
                />
                <PasswordField
                    id="confirm-password"
                    v-model="confirmation"
                    label="Ulangi kata sandi baru"
                    autocomplete="new-password"
                    :disabled="saving || leaving"
                    :error="fields.password_confirmation?.[0]"
                />
                <DesignSystemButton type="submit" :busy="saving" :disabled="leaving"
                    >Simpan kata sandi</DesignSystemButton
                >
            </form>
        </details>
        <p v-if="success" role="status" class="auth-success">{{ success }}</p>
        <p v-if="error" role="alert" class="ds-form-error">{{ error }}</p>
        <DesignSystemButton
            class="ds-full-width"
            :busy="leaving"
            :disabled="saving"
            @click="signOut"
            ><LogOut class="ds-icon" aria-hidden="true" />Keluar</DesignSystemButton
        >
    </div>
</template>
