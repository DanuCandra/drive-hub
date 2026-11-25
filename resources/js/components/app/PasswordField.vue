<script setup lang="ts">
import { ref } from 'vue';
import { Eye, EyeOff } from '@lucide/vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
const model = defineModel<string>({ required: true });
defineProps<{
    id: string;
    label: string;
    autocomplete: 'current-password' | 'new-password';
    disabled?: boolean;
    error?: string;
    note?: string;
}>();
const visible = ref(false);
</script>
<template>
    <div class="ds-field">
        <Label :for="id" class="ds-label">{{ label }}</Label>
        <div class="ds-password-control">
            <Input
                :id="id"
                v-model="model"
                class="ds-input ds-input--password"
                :type="visible ? 'text' : 'password'"
                :autocomplete="autocomplete"
                :disabled="disabled"
                :aria-invalid="!!error"
                :aria-describedby="error ? id + '-error' : note ? id + '-note' : undefined"
            />
            <button
                class="ds-icon-button ds-password-toggle"
                type="button"
                :aria-controls="id"
                :aria-label="
                    visible
                        ? 'Sembunyikan ' + label.toLowerCase()
                        : 'Tampilkan ' + label.toLowerCase()
                "
                :aria-pressed="visible"
                :disabled="disabled"
                @click="visible = !visible"
            >
                <EyeOff v-if="visible" class="ds-icon" aria-hidden="true" /><Eye
                    v-else
                    class="ds-icon"
                    aria-hidden="true"
                />
            </button>
        </div>
        <p v-if="error" :id="id + '-error'" class="ds-form-error" role="alert">{{ error }}</p>
        <p v-else-if="note" :id="id + '-note'" class="ds-section-note">{{ note }}</p>
    </div>
</template>
