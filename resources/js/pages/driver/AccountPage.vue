<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import { ChevronRight, CircleHelp, LogOut, RotateCcw } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import PageHeader from '@/components/app/PageHeader.vue';
import AppSheet from '@/components/app/AppSheet.vue';
import VehicleAvailabilityCard from '@/components/app/VehicleAvailabilityCard.vue';
import { useDemoSessionStore } from '@/stores/demo-session';
import { useDriverPortalStore } from '@/stores/driver-portal';
import { DEMO_VEHICLES } from '@/mocks/driver-demo';
import { useDriverOverview } from '@/composables/useDriverOverview';

const session = useDemoSessionStore();
const portal = useDriverPortalStore();
useDriverOverview();
const profile = computed(() => portal.overview?.driver ?? session.driver);
const router = useRouter();
const action = ref<'logout' | 'reset' | null>(null);
const helpOpen = ref(false);
const confirmOpen = computed({
    get: () => action.value !== null,
    set: (value: boolean) => {
        if (!value) action.value = null;
    },
});
const vehicle = computed(() =>
    DEMO_VEHICLES.find((item) => item.id === profile.value?.defaultVehicleId),
);
const defaultFleet = computed(() =>
    portal.overview?.fleet?.find((item) => item.id === profile.value?.defaultVehicleId),
);

async function leaveDemo(): Promise<void> {
    action.value = null;
    portal.reset();
    session.signOut();
    await router.replace({ name: 'demo-login' });
}
</script>

<template>
    <div class="flex flex-col gap-7">
        <PageHeader title="Akun" subtitle="Profil sopir" />
        <section
            class="flex items-center gap-4 rounded-lg bg-secondary/60 px-5 py-5"
            aria-label="Profil akun demo"
        >
            <span
                class="flex size-12 shrink-0 items-center justify-center rounded-full bg-white text-base font-medium"
                >{{ profile?.initials }}</span
            >
            <div class="flex min-w-0 flex-col gap-1.5">
                <h2 class="text-base font-medium">{{ profile?.name }}</h2>
                <span class="flex items-center gap-2 text-xs text-muted-foreground"
                    >{{ profile?.nik }}<span aria-hidden="true">·</span>Sopir<Badge
                        variant="outline"
                        class="rounded-sm font-normal"
                        >Demo</Badge
                    ></span
                >
            </div>
        </section>
        <section class="flex flex-col gap-3" aria-labelledby="assignment-heading">
            <h2 id="assignment-heading" class="section-heading">Penempatan</h2>
            <dl class="detail-list rounded-lg border border-border px-4">
                <div>
                    <dt>Lokasi</dt>
                    <dd>{{ profile?.location.name }}</dd>
                </div>
                <div>
                    <dt>Shift</dt>
                    <dd>{{ profile?.shift.name }} · {{ profile?.shift.startsAt }}</dd>
                </div>
                <div>
                    <dt>Kendaraan default</dt>
                    <dd>{{ vehicle?.code }}</dd>
                </div>
                <div>
                    <dt>Nomor polisi</dt>
                    <dd>{{ vehicle?.plate }}</dd>
                </div>
            </dl>
            <p
                v-if="defaultFleet?.usedById && defaultFleet.usedById !== profile?.id"
                class="text-[13px] leading-6"
            >
                Kendaraan default sedang digunakan {{ defaultFleet.usedByName }}. Anda dapat memilih
                kendaraan pengganti.
            </p>
        </section>
        <p v-if="defaultFleet?.status === 'unavailable'" class="text-[13px] leading-6 break-words">
            Kendaraan default tidak dapat dipakai: {{ defaultFleet.activity }}. Pilih kendaraan
            pengganti yang tersedia.
        </p>
        <VehicleAvailabilityCard />
        <section class="flex flex-col gap-3" aria-labelledby="demo-settings-heading">
            <h2 id="demo-settings-heading" class="section-heading">Pengaturan demo</h2>
            <div class="overflow-hidden rounded-lg border border-border">
                <button class="menu-row w-full" @click="helpOpen = true">
                    <CircleHelp class="size-5 stroke-[1.5]" aria-hidden="true" /><span
                        class="flex-1 text-left"
                        >Bantuan</span
                    ><ChevronRight
                        class="size-4 text-muted-foreground"
                        aria-hidden="true"
                    /></button
                ><button class="menu-row w-full border-t border-border" @click="action = 'reset'">
                    <RotateCcw class="size-5 stroke-[1.5]" aria-hidden="true" /><span
                        class="flex-1 text-left"
                        >Reset demo</span
                    ><ChevronRight class="size-4 text-muted-foreground" aria-hidden="true" />
                </button>
            </div>
        </section>
        <Button variant="outline" class="w-full justify-start gap-3" @click="action = 'logout'"
            ><LogOut class="size-[18px]" aria-hidden="true" />Keluar</Button
        >
        <p class="pb-1 text-center text-xs text-muted-foreground">AST DriveHub · Demo sopir</p>
    </div>
    <AppSheet
        v-model:open="confirmOpen"
        :title="action === 'reset' ? 'Reset demo?' : 'Keluar dari akun?'"
        :description="
            action === 'reset'
                ? 'Anda akan keluar dan sesi demo di browser ini dihapus.'
                : 'Anda dapat masuk kembali dengan akun demo.'
        "
        ><div class="flex flex-col gap-3">
            <Button
                :variant="action === 'reset' ? 'destructive' : 'default'"
                class="w-full"
                @click="leaveDemo"
                >{{ action === 'reset' ? 'Reset demo' : 'Keluar' }}</Button><Button
                variant="outline"
                class="w-full"
                @click="action = null"
                >Batal</Button
            >
        </div></AppSheet
    >
    <AppSheet v-model:open="helpOpen" title="Bantuan" description="Panduan singkat prototype sopir."
        ><div class="flex flex-col gap-4 text-sm leading-6">
            <p>
                Gunakan menu bawah untuk berpindah halaman. Pilih kondisi presentasi melalui tombol
                Demo di atas.
            </p>
            <p class="text-muted-foreground">
                Absensi dan Trip memakai waktu serta lokasi simulasi. Konfirmasi pihak lain tersedia
                di Demo → Trip. Reset demo menghapus data contoh lokal lalu kembali ke login.
            </p>
            <Button class="mt-1 w-full" @click="helpOpen = false">Mengerti</Button>
        </div></AppSheet
    >
</template>
