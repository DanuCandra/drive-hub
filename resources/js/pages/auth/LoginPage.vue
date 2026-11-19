<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { ArrowRight, Eye, EyeOff, LoaderCircle, KeyRound } from '@lucide/vue';
import AppBrand from '@/components/app/AppBrand.vue';
import AppSheet from '@/components/app/AppSheet.vue';
import DemoInfo from '@/components/app/DemoInfo.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { DEMO_CREDENTIALS } from '@/mocks/driver-demo';
import { safeDriverRedirect } from '@/router';
import { useDemoSessionStore } from '@/stores/demo-session';

const route = useRoute();
const router = useRouter();
const session = useDemoSessionStore();
const nik = ref('');
const password = ref('');
const showPassword = ref(false);
const busy = ref(false);
const submitted = ref(false);
const error = ref('');
const demoOpen = ref(false);
const nikError = computed(() => (submitted.value && !nik.value.trim() ? 'Masukkan NIK Anda.' : ''));
const passwordError = computed(() =>
    submitted.value && !password.value ? 'Masukkan kata sandi.' : '',
);

async function fillDemo(): Promise<void> {
    nik.value = DEMO_CREDENTIALS.nik;
    password.value = DEMO_CREDENTIALS.password;
    showPassword.value = false;
    submitted.value = false;
    error.value = '';
    demoOpen.value = false;
    await nextTick();
    document.getElementById('sign-in-button')?.focus();
}

async function signIn(): Promise<void> {
    if (busy.value) return;
    submitted.value = true;
    error.value = '';

    if (nikError.value || passwordError.value) {
        document.getElementById(nikError.value ? 'nik' : 'password')?.focus();
        return;
    }

    busy.value = true;
    try {
        await session.signIn({ nik: nik.value, password: password.value });
        password.value = '';
        await router.replace(safeDriverRedirect(route.query.redirect));
    } catch (reason) {
        error.value = reason instanceof Error ? reason.message : 'Belum bisa masuk. Coba lagi.';
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <div class="app-shell login-shell">
        <a class="skip-link" href="#main-content">Lewati ke konten</a>
        <header class="login-topbar"><AppBrand /><DemoInfo /></header>
        <main id="main-content" class="login-content" tabindex="-1">
            <div class="flex flex-col gap-2">
                <h1 class="text-[28px] font-medium leading-9 tracking-tight">Masuk</h1>
                <p class="text-base text-muted-foreground">Portal sopir</p>
            </div>

            <form
                class="mt-8 flex flex-col gap-5"
                novalidate
                :aria-busy="busy"
                @submit.prevent="signIn"
            >
                <div class="flex flex-col gap-2.5">
                    <Label for="nik">NIK</Label>
                    <Input
                        id="nik"
                        v-model="nik"
                        name="nik"
                        type="text"
                        autocomplete="username"
                        autocapitalize="characters"
                        spellcheck="false"
                        placeholder="Masukkan NIK"
                        :disabled="busy"
                        :aria-invalid="!!nikError || undefined"
                        :aria-describedby="nikError ? 'nik-error' : undefined"
                        @input="error = ''"
                    />
                    <p v-if="nikError" id="nik-error" class="text-xs text-destructive" role="alert">
                        {{ nikError }}
                    </p>
                </div>
                <div class="flex flex-col gap-2.5">
                    <Label for="password">Kata sandi</Label>
                    <div class="relative">
                        <Input
                            id="password"
                            v-model="password"
                            name="password"
                            :type="showPassword ? 'text' : 'password'"
                            autocomplete="current-password"
                            placeholder="Masukkan kata sandi"
                            class="pr-12"
                            :disabled="busy"
                            :aria-invalid="!!passwordError || undefined"
                            :aria-describedby="passwordError ? 'password-error' : undefined"
                            @input="error = ''"
                        />
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            class="absolute inset-y-0 right-1 my-auto"
                            :disabled="busy"
                            :aria-label="
                                showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'
                            "
                            :aria-pressed="showPassword"
                            @click="showPassword = !showPassword"
                        >
                            <component
                                :is="showPassword ? EyeOff : Eye"
                                class="size-[18px] text-muted-foreground"
                                aria-hidden="true"
                            />
                        </Button>
                    </div>
                    <p
                        v-if="passwordError"
                        id="password-error"
                        class="text-xs text-destructive"
                        role="alert"
                    >
                        {{ passwordError }}
                    </p>
                </div>
                <p
                    v-if="error"
                    class="rounded-md bg-destructive/5 px-3 py-2.5 text-sm leading-5 text-destructive"
                    role="alert"
                >
                    {{ error }}
                </p>
                <Button
                    id="sign-in-button"
                    type="submit"
                    class="mt-1 h-12 w-full justify-between px-4 text-sm"
                    :disabled="busy"
                >
                    {{ busy ? 'Sedang masuk…' : 'Masuk' }}
                    <LoaderCircle
                        v-if="busy"
                        class="size-[18px] motion-safe:animate-spin"
                        aria-hidden="true"
                    />
                    <ArrowRight v-else class="size-[18px]" aria-hidden="true" />
                </Button>
            </form>

            <div class="mt-6 flex items-center justify-between gap-3 border-t border-border pt-4">
                <span class="text-sm text-muted-foreground">Coba prototype</span>
                <Button variant="ghost" class="gap-2 px-2" :disabled="busy" @click="demoOpen = true"
                    ><KeyRound class="size-4" aria-hidden="true" /> Akun demo</Button
                >
            </div>
        </main>
        <footer class="login-footer">
            <span>PT AST Indonesia</span><span>Prototype · Tahap 1</span>
        </footer>

        <AppSheet
            v-model:open="demoOpen"
            title="Akun demo"
            description="Gunakan akun ini untuk mencoba portal sopir."
        >
            <dl
                class="mb-5 flex flex-col divide-y divide-border rounded-lg border border-border px-4"
            >
                <div class="flex items-center justify-between gap-3 py-3.5">
                    <dt class="text-sm text-muted-foreground">NIK</dt>
                    <dd class="text-sm font-medium">{{ DEMO_CREDENTIALS.nik }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3 py-3.5">
                    <dt class="text-sm text-muted-foreground">Kata sandi</dt>
                    <dd class="text-sm font-medium">{{ DEMO_CREDENTIALS.password }}</dd>
                </div>
            </dl>
            <Button class="w-full" @click="fillDemo"
                >Gunakan akun ini <ArrowRight class="size-4" aria-hidden="true"
            /></Button>
        </AppSheet>
    </div>
</template>
