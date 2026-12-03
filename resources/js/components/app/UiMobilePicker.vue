<script setup lang="ts">
import { computed, ref, useId, watch } from 'vue';
import { Check, ChevronDown, Search } from '@lucide/vue';
import { motion, useReducedMotion } from 'motion-v';
import UiMobileField from './UiMobileField.vue';
import UiMobileSheet from './UiMobileSheet.vue';

const props = withDefaults(
    defineProps<{
        label: string;
        options: readonly {
            value: string;
            label: string;
            description?: string;
            searchText?: string;
            preferred?: boolean;
            disabled?: boolean;
        }[];
        placeholder?: string;
        disabled?: boolean;
        error?: string;
        searchable?: boolean;
        searchPlaceholder?: string;
    }>(),
    {
        placeholder: 'Pilih',
        disabled: false,
        error: '',
        searchable: true,
        searchPlaceholder: 'Cari nama',
    },
);
const value = defineModel<string>({ default: '' });
const open = ref(false);
const search = ref('');
const id = useId();
const reduced = useReducedMotion();
const selected = computed(() => props.options.find((option) => option.value === value.value));
const filtered = computed(() => {
    const query = search.value.trim().toLocaleLowerCase('id-ID');
    return props.options.filter((option) =>
        `${option.label} ${option.description ?? ''} ${option.searchText ?? ''}`
            .toLocaleLowerCase('id-ID')
            .includes(query),
    );
});
watch(open, (isOpen) => {
    if (isOpen) search.value = '';
});
function choose(option: (typeof props.options)[number]): void {
    if (option.disabled) return;
    value.value = option.value;
    open.value = false;
}
</script>

<template>
    <div class="ui-mobile-field" :class="{ 'has-error': error, 'is-disabled': disabled }">
        <label :id="`${id}-label`" :for="id">{{ label }}</label>
        <motion.button
            :id="id"
            type="button"
            class="ui-mobile-picker-trigger"
            :disabled="disabled"
            :aria-labelledby="`${id}-label ${id}-value`"
            :aria-invalid="error ? true : undefined"
            :aria-describedby="error ? `${id}-message` : undefined"
            aria-haspopup="dialog"
            :aria-expanded="open"
            :while-press="disabled || reduced ? undefined : { scale: 0.985 }"
            @click="open = true"
        >
            <span :id="`${id}-value`" :class="{ 'is-placeholder': !selected }"
                >{{ selected?.label ?? placeholder
                }}<small v-if="selected?.preferred">Default</small></span
            >
            <motion.span
                class="ui-mobile-picker-chevron"
                aria-hidden="true"
                :animate="{ rotate: open ? 180 : 0 }"
                :transition="{ type: 'spring', bounce: 0, duration: reduced ? 0 : 0.25 }"
                ><ChevronDown :size="18"
            /></motion.span>
        </motion.button>
        <p v-if="error" :id="`${id}-message`" class="ui-mobile-field-message" aria-live="polite">
            {{ error }}
        </p>
    </div>
    <UiMobileSheet
        v-model:open="open"
        :title="`Pilih ${label.toLocaleLowerCase('id-ID')}`"
        :description="`Pilih ${label.toLocaleLowerCase('id-ID')}.`"
    >
        <UiMobileField
            v-if="searchable"
            v-model="search"
            :label="`Cari ${label.toLocaleLowerCase('id-ID')}`"
            type="search"
            :placeholder="searchPlaceholder"
            autocomplete="off"
            ><template #leading><Search :size="19" /></template
        ></UiMobileField>
        <div class="ui-mobile-picker-options" role="group" :aria-label="label">
            <button
                v-for="option in filtered"
                :key="option.value"
                type="button"
                class="ui-mobile-picker-option"
                :aria-pressed="value === option.value"
                :disabled="option.disabled"
                @click="choose(option)"
            >
                <span
                    ><strong>{{ option.label }}</strong
                    ><small v-if="option.description">{{ option.description }}</small></span
                >
                <span v-if="option.preferred" class="ui-mobile-default-label">Default</span>
                <Check
                    :size="20"
                    :style="{ opacity: value === option.value ? 1 : 0 }"
                    aria-hidden="true"
                />
            </button>
            <p v-if="!filtered.length" class="ui-mobile-picker-empty" role="status">
                Tidak ditemukan.
            </p>
        </div>
    </UiMobileSheet>
</template>
