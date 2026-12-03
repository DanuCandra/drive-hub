<script setup lang="ts">
import { useId } from 'vue';

defineOptions({ inheritAttrs: false });
withDefaults(
    defineProps<{
        label: string;
        type?: 'text' | 'password' | 'search' | 'email' | 'tel' | 'date';
        multiline?: boolean;
        error?: string;
        hint?: string;
        disabled?: boolean;
    }>(),
    { type: 'text', multiline: false, error: '', hint: '', disabled: false },
);
const value = defineModel<string>({ default: '' });
const id = useId();
function input(event: Event): void {
    value.value = (event.target as HTMLInputElement | HTMLTextAreaElement).value;
}
</script>

<template>
    <div class="ui-mobile-field" :class="{ 'has-error': error, 'is-disabled': disabled }">
        <label :for="id">{{ label }}</label>
        <div class="ui-mobile-field-control">
            <span v-if="$slots.leading" class="ui-mobile-field-leading" aria-hidden="true"
                ><slot name="leading"
            /></span>
            <textarea
                v-if="multiline"
                :id="id"
                v-bind="$attrs"
                :value="value"
                :disabled="disabled"
                :aria-invalid="error ? true : undefined"
                :aria-describedby="error || hint ? `${id}-message` : undefined"
                rows="3"
                @input="input"
            />
            <input
                v-else
                :id="id"
                v-bind="$attrs"
                :type="type"
                :value="value"
                :disabled="disabled"
                :aria-invalid="error ? true : undefined"
                :aria-describedby="error || hint ? `${id}-message` : undefined"
                @input="input"
            />
            <slot name="trailing" />
        </div>
        <p
            v-if="error || hint"
            :id="`${id}-message`"
            class="ui-mobile-field-message"
            :aria-live="error ? 'polite' : undefined"
        >
            {{ error || hint }}
        </p>
    </div>
</template>
