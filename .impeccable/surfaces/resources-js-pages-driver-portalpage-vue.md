---
version: 1
slug: resources-js-pages-driver-portalpage-vue
primary_target: resources/js/pages/driver/DriverPortalPage.vue
related_targets: ["resources/js/pages/driver/PortalPage.vue", "resources/js/pages/auth/PrototypeLoginPage.vue", "resources/js/layouts/PortalLayout.vue", "resources/js/components/app/PortalSessionSummary.vue", "resources/js/components/app/DriverServiceForm.vue", "resources/js/components/app/DriverSessionDetails.vue", "resources/css/portal.css"]
---

# Driver portal — Stage 4

Mode: Operate. Existing-world extension of the approved Navy & Coral login/home composition. No new visual direction or palette. Stage 4 Driver portal is now authorized; User and final GA dashboard remain later stages.

THESIS: A consistent mobile shell connects mock identities to the same daily work session and makes actual evidence, calculated time and recognized time distinct.

OWN-WORLD: Inherit DESIGN.md and Stage 2 components; navy identity header, warm canvas, one flat white session panel, coral primary action, Geist, unfilled Lucide icons. No competing token system or bitmap assets.

STORY: Driver home prioritizes the open session across midnight or today's completed session, showing concise phase rows and Waktu Kerja. Layanan provides Berangkat/Pulang selectors, prefilled defaults and optional phase notes. History filters by month and completeness, with an owning-Driver read-only detail, evidence and review audit. Account shows profile and default vehicle/User, with presentation account controls collapsed. One shared V5 store preserves User and GA events. No dated service picker, technical tutorials or demo labels in ordinary content.

FIRST VIEWPORT: Navy AST header/profile, clear role identity, open work content or flat User/session panel, four labelled navigation controls. Login retains the approved open form. Forms and history extend this composition using existing spacing and controls.

FORM: Code-led extension of the explicitly chosen Navy & Coral reference; earlier source reference seed:92956f13aed3a390. No new concept round: this implements the approved Stage 3 foundation and existing composition. Shared store, mock repository and role-safe client routes; no production authentication/backend. GA/IT control surface is labelled a simulation, not the final dashboard.

FINISH: unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, DESIGN.md, and every shipping raster carrying its provenance

Stage 4 finish: ship in full fresh review, recorded at .impeccable/review/stage4-finish-review.md. DESIGN.md and .impeccable/design.json are preserved as this is an ordinary extension. Build/typecheck and all139 frontend tests pass. The 480px capture was replaced at480x800 to show the complete navigation. No shipping raster assets or new dependencies were introduced. Later User/GA stages remain separate.

Truth: V5 actual User boarding minus outbound standard for AST, return User drop-off plus that User's return standard; MESS direct actual timestamps with no15minutes. 06:00 pickup/30-minute travel plans 05:30 departure; actual boarding 05:55 calculates 05:25. No Driver-arrived confirmation or morning drop confirmation. Snapshot values independently per phase; preserve raw/calculated/recognized and review audit. One User per phase; several Users within a phase, fallback evidence, origin/vehicle changes, thresholds and payroll remain pending. Prior V5 sessions retain evidence/revisions; old unscoped notes remain general. No Trip/BusinessTrip/Security/Shift/fleet locks/live tracking.

Constraints: no Driver service-date picker; creation uses today's Jakarta date, cross-midnight return stays in the same session. Full phone width, desktop430px,100dvh,safe areas,44px controls,16px textentry,normal scroll/loading/empty/error/busy/retry. Only ChatGPT IAB testing; real Safari keyboard/WebView/notch and coarse-pointer hardware behavior cannot be certified from Windows IAB.
