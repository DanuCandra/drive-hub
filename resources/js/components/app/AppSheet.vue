<script setup lang="ts">
import { watch } from 'vue';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';

defineProps<{ title: string; description: string }>();
const open = defineModel<boolean>('open', { default: false });
let previouslyFocused: HTMLElement | null = null;

watch(open, (value) => {
    if (value)
        previouslyFocused =
            document.activeElement instanceof HTMLElement ? document.activeElement : null;
});

function restoreFocus(event: Event): void {
    event.preventDefault();
    const activeElement = document.activeElement;
    if (
        activeElement instanceof HTMLElement &&
        activeElement !== document.body &&
        !activeElement.closest('[data-slot="sheet-content"]')
    )
        return;
    if (previouslyFocused?.isConnected) previouslyFocused.focus();
}
</script>

<template>
    <Sheet v-model:open="open">
        <SheetContent side="bottom" class="driver-sheet gap-0" @close-auto-focus="restoreFocus">
            <SheetHeader class="gap-2 px-6 pt-7 pb-5 text-left">
                <SheetTitle class="pr-10 text-xl font-medium">{{ title }}</SheetTitle>
                <SheetDescription class="text-sm leading-6">{{ description }}</SheetDescription>
            </SheetHeader>
            <div class="px-6 pb-7"><slot /></div>
        </SheetContent>
    </Sheet>
</template>
