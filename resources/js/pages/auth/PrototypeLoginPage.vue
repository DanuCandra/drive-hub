<script setup lang="ts">
import { nextTick, ref } from 'vue';
import { useRouter } from 'vue-router';
import { ArrowRight, Eye, EyeOff } from '@lucide/vue';
import AppBrand from '@/components/app/AppBrand.vue';
import DesignSystemButton from '@/components/app/DesignSystemButton.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { prototypeAccounts } from '@/mocks/prototype';
import { usePrototypeStore } from '@/stores/prototype';
import { roleHome } from '@/lib/prototype-navigation';

const store = usePrototypeStore();
const router = useRouter();
const login = ref('');
const password = ref('');
const demoAccount = ref('DRV001');
const showPassword = ref(false);
const busy = ref(false);
const error = ref('');
function fillDemo(): void {
    login.value = demoAccount.value;
    password.value = 'drivehub';
    error.value = '';
}
async function signIn(): Promise<void> {
    if (busy.value) return;
    error.value = '';
    if (!login.value.trim() || !password.value) {
        error.value = 'Isi ID akun dan kata sandi terlebih dahulu.';
        await nextTick();
        document.getElementById(!login.value.trim() ? 'portal-login' : 'portal-password')?.focus();
        return;
    }
    busy.value = true;
    try {
        await store.signIn(login.value, password.value);
        password.value = '';
        await router.replace(roleHome(store.account!.role));
    } catch (reason) {
        error.value = reason instanceof Error ? reason.message : 'Belum bisa masuk. Coba lagi.';
        await nextTick();
        document.getElementById('portal-login')?.focus();
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <div class="ds-preview portal-root">
        <a class="skip-link" href="#main-content">Lewati ke konten</a>
        <main id="main-content" class="ds-phone ds-login" tabindex="-1">
            <header class="ds-app-header ds-login-header">
                <AppBrand class="ds-brand ds-brand--inverse" compact />
                <h1>Masuk ke DriveHub</h1>
                <p>Layanan sopir AST Indonesia</p>
            </header>
            <div class="ds-login-content">
                <form class="ds-login-form" novalidate :aria-busy="busy" @submit.prevent="signIn">
                    <div class="ds-field">
                        <Label for="portal-login" class="ds-label">ID akun</Label
                        ><Input
                            id="portal-login"
                            v-model="login"
                            class="ds-input"
                            autocomplete="username"
                            placeholder="Masukkan ID akun"
                            :disabled="busy"
                            :aria-invalid="!!error"
                            :aria-describedby="error ? 'portal-login-error' : undefined"
                        />
                    </div>
                    <div class="ds-field">
                        <Label for="portal-password" class="ds-label">Kata sandi</Label>
                        <div class="ds-password-control">
                            <Input
                                id="portal-password"
                                v-model="password"
                                class="ds-input ds-input--password"
                                :type="showPassword ? 'text' : 'password'"
                                autocomplete="current-password"
                                placeholder="Masukkan kata sandi"
                                :disabled="busy"
                                :aria-invalid="!!error"
                                :aria-describedby="error ? 'portal-login-error' : undefined"
                            />
                            <button
                                class="ds-icon-button ds-password-toggle"
                                type="button"
                                :aria-label="
                                    showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'
                                "
                                :aria-pressed="showPassword"
                                :disabled="busy"
                                @click="showPassword = !showPassword"
                            >
                                <EyeOff
                                    v-if="showPassword"
                                    class="ds-icon"
                                    aria-hidden="true"
                                /><Eye v-else class="ds-icon" aria-hidden="true" />
                            </button>
                        </div>
                    </div>
                    <p v-if="error" id="portal-login-error" role="alert" class="ds-form-error">
                        {{ error }}
                    </p>
                    <DesignSystemButton class="ds-full-width" type="submit" :busy="busy"
                        >{{ busy ? 'Memproses…' : 'Masuk'
                        }}<ArrowRight v-if="!busy" class="ds-icon" aria-hidden="true"
                    /></DesignSystemButton>
                    <details class="portal-demo-details">
                        <summary>Kontrol simulasi</summary>
                        <div class="portal-stack">
                            <Label for="demo-account" class="ds-label">Pilih akun contoh</Label
                            ><select
                                id="demo-account"
                                v-model="demoAccount"
                                class="portal-select"
                                :disabled="busy"
                            >
                                <option v-for="a in prototypeAccounts" :key="a.id" :value="a.login">
                                    {{ a.login }} · {{ a.name }}
                                </option>
                            </select>
                            <DesignSystemButton tone="secondary" :disabled="busy" @click="fillDemo"
                                >Gunakan akun ini</DesignSystemButton
                            >
                            <p class="ds-section-note">Kata sandi: drivehub.</p>
                        </div>
                    </details>
                </form>
            </div>
            <footer class="ds-login-footer">
                <span>PT AST Indonesia</span>
            </footer>
        </main>
    </div>
</template>
