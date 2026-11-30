<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.5. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

## Conventions

- When the owner removes a persisted form field or feature, remove its unused database columns/tables through a new migration as part of the same change, together with API validation, models, relations, seeders, and UI references. Do not leave obsolete storage behind after hiding a control. Keep required internal history/audit data distinct from removed inputs and explain any retained internal fields.

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.
- Activate the `deploying-to-cloud` skill whenever deploying to Laravel Cloud, configuring Cloud environments or resources, using the Cloud CLI, or troubleshooting Cloud deployments.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== phpunit/core rules ===

# PHPUnit

- This project uses PHPUnit. Create tests with `php artisan make:test --phpunit {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/phpunit` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

</laravel-boost-guidelines>

<ast-drivehub-ui-guidelines>

# AST DriveHub UI/UX Standards

## Mobile design skills and admin template

Tasks that create, change, refactor, or audit the login and Driver/User mobile interfaces MUST read and apply BOTH project-local skills before UI work begins. These design skills do not apply to IT/GA dashboards:

| Skill | Required instructions | Official source |
| --- | --- | --- |
| `impeccable` | [.agents/skills/impeccable/SKILL.md](.agents/skills/impeccable/SKILL.md) | [pbakaus/impeccable](https://github.com/pbakaus/impeccable), revision `d41d9860b0094dcb68030657da63461212835aaa` |
| `ui-ux-pro-max` | [.agents/skills/ui-ux-pro-max/SKILL.md](.agents/skills/ui-ux-pro-max/SKILL.md) | [nextlevelbuilder/ui-ux-pro-max-skill](https://github.com/nextlevelbuilder/ui-ux-pro-max-skill), revision `e59ff376a41f7ca47b7541ad5c116495cbade3ee` |

- These skills are complementary and mandatory together for login and Driver/User mobile interfaces, including their shared components, navigation, forms, dialogs, interaction states, and reviews.
- Do not use Impeccable or UI UX Pro Max to design, change, or audit the IT/GA dashboards. Use the owner's Vuexy source in `resources/views/template/full-version` as the UI authority. Reuse its actual HTML, Bootstrap components, CSS, icons, and scripts; do not approximate its components with custom designs. Use the bundled DataTables plugin and its original controls for admin data tables. Business content, Indonesian labels, and AST colors may be adapted. Keep forms centered using the template's modal patterns. Inspect admin changes in the ChatGPT in-app browser at the primary desktop viewport.
- Use UI UX Pro Max for relevant UX research, accessibility guidance, stack guidance, and design-system recommendations. Use Impeccable for hierarchy, composition, typography, visual consistency, refinement, and the final UI audit.
- For authorized login/Driver/User UI work, follow Impeccable's context-loading and relevant playbook instructions. In PowerShell, use `& '.\.agents\skills\impeccable\scripts\impeccable.cmd' context` from the project root. Read its craft-floor reference immediately before UI edits.
- Run UI UX Pro Max searches against the actual Vue and Tailwind stack and the specific concern. Generate a new design-system recommendation only when the task calls for a new page or visual direction; preserve established project decisions during focused fixes. Validate recommendations against the product and platform before applying them.
- The search entry point is `.agents/skills/ui-ux-pro-max/scripts/search.py`. On this machine, Python is available at `C:\laragon\bin\python\python-3.10\python.exe`; use that executable if the `python` command resolves to the Windows Store alias. No extra Python packages are required.
- Activate `tailwindcss-development` as well when its styling/layout domain applies, and the other existing domain skills when relevant. The two design skills supplement the Laravel rules above.
- Explicit user instructions and project business requirements take precedence over generic skill suggestions. Skill setup or reading a document does not authorize a UI redesign, backend work, new dependencies, or unrelated changes.

## Project architecture and scope

- Product: AST DriveHub for PT AST Indonesia. The current business decisions, authorized stage boundaries, progress, and review steps are recorded in [md/AST_DriveHub_IMPLEMENTATION_ROADMAP.md](md/AST_DriveHub_IMPLEMENTATION_ROADMAP.md). Read it before implementation. It records the latest manual attendance/geofence flow and supersedes incompatible V4/V5 automatic attendance formulas. The older flow/formula documents are historical supporting context only where compatible. Keep unresolved rules pending.
- Use only the ChatGPT in-app browser for all browser inspection and testing on this project. Do not use the user's personal browser.
- Architecture: Laravel API backend and Microsoft SQL Server. Login and Driver/User portals remain a Vue 3 SPA using TypeScript, Vue Router, Pinia, and Tailwind CSS, built with Vite. IT/GA dashboards use Laravel Blade with data supplied through the API and the original Vuexy HTML/Bootstrap assets in `resources/views/template/full-version`. Do not introduce Inertia or replace the mobile SPA. For admin work, template fidelity takes precedence over the mobile typography/component tokens: preserve Public Sans, Tabler, native spacing, geometry, and behavior; the sidebar is solid navy with a solid blue active menu.
- Target platform: a web application that feels like a native mobile app, accessed through Android WebView and mobile browsers including Safari on iOS. Implement web components and web accessibility; the future WebView wrapper does not call for SwiftUI, Jetpack Compose, or a separate native application in this phase.
- Current implementation: the rebuilt database and development seeders are available; Stage 1 account authentication and self-profile APIs are connected to the database. Legacy operational screens/APIs and the admin dashboard preview still require their own stages from the roadmap. Do not treat their mock data or V5 behavior as the new business implementation. Android packaging requires a separate implementation request.
- Work only on the implementation stage the user has authorized. A request to complete one stage does not authorize the next stage, backend integration, or Android packaging.
- The selected UI direction is **Navy & Coral**. Use [DESIGN.md](DESIGN.md) for the built tokens and component rules; `resources/css/design-system.css` is their implementation source. The Stage 2 examples live at `/driver/design-system`; legacy screens are migrated in later stages. Preserve the `.ds-preview` theme context when reusing these components until the shared application shell is migrated.

## Required mobile UI behavior

- Use fluid, mobile-first layouts that adapt to the available viewport across different phone sizes. On phones, the app shell must occupy the available width (`width: 100%`), including mobile viewports wider than 430px. The **430px maximum applies to the centered desktop preview shell**, not as a universal cap on phones. Keep fixed headers, bottom navigation, dialogs, and overlays aligned with the active app shell. Do not expand the mobile portal into a desktop dashboard automatically.
- Choose responsive behavior from the available CSS viewport and content needs, not physical screen diagonals (for example 6.1, 6.4, or 6.9 inches), model names, or hardware resolution. Keep text readable and touch targets usable as content reflows; do not scale a fixed screenshot or artboard to fit. Support varying screen heights through normal content scrolling, and check both portrait and landscape orientations.
- Use `100dvh` for the dynamic viewport height, normally as the app shell's minimum height so longer content can scroll. Support `env(safe-area-inset-top)`, `env(safe-area-inset-right)`, `env(safe-area-inset-bottom)`, and `env(safe-area-inset-left)` where content touches viewport edges. Use `viewport-fit=cover` in the viewport metadata.
- Bottom navigation and sticky actions must account for the bottom safe-area inset. Reserve their full occupied height in scrolling content so actions and the last list item remain reachable. Check iOS browser chrome, the software keyboard, and Android WebView viewport behavior.
- Every interactive touch target must be at least **44 x 44 CSS pixels**, including icon buttons and navigation controls. Provide visible focus, pressed, disabled, and busy states appropriate to the control; do not rely on hover alone.
- Every `<input>` must have a computed font size of at least **16px** (`text-base` or larger), including at mobile breakpoints, to prevent Safari iOS focus zoom. Apply the same minimum to text-entry controls such as `<textarea>` and `<select>`. Do not disable browser zoom.
- Keep the design minimal, clear, and appropriate for daily operational work. Use concise Indonesian labels and necessary supporting copy. Avoid generic AI styling, cliched purple gradients, excessive stacked or nested cards, and emoji icons. Reuse the project's SVG/Lucide icon system.
- Use consistent semantic tokens and shared components once the Design System is established. Do not invent a competing palette or typography system for each page. Maintain readable contrast, visible form labels, accessible control names, and reduced-motion support.

## Required API interface states and review

- Every page or feature connected to an API MUST provide reusable **loading skeleton**, **empty-state**, and **error-state** components and wire them to the real request state. Prototype mocks must make these states demonstrable before API integration.
- Skeletons should follow the content structure and avoid layout jumps. Empty states must explain the absence of data and provide a relevant next action when one exists. Errors must offer clear recovery or retry behavior and preserve useful user input.
- Mutating actions must show progress, prevent accidental duplicate submission, and communicate success or failure without inventing a confirmed result.
- Before delivering login/Driver/User UI work, apply both skills' relevant review checklists and inspect the rendered result at representative CSS viewport widths of 320, 360, 375, 390, 414, 430, and 480px, plus a desktop viewport with the centered 430px preview shell. These are test samples, not the only supported sizes. Include short and tall viewports, landscape, and the open software keyboard. Check safe areas, bottom navigation, touch targets, input font sizes, text reflow without horizontal page scrolling, and loading/empty/error states. State any platform behavior that could not be verified on an actual device.
- For login/Driver/User UI work, if no automatic Impeccable detector hook is active, run its manual detector once over the completed UI changes before delivery: `& '.\.agents\skills\impeccable\scripts\impeccable.cmd' detect --json --changed`. Review findings against the project requirements and the user's requested scope.

</ast-drivehub-ui-guidelines>
