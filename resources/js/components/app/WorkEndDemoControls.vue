<script setup lang="ts">
import { computed, ref } from 'vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Button } from '@/components/ui/button';
import { useDriverPortalStore } from '@/stores/driver-portal';
import { expectedEndRole, workComparison } from '@/lib/work-evidence';
const emit = defineEmits<{ applied: [] }>();
const portal = useDriverPortalStore();
const actor = ref('');
const error = ref('');
const pending = computed(
    () =>
        portal.overview?.workSession?.endRequestedAt &&
        !workComparison(portal.overview, portal.overview.workSession).end,
);
async function confirm(): Promise<void> {
    error.value = '';
    try {
        if (await portal.confirmWorkEnd(actor.value)) emit('applied');
    } catch (cause) {
        error.value = cause instanceof Error ? cause.message : 'Konfirmasi belum tercatat.';
    }
}
</script>
<template>
    <section
        v-if="pending && portal.overview"
        class="flex flex-col gap-3 border-b border-border pb-5"
        aria-label="Simulasi akhir sesi"
    >
        <h3 class="text-sm font-medium">
            Konfirmasi akhir · {{ expectedEndRole(portal.overview) }}
        </h3>
        <p class="text-[13px] leading-6 text-muted-foreground">
            Simulasi pihak lain. Cukup satu perwakilan; sopir tidak memberikan persetujuan ini atas
            nama penumpang.
        </p>
        <Label for="work-end-actor">Nama pemberi konfirmasi</Label>
        <Input
            id="work-end-actor"
            v-model="actor"
            maxlength="100"
            placeholder="Contoh: Bapak Adi"
        />
        <Button id="demo-work-end" variant="outline" :disabled="portal.saving" @click="confirm"
            >Simulasikan konfirmasi akhir sesi</Button
        >
        <p v-if="error" role="alert" class="text-sm text-destructive">{{ error }}</p>
    </section>
</template>
