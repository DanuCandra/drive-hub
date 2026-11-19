<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
const props = withDefaults(
    defineProps<{
        id: string;
        label: string;
        options?: string[];
        optional?: boolean;
        emptyLabel?: string;
    }>(),
    { optional: false, emptyLabel: 'Tentukan nanti' },
);
const value = defineModel<string>({ required: true });
const options = computed(() => [
    ...new Set(
        (
            props.options ?? ['AST 1', 'AST 2', 'Rumah Management', 'Restoran', 'Tempat olahraga']
        ).filter(Boolean),
    ),
]);
const selected = computed({
    get: () =>
        options.value.includes(value.value) ? value.value : value.value ? '__custom' : '__empty',
    set: (next: string) => {
        value.value = next === '__custom' || next === '__empty' ? '' : next;
        custom.value = next === '__custom';
    },
});
const custom = ref(!!value.value && !options.value.includes(value.value));
watch(value, (next) => {
    if (next && !options.value.includes(next)) custom.value = true;
});
const choice = computed({
    get: () => (custom.value ? '__custom' : selected.value),
    set: (next: string) => {
        selected.value = next;
    },
});
</script>
<template>
    <div class="flex min-w-0 flex-col gap-2">
        <Label :for="id"
            >{{ label
            }}<span v-if="optional" class="font-normal text-muted-foreground">
                (opsional)</span
            ></Label
        >
        <Select v-model="choice"
            ><SelectTrigger :id="id" class="w-full min-w-0"
                ><SelectValue
                    :placeholder="
                        optional ? emptyLabel : 'Pilih atau tulis sendiri'
                    " /></SelectTrigger
            ><SelectContent
                ><SelectItem v-if="optional" value="__empty">{{ emptyLabel }}</SelectItem
                ><SelectItem v-for="option in options" :key="option" :value="option">{{
                    option
                }}</SelectItem
                ><SelectItem value="__custom">Tulis sendiri…</SelectItem></SelectContent
            ></Select
        >
        <Input
            v-if="custom"
            :id="`${id}-custom`"
            v-model="value"
            maxlength="160"
            :aria-label="`${label} — isian sendiri`"
            :placeholder="`Tulis ${label.toLowerCase()}`"
        />
    </div>
</template>
