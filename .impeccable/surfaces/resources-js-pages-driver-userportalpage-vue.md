---
version: 1
slug: "resources-js-pages-driver-userportalpage-vue"
primary_target: "resources/js/pages/driver/UserPortalPage.vue"
related_targets: ["resources/js/components/app/UserServicePanel.vue","resources/js/lib/user-portal.ts"]
---

# User portal — Stage 5

Mode: Operate. Existing-world extension of the approved portal. seed: none (pinned). Code-led; no visual-system replacement.

THESIS: The selected User can confirm only their own service phase on the same Driver session.

OWN-WORLD: Inherit DESIGN.md, compact 68px navy header, coral actions, warm canvas, flat service panel, Geist and Lucide. Preserve existing system files.

STORY: Home prioritizes own active/today phase services with actual vehicle and Driver. Sudah naik is morning only; Sudah turun is return only after morning evidence. History and detail expose only own phases. Permintaan records an earlier dated pickup request as pending, without changing a schedule or attendance; own pending request can be cancelled with retained history. Account shows the User profile and master pickup time. All presentation controls stay collapsed.

FIRST VIEWPORT: Compact brand row, Layanan Anda, actual plate/Driver and scheduled pickup or return destination, concise status and the appropriate primary confirmation. Normal confirmation records click time. A pending old phase survives midnight; historical confirmed phases stay in history. Never show another User's phase, Driver notes, attendance/payroll or GA audits to User.

FORM: Reuse established shell, panel/button/badge/form primitives. Signature interaction is a phase-specific confirmation becoming a timestamped saved state with duplicate prevention. No morning drop, Driver arrival, scan, backend, new dependencies or dashboard expansion. Requests remain pending because authorization is unresolved.

FINISH: unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, DESIGN.md, and every shipping raster carrying its provenance. Preserve DESIGN.md and design.json for this ordinary extension. Verify responsive states and own-data boundaries; actual Safari keyboard/notch and Android WebView remain device checks.

Stage5 finish: fresh full review found one narrow-screen navigation issue; verdict pass scored that sole fix resolved, disposition ship. Evidence and limits: .impeccable/review/stage5-finish-review.md. DESIGN.md/design.json preserved. Build/typecheck and154 frontend tests pass.
