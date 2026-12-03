<script setup lang="ts">
import { AnimatePresence, motion, useDragControls, useReducedMotion } from 'motion-v';
import {
    DialogRoot,
    DialogPortal,
    DialogOverlay,
    DialogContent,
    DialogTitle,
    DialogDescription,
    DialogClose,
} from 'reka-ui';
import { X } from '@lucide/vue';

defineProps<{ title: string; description: string }>();
const open = defineModel<boolean>('open', { default: false });
const controls = useDragControls();
const reduced = useReducedMotion();

function release(
    _event: PointerEvent,
    info: { offset: { y: number }; velocity: { y: number } },
): void {
    const projected = info.offset.y + ((info.velocity.y / 1000) * 0.998) / (1 - 0.998);
    if (info.offset.y > 0 && projected > 140) open.value = false;
}
</script>

<template>
    <DialogRoot v-model:open="open">
        <DialogPortal to="#ui-mobile-layer-root" defer force-mount>
            <AnimatePresence>
                <DialogOverlay v-if="open" key="overlay" as-child force-mount>
                    <motion.div
                        class="ui-mobile-scrim"
                        :initial="{ opacity: 0 }"
                        :animate="{ opacity: 1 }"
                        :exit="{ opacity: 0 }"
                        :transition="{ duration: reduced ? 0.12 : 0.18 }"
                    />
                </DialogOverlay>
                <DialogContent v-if="open" key="sheet" as-child force-mount>
                    <motion.div
                        class="ui-mobile-sheet"
                        :initial="{ y: reduced ? 0 : '100%', opacity: reduced ? 0 : 1 }"
                        :animate="{ y: 0, opacity: 1 }"
                        :exit="{ y: reduced ? 0 : '100%', opacity: reduced ? 0 : 1 }"
                        :transition="
                            reduced
                                ? { type: 'tween', duration: 0.12, ease: 'easeOut' }
                                : { type: 'spring', bounce: 0, duration: 0.35 }
                        "
                        :drag="reduced ? false : 'y'"
                        :drag-controls="controls"
                        :drag-listener="false"
                        :drag-constraints="{ top: 0, bottom: 0 }"
                        :drag-elastic="{ top: 0.04, bottom: 0.8 }"
                        :drag-transition="{ bounceStiffness: 500, bounceDamping: 38 }"
                        drag-snap-to-origin
                        @drag-end="release"
                    >
                        <div
                            class="ui-mobile-sheet-handle"
                            aria-hidden="true"
                            @pointerdown="!reduced && controls.start($event)"
                        >
                            <span />
                        </div>
                        <div class="ui-mobile-sheet-heading">
                            <DialogTitle>{{ title }}</DialogTitle><DialogClose
                                class="ui-mobile-icon-button"
                                aria-label="Tutup"
                                ><X :size="20" aria-hidden="true"
                            /></DialogClose>
                        </div>
                        <DialogDescription class="ui-mobile-sr-only">{{
                            description
                        }}</DialogDescription>
                        <slot />
                    </motion.div>
                </DialogContent>
            </AnimatePresence>
        </DialogPortal>
    </DialogRoot>
</template>
