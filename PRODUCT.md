# AST DriveHub

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

PT AST Indonesia's Drivers use a mobile web portal for their daily pickup/drop-off service and work-session evidence. User/Management accounts represent the people served and confirm their own boarding/drop-off events. GA reviews service evidence and recognized work time; IT administers the system. GA and IT use a separate desktop dashboard whose template will be supplied by the project owner.

## Product Purpose

Make the daily Driver work-session flow understandable and reviewable through a connected frontend prototype before production implementation. Presentation success means the manager can follow the same service session across Driver, User, and review views and identify business rules still awaiting a decision.

## Positioning

V5 automatic start/end times come from actual User boarding/drop-off confirmations. AST subtracts the outbound travel standard at start and adds the return standard at end; MESS uses the actual confirmation times directly, without an extra 15 minutes. Schedule references, raw evidence, automatic results and reviewed time remain distinct; there is no per-Trip timer.

## Operating Context

- The vehicle originates from AST or Mess/Management residence. A Driver has a default vehicle and default User; both are prefilled and can be changed when choosing the service.
- One work session contains morning and return-home service events and may cross midnight. Morning drop-off at AST does not close the workday.
- Berangkat is attendance start; Pulang is attendance end. Each phase serves one User in this demo and the two Users can differ. Return calculations snapshot the return User's own standard. Several Users within one phase remain undecided.
- Home offers Pilih layanan before showing the setup form. Selecting a User immediately displays the GA pickup schedule and planned AST departure; actual attendance still requires User boarding. An actual 05:55 boarding minus 30 minutes gives 05:25, independent of the 06:00 scheduled pickup.
- Driver does not choose a service date. Creation uses today's Jakarta date automatically; return belongs to the same session even after midnight. Dates remain visible in summaries and history.
- There is no confirmation of Driver arrival or morning drop-off. Return drop-off at MESS directly ends attendance; AST adds the return standard without requiring a separate Driver-arrived-AST confirmation.
- Optional Driver notes separately describe departure/start and return/end exceptions for GA review. Notes alone never change calculated time. GA corrections retain evidence, calculated results and before/after audit.
- Driver can choose Pulang only after Berangkat has User boarding evidence. Optional notes are not prerequisites. This gate applies to the home phase row, service phase button, direct phase query and store return selection. Collapsed Driver Kontrol simulasi can record the chosen User's boarding/drop-off event without switching accounts; normal Driver controls do not self-confirm. These controls use the same V5 calculation and duplicate-event validation as the User portal.
- A User confirms boarding/drop-off for the appropriate service phase. Selecting the User alone does not prove that the Driver is already on the way.
- A request for an earlier pickup carries a date, target time, reason, and authorization context. It does not silently rewrite the master schedule or historical snapshots.
- Review can compare schedule snapshots, actual events, vehicle information and recognized time. Adjustments preserve raw evidence and an audit trail. Automatically approved results can still be reopened.
- This is a demonstration with mock accounts, timestamps and GPS evidence, not a deployed attendance/payroll system.

## Capabilities and Constraints

- Existing stack: one Laravel project, Vue 3 TypeScript SPA, Vue Router, Pinia, Tailwind CSS and Vite. No Inertia or replacement framework.
- Stage 2 established the Design System. Stage 3 supplies shared V5 state, role login and shell. Stage 4 now provides a dedicated complete Driver portal using the shared store; full User and final review/dashboard work remain later stages. Stage 4 build/typecheck and 139 frontend tests pass; the full UI finish review is recorded as ship in .impeccable/review/stage4-finish-review.md.
- Driver and User portals are mobile layouts, including desktop preview. Phones use their available viewport width; the centered desktop phone preview is capped at 430px.
- Mobile Safari on iOS and a future Android WebView are target contexts. Building an Android wrapper is not part of the current prototype phase.
- All UI work uses both local Impeccable and UI UX Pro Max skills. New appearance must be simple, minimal and use a harmonious range of colors; the owner has requested total replacement of the previous monochrome UI.
- No mandatory Security approval, per-Trip creation/timer, Drive In, Business Trip, Shift, fleet readiness/wash/service tracking, continuous GPS, live ETA, or automatic late label in the active V4 flow.
- Driver home prioritizes an open session across midnight, then today's session. Past completed sessions live in history. Driver services separate Berangkat/Pulang, with independent User selection, optional phase notes and read-only evidence details. History filters by month and completeness, attributes overnight work to its original service date, and only exposes the signed-in Driver's sessions. Account displays the Driver's defaults without changing them when another vehicle/User is selected for a service.
- Stage 4 Driver routes use a dedicated page and shared components; User/review retain their Stage 3 controls. Legacy source is retained without active navigation; old storage keys are not imported or deleted. Mock role checks are not production authorization. No backend/API, packaging or new dependency is introduced.

