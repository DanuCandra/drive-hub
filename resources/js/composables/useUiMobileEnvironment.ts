import { computed, onMounted, onUnmounted, ref } from 'vue';

export function useUiMobileEnvironment() {
    const offline = ref(false);
    const keyboardInset = ref(0);
    const visibleHeight = ref(0);
    const viewport = window.visualViewport;
    const touchViewport = window.matchMedia('(any-pointer: coarse)');
    let frame = 0;

    function updateConnection(): void {
        offline.value = !navigator.onLine;
    }

    function updateViewport(): void {
        if (frame) return;
        frame = window.requestAnimationFrame(() => {
            frame = 0;
            const focused = document.activeElement;
            const acceptsText = focused?.matches(
                '.ui-mobile textarea, .ui-mobile input:is([type="text"], [type="password"], [type="email"], [type="tel"], [type="search"])',
            );
            const inset =
                viewport && touchViewport.matches && acceptsText && viewport.scale === 1
                    ? Math.max(
                          0,
                          document.documentElement.clientHeight -
                              viewport.height -
                              viewport.offsetTop,
                      )
                    : 0;
            keyboardInset.value = inset >= 80 ? inset : 0;
            visibleHeight.value = keyboardInset.value && viewport ? viewport.height : 0;
        });
    }

    onMounted(() => {
        updateConnection();
        window.addEventListener('online', updateConnection);
        window.addEventListener('offline', updateConnection);
        viewport?.addEventListener('resize', updateViewport);
        viewport?.addEventListener('scroll', updateViewport);
        document.addEventListener('focusin', updateViewport);
        document.addEventListener('focusout', updateViewport);
    });
    onUnmounted(() => {
        window.removeEventListener('online', updateConnection);
        window.removeEventListener('offline', updateConnection);
        viewport?.removeEventListener('resize', updateViewport);
        viewport?.removeEventListener('scroll', updateViewport);
        document.removeEventListener('focusin', updateViewport);
        document.removeEventListener('focusout', updateViewport);
        window.cancelAnimationFrame(frame);
    });

    const viewportStyle = computed(() =>
        keyboardInset.value
            ? {
                  '--ui-keyboard-inset': `${keyboardInset.value}px`,
                  '--ui-visible-height': `${visibleHeight.value}px`,
              }
            : undefined,
    );

    return { offline, keyboardInset, viewportStyle };
}
