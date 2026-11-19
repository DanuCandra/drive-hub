import { computed, watch } from 'vue';
import { useDemoSessionStore } from '@/stores/demo-session';
import { useDriverPortalStore } from '@/stores/driver-portal';
import { deriveDriverOverview } from '@/lib/driver-overview';

export function useDriverOverview() {
    const session = useDemoSessionStore();
    const portal = useDriverPortalStore();
    watch(
        () => session.driver?.id,
        (id) => {
            if (id) void portal.load(id);
        },
        { immediate: true },
    );
    const summary = computed(() =>
        portal.overview ? deriveDriverOverview(portal.overview) : null,
    );
    const retry = () => {
        if (session.driver) void portal.load(session.driver.id, true);
    };
    return { session, portal, summary, retry };
}
