import type { DriverOverview } from '@/types/driver';
import { DEMO_VEHICLES } from './driver-demo';
import { workflowFor } from '@/lib/trip-flow';
import { isAstLocation } from '@/lib/work-evidence';
import { demoAttendanceRules } from './attendance-demo';

export function prepareOperationalDemo(overview: DriverOverview): DriverOverview {
    const result = structuredClone(overview);
    if (result.workSession && !result.workSession.attendance)
        result.workSession.attendance = {
            kind: 'snapshot',
            reason: null,
            rules: demoAttendanceRules(result),
            clockInLocation: null,
            clockOutLocation: null,
        };
    result.fleet = DEMO_VEHICLES.map((vehicle, index) => ({
        ...vehicle,
        defaultDriverId: index === 0 ? result.driver.id : `driver-demo-${index}`,
        defaultDriverName:
            index === 0 ? result.driver.name : ['', 'Andi', 'Slamet', 'Rudi'][index]!,
        usedById:
            index === 0 && result.workSession && !result.workSession.clockOutAt
                ? result.driver.id
                : index === 2
                  ? 'driver-demo-2'
                  : null,
        usedByName:
            index === 0 && result.workSession && !result.workSession.clockOutAt
                ? result.driver.name
                : index === 2
                  ? 'Slamet'
                  : null,
        status:
            index === 3
                ? 'unavailable'
                : index === 2 ||
                    (index === 0 && result.workSession && !result.workSession.clockOutAt)
                  ? 'held'
                  : 'available',
        standbyLocation: index === 0 ? result.vehicleLocation : index === 1 ? 'AST 2' : 'AST 1',
        activity: index === 2 ? 'Cuci mobil' : index === 3 ? 'Servis' : '',
        activityStartedAt: index === 2 ? result.asOf : null,
        updatedAt: result.asOf,
    }));
    if (result.scenarioId === 'vehicle-pool')
        Object.assign(result.fleet[0]!, {
            status: 'held',
            usedById: 'driver-demo-andi',
            usedByName: 'Andi',
            activity: '',
        });
    if (result.scenarioId === 'vehicle-service')
        Object.assign(result.fleet[0]!, {
            status: 'unavailable',
            usedById: null,
            usedByName: null,
            activity: 'Servis/perbaikan',
        });
    result.trips = result.trips.map((trip) => {
        if (trip.completedAt) return trip;
        const workflow = workflowFor(trip, result);
        workflow.protocol = 'simple-v2';
        workflow.startRoles = isAstLocation(trip.origin) ? ['security'] : [];
        trip.startConfirmations = isAstLocation(trip.origin)
            ? [
                  {
                      actor: `Security ${trip.origin}`,
                      at:
                          trip.startConfirmations.find((item) => item.actor.startsWith('Security'))
                              ?.at ?? null,
                  },
              ]
            : [];
        trip.workflow = workflow;
        trip.endConfirmation.actor = isAstLocation(workflow.finalLocation)
            ? `Security ${workflow.finalLocation}`
            : 'Sopir';
        return trip;
    });
    return result;
}