## Brand Commitments

Keep the product name AST DriveHub and PT AST Indonesia identity recognizable. Existing AST-inspired mark geometry is available in `resources/js/components/app/AppBrand.vue` and `public/favicon.svg`; its presentation and colors may be adapted to the new system. The owner previously supplied two AST logo references and requested theme-compatible treatment.

Use concise Indonesian operational language, real control names, SVG/Lucide icons and necessary guidance. No emoji icons, generic purple gradients, excessive nested cards or unnecessary explanatory copy.

The owner requests a clean presentation of the operational UI: remove demo/prototype badges, formula tutorials, implementation notes and long usage instructions from ordinary screens. Keep only essential labels, data, pending/empty states and actionable errors. GA will provide usage training. Presentation tools (account switching, timestamp controls, failure injection and reset) belong in collapsed Kontrol simulasi sections. This copy preference does not change the mock-only implementation or pending business policies.

## Evidence on Hand

- `md/AST_DriveHub_RUMUS_ABSENSI_AST_MESS_V5.md`: current attendance-formula source, explicitly adopted by the owner on 19 November 2026.
- `md/AST_DriveHub_BUSINESS_FLOW_V4_REFACTOR_TOTAL.md`: supporting business context where compatible with V5.
- `md/AST_DriveHub_V4_STAGE_1_AUDIT_MIGRATION.md`: current source inventory, migration boundaries, baseline checks and screen map.
- Existing prototype includes illustrative Driver Budi Santoso and vehicle data. These examples are demonstration data, not verified master records.
- The owner approved the seven-stage plan, requested Stage 1 execution, verified the browser-access step, and explicitly requested Stage 2. Product scope and constraints above come from that confirmed conversation and V4; no additional product assumptions are introduced here.

## Product Principles

1. Keep standard schedules, actual evidence and recognized work time distinct.
2. Make each role's next action and the state of the shared session clear.
3. Preserve historical evidence, snapshots, reasons and review traceability.
4. Present undecided policy as pending/proposed rather than invented final behavior.
5. Make the mobile interface practical across varying phone sizes and screen heights.

## Accessibility & Inclusion

Touch targets are at least 44 by 44 CSS pixels. Text-entry controls use at least 16px. Support zoom, readable contrast, visible labels/focus, reduced motion, text reflow, dynamic viewport height and safe-area insets on all edges. Keep scrolling content reachable above fixed navigation and with the software keyboard open. Every data feature needs loading, empty and error/retry states.

## Open Business Decisions

V5 resolves the automatic AST return formula and rejects automatic extra15minutes for MESS. The owner's Stage 3 revision resolves different Users across Berangkat/Pulang only. Keep several Users/event selection within one phase, substitute evidence/offline/GPS fallback, anomaly thresholds, schedule-request authorization, payroll lock/reopen, overtime/standby/breaks, route-dependent standards, origin/vehicle changes within a session and supporting evidence requirements pending. Stage 3 uses simulated unavailable GPS and does not finalize those policies. Browser review is always through the ChatGPT in-app browser, never the personal browser.
