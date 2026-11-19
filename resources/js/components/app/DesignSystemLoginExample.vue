<script setup lang="ts">
import { nextTick, onBeforeUnmount, ref } from 'vue';
import { ArrowRight, CircleAlert, Eye, EyeOff } from '@lucide/vue';
import AppBrand from './AppBrand.vue';
import DesignSystemButton from './DesignSystemButton.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

const emit = defineEmits<{ signedIn: [] }>();
const nik = ref('');
const password = ref('');
const showPassword = ref(false);
const busy = ref(false);
const error = ref('');
const form = ref<HTMLFormElement>();
let loginTimer: ReturnType<typeof setTimeout> | undefined;

async function signIn(): Promise<void> {
    if (busy.value) return;
    error.value = '';

    if (!nik.value.trim() || !password.value) {
        error.value = 'Isi NIK dan kata sandi terlebih dahulu.';
        await nextTick();
        form.value
            ?.querySelector<HTMLInputElement>(!nik.value.trim() ? '#ds-nik' : '#ds-password')
            ?.focus();
        return;
    }

    busy.value = true;
    loginTimer = setTimeout(async () => {
        busy.value = false;
        if (nik.value.trim().toUpperCase() !== 'DRV001' || password.value !== 'drivehub') {
            error.value = 'NIK atau kata sandi belum sesuai. Coba gunakan akun demo.';
            await nextTick();
            form.value?.querySelector<HTMLInputElement>('#ds-nik')?.focus();
            return;
        }
        emit('signedIn');
    }, 450);
}

function useDemoAccount(): void {
    nik.value = 'DRV001';
    password.value = 'drivehub';
    error.value = '';
}

onBeforeUnmount(() => clearTimeout(loginTimer));
</script>

<template>
    <div class="ds-phone ds-login">
        <header class="ds-app-header ds-login-header">
            <AppBrand class="ds-brand ds-brand--inverse" compact />
            <h1>Masuk ke DriveHub</h1>
            <p>Portal sopir AST Indonesia</p>
        </header>
        <div class="ds-login-content">
            <form
                ref="form"
                class="ds-login-form"
                novalidate
                :aria-busy="busy"
                @submit.prevent="signIn"
            >
                <div class="ds-field">
                    <Label for="ds-nik" class="ds-label">NIK</Label>
                    <Input
                        id="ds-nik"
                        v-model="nik"
                        class="ds-input"
                        name="username"
                        autocomplete="username"
                        placeholder="Masukkan NIK"
                        :disabled="busy"
                        :aria-invalid="!!error"
                        :aria-describedby="error ? 'ds-login-error' : undefined"
                    />
                </div>
                <div class="ds-field">
                    <Label for="ds-password" class="ds-label">Kata sandi</Label>
                    <div class="ds-password-control">
                        <Input
                            id="ds-password"
                            v-model="password"
                            class="ds-input ds-input--password"
                            name="password"
                            :type="showPassword ? 'text' : 'password'"
                            autocomplete="current-password"
                            placeholder="Masukkan kata sandi"
                            :disabled="busy"
                            :aria-invalid="!!error"
                            :aria-describedby="error ? 'ds-login-error' : undefined"
                        />
                        <button
                            type="button"
                            class="ds-icon-button ds-password-toggle"
                            :aria-label="
                                showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'
                            "
                            :aria-pressed="showPassword"
                            :disabled="busy"
                            @click="showPassword = !showPassword"
                        >
                            <EyeOff v-if="showPassword" class="ds-icon" aria-hidden="true" />
                            <Eye v-else class="ds-icon" aria-hidden="true" />
                        </button>
                    </div>
                </div>
                <p v-if="error" id="ds-login-error" class="ds-form-error" role="alert">
                    <CircleAlert class="ds-small-icon" aria-hidden="true" />{{ error }}
                </p>
                <DesignSystemButton type="submit" class="ds-full-width" :busy="busy">
                    {{ busy ? 'Memproses…' : 'Masuk' }}
                    <ArrowRight v-if="!busy" class="ds-icon" aria-hidden="true" />
                </DesignSystemButton>
                <DesignSystemButton
                    tone="quiet"
                    class="ds-full-width"
                    :disabled="busy"
                    @click="useDemoAccount"
                >
                    Gunakan akun demo
                </DesignSystemButton>
            </form>
        </div>
        <footer class="ds-login-footer">
            <span>PT AST Indonesia</span><span>Data contoh</span>
        </footer>
    </div>
</template>
