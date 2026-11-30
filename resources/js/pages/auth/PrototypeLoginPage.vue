<script setup lang="ts">
import { nextTick, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { ArrowRight } from '@lucide/vue';
import AppBrand from '@/components/app/AppBrand.vue';
import DesignSystemButton from '@/components/app/DesignSystemButton.vue';
import PasswordField from '@/components/app/PasswordField.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useAuthStore } from '@/stores/auth';
import { isAdminDestination, signInDestination } from '@/lib/auth-navigation';
import { apiErrors, apiMessage } from '@/services/http';
import '../../../css/auth.css';
const auth = useAuthStore();
const router = useRouter();
const route = useRoute();
const nik = ref('');
const password = ref('');
const busy = ref(false);
const error = ref('');
const nikError = ref('');
const passwordError = ref('');
async function signIn(): Promise<void> {
    if (busy.value) return;
    error.value = '';
    nikError.value = '';
    passwordError.value = '';
    if (!nik.value.trim() || !password.value) {
        if (!nik.value.trim()) nikError.value = 'Isi NIK.';
        if (!password.value) passwordError.value = 'Isi kata sandi.';
        await nextTick();
        document.getElementById(!nik.value.trim() ? 'login-nik' : 'login-password')?.focus();
        return;
    }
    busy.value = true;
    try {
        await auth.signIn(nik.value, password.value);
        password.value = '';
        const destination = signInDestination(route.query.next, auth.account!.role);
        if (isAdminDestination(destination)) {
            window.location.assign(destination);
            return;
        }
        await router.replace(destination);
    } catch (reason) {
        const fields = apiErrors(reason);
        nikError.value = fields.nik?.[0] ?? '';
        error.value = Object.keys(fields).length ? '' : apiMessage(reason);
        passwordError.value = fields.password?.[0] ?? '';
        await nextTick();
        document.getElementById(passwordError.value ? 'login-password' : 'login-nik')?.focus();
    } finally {
        busy.value = false;
    }
}
</script>
<template>
    <div class="ds-preview portal-root drivehub-login">
        <a class="skip-link" href="#main-content">Lewati ke konten</a>
        <main id="main-content" class="ds-phone ds-login" tabindex="-1">
            <div class="login-photo" aria-hidden="true"></div>
            <header class="login-masthead">
                <AppBrand class="login-brand" stacked company-name="PT AST INDONESIA" />
            </header>
            <div class="ds-login-content login-body">
                <h1 class="sr-only">Masuk</h1>
                <form class="ds-login-form" novalidate :aria-busy="busy" @submit.prevent="signIn">
                    <p v-if="route.query.expired && !error" class="ds-section-note" role="status">
                        Sesi berakhir. Silakan masuk kembali.
                    </p>
                    <div class="ds-field">
                        <Label for="login-nik" class="ds-label">NIK</Label>
                        <Input
                            id="login-nik"
                            v-model="nik"
                            class="ds-input"
                            autocomplete="username"
                            autocapitalize="none"
                            :spellcheck="false"
                            maxlength="50"
                            :disabled="busy"
                            :aria-invalid="!!nikError"
                            :aria-describedby="nikError ? 'login-nik-error' : undefined"
                        />
                        <p v-if="nikError" id="login-nik-error" role="alert" class="ds-form-error">
                            {{ nikError }}
                        </p>
                    </div>
                    <PasswordField
                        id="login-password"
                        v-model="password"
                        label="Kata sandi"
                        autocomplete="current-password"
                        :disabled="busy"
                        :error="passwordError"
                    />
                    <p v-if="error" id="login-error" role="alert" class="ds-form-error">
                        {{ error }}
                    </p>
                    <DesignSystemButton class="ds-full-width" type="submit" :busy="busy">
                        {{ busy ? 'Memproses…' : 'Masuk'
                        }}<ArrowRight v-if="!busy" class="ds-icon" aria-hidden="true" />
                    </DesignSystemButton>
                </form>
            </div>
        </main>
    </div>
</template>
