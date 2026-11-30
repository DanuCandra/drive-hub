<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { ChevronDown } from '@lucide/vue';
import {
    ComboboxRoot,
    ComboboxAnchor,
    ComboboxInput,
    ComboboxTrigger,
    ComboboxContent,
    ComboboxPortal,
    ComboboxItem,
} from 'reka-ui';
const props = defineProps<{
    id: string;
    label: string;
    options: {
        id: string;
        label: string;
        description?: string;
        searchText?: string;
        disabled?: boolean;
    }[];
    disabled?: boolean;
}>();
const model = defineModel<string>({ required: true });
const open = ref(false);
const query = ref('');
const selectedLabel = computed(
    () => props.options.find((option) => option.id === model.value)?.label ?? '',
);
const filtered = computed(() =>
    props.options.filter((option) =>
        [option.label, option.description, option.searchText]
            .filter(Boolean)
            .join(' ')
            .toLocaleLowerCase('id')
            .includes(query.value.trim().toLocaleLowerCase('id')),
    ),
);
watch(open, () => {
    query.value = open.value ? '' : selectedLabel.value;
});
watch(
    selectedLabel,
    () => {
        if (!open.value) query.value = selectedLabel.value;
    },
    { immediate: true },
);
function choose(value: unknown): void {
    model.value = typeof value === 'string' ? value : '';
    open.value = false;
    query.value = selectedLabel.value;
}
</script>
<template>
    <ComboboxRoot
        :model-value="model"
        v-model:open="open"
        :disabled="disabled"
        ignore-filter
        :reset-search-term-on-blur="false"
        :reset-search-term-on-select="false"
        open-on-focus
        open-on-click
        @update:model-value="choose"
    >
        <ComboboxAnchor class="relative">
            <ComboboxInput
                :id="id"
                :model-value="query"
                :disabled="disabled"
                :placeholder="`Pilih ${label}`"
                :aria-label="label"
                autocomplete="off"
                class="ds-input mobile-search-input"
                data-slot="input"
                @update:model-value="query = $event"
                @input="model = ''"
            />
            <ComboboxTrigger
                class="mobile-search-trigger"
                :disabled="disabled"
                :aria-label="`Buka pilihan ${label}`"
                ><ChevronDown class="ds-icon" :class="{ 'rotate-180': open }" aria-hidden="true"
            /></ComboboxTrigger>
        </ComboboxAnchor>
        <ComboboxPortal to=".ds-preview">
            <ComboboxContent
                position="popper"
                :side-offset="6"
                :collision-padding="16"
                class="mobile-search-options"
            >
                <ComboboxItem
                    v-for="option in filtered"
                    :key="option.id"
                    :value="option.id"
                    :disabled="option.disabled"
                    :text-value="option.label"
                    class="mobile-search-option"
                    ><span class="block">{{ option.label }}</span
                    ><span v-if="option.description" class="mobile-support block">{{
                        option.description
                    }}</span></ComboboxItem
                >
                <p v-if="!filtered.length" class="mobile-support p-4" role="status">
                    Tidak ada pilihan.
                </p>
            </ComboboxContent>
        </ComboboxPortal>
    </ComboboxRoot>
</template>
