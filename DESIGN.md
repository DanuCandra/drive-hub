---
name: "AST DriveHub — Navy & Coral"
description: "A simple, harmonious mobile work interface for the AST DriveHub prototype."
colors:
  navy: "#183153"
  coral: "#c24132"
  coral-hover: "#a9372b"
  coral-pressed: "#923025"
  canvas: "#f7f4ef"
  surface: "#ffffff"
  muted: "#526478"
  on-navy-muted: "#cbd6e4"
  navy-soft: "#e8eef5"
  control-border: "#7e8a99"
  divider: "#e5e8eb"
  success: "#166534"
  success-bg: "#ecfdf3"
  review: "#92400e"
  review-bg: "#fffaeb"
  error: "#b42318"
  error-bg: "#fef3f2"
  pending: "#475467"
  pending-bg: "#f2f4f7"
  skeleton: "#e2e5e7"
typography:
  display:
    fontFamily: "Geist, ui-sans-serif, system-ui, sans-serif"
    fontSize: "30px"
    fontWeight: 600
    lineHeight: 1.25
    letterSpacing: "-0.03em"
  headline:
    fontFamily: "Geist, ui-sans-serif, system-ui, sans-serif"
    fontSize: "26px"
    fontWeight: 600
    lineHeight: 1.25
    letterSpacing: "-0.03em"
  title:
    fontFamily: "Geist, ui-sans-serif, system-ui, sans-serif"
    fontSize: "20px"
    fontWeight: 600
    lineHeight: 1.35
    letterSpacing: "-0.02em"
  section-title:
    fontFamily: "Geist, ui-sans-serif, system-ui, sans-serif"
    fontSize: "18px"
    fontWeight: 600
    lineHeight: 1.4
  user-name:
    fontFamily: "Geist, ui-sans-serif, system-ui, sans-serif"
    fontSize: "22px"
    fontWeight: 600
    lineHeight: 1.35
    letterSpacing: "-0.02em"
  field-heading:
    fontFamily: "Geist, ui-sans-serif, system-ui, sans-serif"
    fontSize: "16px"
    fontWeight: 600
    lineHeight: 1.4
  body:
    fontFamily: "Geist, ui-sans-serif, system-ui, sans-serif"
    fontSize: "16px"
    fontWeight: 400
    lineHeight: 1.5
  support:
    fontFamily: "Geist, ui-sans-serif, system-ui, sans-serif"
    fontSize: "14px"
    fontWeight: 400
    lineHeight: 1.5
  label:
    fontFamily: "Geist, ui-sans-serif, system-ui, sans-serif"
    fontSize: "14px"
    fontWeight: 500
    lineHeight: 1.4
  button:
    fontFamily: "Geist, ui-sans-serif, system-ui, sans-serif"
    fontSize: "16px"
    fontWeight: 600
    lineHeight: 1.4
  badge:
    fontFamily: "Geist, ui-sans-serif, system-ui, sans-serif"
    fontSize: "12px"
    fontWeight: 500
    lineHeight: 1.5
  navigation:
    fontFamily: "Geist, ui-sans-serif, system-ui, sans-serif"
    fontSize: "12px"
    fontWeight: 400
    lineHeight: 1.3
  schedule:
    fontFamily: "Geist, ui-sans-serif, system-ui, sans-serif"
    fontSize: "30px"
    fontWeight: 600
    lineHeight: 1.1
    letterSpacing: "-0.03em"
rounded:
  badge: "6px"
  tab: "8px"
  control: "12px"
  panel: "16px"
  desktop-preview: "24px"
  avatar: "50%"
spacing:
  tight: "4px"
  compact: "8px"
  row: "12px"
  content: "16px"
  panel: "20px"
  section: "24px"
  open: "36px"
  gutter: "clamp(16px, 5vw, 24px)"
components:
  button-primary:
    backgroundColor: "{colors.navy}"
    textColor: "{colors.surface}"
    typography: "{typography.button}"
    rounded: "{rounded.control}"
    padding: "12px 18px"
  button-primary-hover:
    backgroundColor: "{colors.navy}"
  button-primary-active:
    backgroundColor: "{colors.coral}"
  button-secondary:
    backgroundColor: "{colors.navy}"
    textColor: "{colors.surface}"
    typography: "{typography.button}"
    rounded: "{rounded.control}"
    padding: "12px 18px"
  button-secondary-hover:
    backgroundColor: "{colors.navy}"
  button-quiet:
    backgroundColor: "{colors.navy}"
    textColor: "{colors.surface}"
    typography: "{typography.button}"
    rounded: "{rounded.control}"
    padding: "12px 18px"
  button-quiet-hover:
    backgroundColor: "{colors.navy}"
  button-danger:
    backgroundColor: "{colors.navy}"
    textColor: "{colors.surface}"
    typography: "{typography.button}"
    rounded: "{rounded.control}"
    padding: "12px 18px"
  button-disabled:
    backgroundColor: "{colors.pending-bg}"
    textColor: "{colors.pending}"
  button-busy:
    backgroundColor: "{colors.navy}"
    textColor: "{colors.surface}"
  input:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.navy}"
    typography: "{typography.body}"
    rounded: "{rounded.control}"
    padding: "12px 14px"
    height: "52px"
    width: "100%"
  input-disabled:
    backgroundColor: "{colors.pending-bg}"
    textColor: "{colors.pending}"
  badge-pending:
    backgroundColor: "{colors.pending-bg}"
    textColor: "{colors.pending}"
    typography: "{typography.badge}"
    rounded: "{rounded.badge}"
    padding: "5px 8px"
  badge-success:
    backgroundColor: "{colors.success-bg}"
    textColor: "{colors.success}"
    typography: "{typography.badge}"
    rounded: "{rounded.badge}"
    padding: "5px 8px"
  badge-review:
    backgroundColor: "{colors.review-bg}"
    textColor: "{colors.review}"
    typography: "{typography.badge}"
    rounded: "{rounded.badge}"
    padding: "5px 8px"
  badge-error:
    backgroundColor: "{colors.error-bg}"
    textColor: "{colors.error}"
    typography: "{typography.badge}"
    rounded: "{rounded.badge}"
    padding: "5px 8px"
  badge-info:
    backgroundColor: "{colors.navy-soft}"
    textColor: "{colors.navy}"
    typography: "{typography.badge}"
    rounded: "{rounded.badge}"
    padding: "5px 8px"
  service-panel:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.navy}"
    rounded: "{rounded.panel}"
    padding: "20px 20px 0"
  bottom-navigation:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.muted}"
    typography: "{typography.navigation}"
  navigation-item:
    backgroundColor: "transparent"
    textColor: "{colors.muted}"
    typography: "{typography.navigation}"
    rounded: "{rounded.tab}"
    padding: "6px 4px"
  navigation-item-current:
    textColor: "{colors.navy}"
  navigation-item-hover:
    backgroundColor: "{colors.navy-soft}"
---

# Design System: AST DriveHub

## Overview

**Creative North Star: "Navy & Coral"**

Navy & Coral is simple, minimal and colored in harmony. Navy anchors identity and readable information; coral gives the next action a clear place on a warm canvas. Flat white work panels, open spacing and concise Indonesian labels create the familiar feel of a mobile app for daily operational use.

This is the user-approved prototype direction for AST DriveHub, not an official AST corporate brand guideline. The built scope is the isolated Stage 2 design-system gallery and login/Driver-home examples. Mock credentials, people, schedules and service evidence remain demonstrative; shared V4 domain migration starts in Stage 3 under a separate instruction.

**Key Characteristics:**

- Navy identity, coral actions and warm neutral surroundings.
- Flat work surfaces with quiet dividers and readable local Geist.
- Fluid phone layouts, generous controls and concise Indonesian copy.
- SVG icons, explicit status labels and recoverable interface states.

The implementation source is `resources/css/design-system.css`, scoped to the preview; `resources/css/app.css` supplies the local Geist face and existing primitives. The frontmatter records the built system, excluding the legacy monochrome palette. Update this snapshot and `.impeccable/design.json` when the built tokens change. Sidecar color ramps are synthesized swatch previews, not additional implemented palette tokens.

## Colors

Deep navy and warm coral organize the light-mode screen, while a warm canvas and white surfaces keep operational content calm.

### Primary

- **Coral** (`coral`): the main action, selection/caret accent and visible keyboard focus. `coral-hover` and `coral-pressed` deepen the same action without moving it.

### Secondary

- **Navy** (`navy`): identity headers, primary text and the current navigation destination.
- **Soft Navy** (`navy-soft`): quiet hover surfaces and information badges.
- **Navy Header Support** (`on-navy-muted`): supporting text on the navy header, tinted to belong to that surface.

### Neutral

- **Warm Canvas** (`canvas`): the open application background.
- **White Surface** (`surface`): work panels, text fields, navigation and text on the strong identity/action colors.
- **Supporting Ink** (`muted`): supporting copy and inactive navigation text.
- **Control Border** (`control-border`): visible input and secondary-button boundaries.
- **Quiet Divider** (`divider`): separation within content and above bottom navigation.
- **Skeleton** (`skeleton`): loading placeholders that retain the content's geometry.

Status pairs use `success`/`success-bg`, `review`/`review-bg`, `error`/`error-bg` and `pending`/`pending-bg`. Each pairs a dark foreground with a pale background and includes a meaningful label and SVG icon. Information uses the existing Navy/Soft Navy pair; it does not add another accent.

**The Action Color Rule.** Reserve coral for the primary action and interactive focus; use semantic status pairs for state rather than introducing another decorative accent.

## Typography

**Display and Body Font:** local variable Geist, with `ui-sans-serif`, `system-ui` and `sans-serif` fallbacks. The existing face supports weights 100–900 and uses `font-display: swap`. No separate display or monospace face is introduced.

**Character:** clear, compact and familiar. Size, weight and spacing establish hierarchy; headings use restrained negative tracking, and schedule values use tabular numerals so times remain easy to compare. The observed hierarchy is a practical set of roles rather than a claimed mathematical scale.

### Hierarchy

- **Display:** the login heading and type sample; the gallery introduction alone grows fluidly from 28px to 38px.
- **Headline:** the main mobile greeting or screen title.
- **Title / Section title / Field heading:** progressively smaller content and phase headings.
- **User name:** a distinct, prominent identity within the work panel; long names wrap.
- **Body:** reading copy and text entry.
- **Support / Label:** supporting context and visible field names; these retain separate weight and line-height roles.
- **Button / Badge / Navigation:** component-specific control and status labels.
- **Schedule:** prominent time values with `font-variant-numeric: tabular-nums`.

**The Text Entry Rule.** Keep every text-entry control at a computed font size of at least 16px at every viewport; preserve browser zoom and readable reflow.

## Layout

Phone examples fill the available CSS viewport width, including widths greater than 430px. The app shell uses `width: 100%` and a minimum dynamic viewport height (`100dvh`), with normal document scrolling for longer content. The content gutter is fluid between its recorded minimum and maximum. Text and flex/grid children can shrink and wrap; the schedule uses two `minmax(0, 1fr)` columns rather than a scaled artboard.

The stylesheet is currently imported by the isolated preview page, and its tokens and selectors live under `.ds-preview`. Reusing these controls in Stage 3 requires loading the stylesheet and supplying the same theme root in the shared shell. Existing legacy routes have not migrated by virtue of this documentation or the Stage 2 preview. The sidecar resolves scoped tokens to literal CSS so its shadow-DOM examples can render independently.

Only the desktop preview media query—`(min-width: 768px) and (hover: hover) and (pointer: fine)`—sets the centered app width to 430px, adds a 24px outer gap and rounds the preview frame. It also changes the gallery palette to three columns and field examples to two columns. Other phone and coarse-pointer viewports remain fluid. The gallery itself can use a 1040px maximum; this does not change the mobile portal. GA/IT's separate desktop dashboard is outside this system's Stage 2 examples and is not subject to the phone preview cap.

Use the observed spacing roles in frontmatter: compact gaps group related details, panel spacing separates phases, and larger open spacing frames forms and empty/error states. A service panel has its own internal padding; its phase sections provide the lower spacing instead of nested cards.

Header, content, footer and navigation use the applicable top, right, bottom and left safe-area insets. The page metadata uses `viewport-fit=cover`. Home content reserves `120px + env(safe-area-inset-bottom)` below its content. Bottom navigation has four columns, 56px minimum tab targets, top padding of 8px, side padding of at least 12px and bottom padding of `max(12px, env(safe-area-inset-bottom))`; it stays aligned with the active app shell. Other controls remain at least 44 by 44 CSS pixels. Main buttons have a 52px minimum height and inputs have a 52px height.

Preview entry: `/driver/design-system`, with `view=login`, `view=home` or `view=components`; `focus=1` hides the review toolbar. The login example accepts only the local demonstration account `DRV001` / `drivehub`. These examples do not authenticate against an API.

Recorded browser review covered representative phone widths (320, 360, 375, 390, 414, 430 and 480px), short/tall layouts, a landscape sample and a centered desktop preview. Actual Safari/iOS software keyboard behavior, nonzero safe-area insets, Android WebView, coarse-pointer landscape and the actual reduced-motion setting remain unverified on devices. CSS support and browser emulation do not constitute device certification.

## Elevation & Depth

The working interface is flat. Warm canvas, white surface, spacing and thin dividers establish grouping; work panels and buttons have no decorative shadow. The desktop preview frame alone uses the soft offset shadow recorded in the sidecar. The gallery swatch's subtle inset outline helps expose pale colors; it is a reference-display detail, not a card elevation token. Keyboard focus uses an outline and white separation for visibility rather than depth.

**The Flat Work Surface Rule.** Keep work panels and buttons flat; reserve the ambient shadow for the desktop preview frame.

## Shapes

Controls and inputs have gently rounded corners; work panels use the larger panel radius. Status badges use compact corners, while navigation hit areas use the tab radius. Avatars are circular. The larger preview radius belongs to the desktop frame only. Thin borders identify editable fields and secondary actions; quiet dividers split phases and rows. No ticket edges, simulated paper, map texture or ornamental silhouette is part of this direction.

## Components

### Buttons

Clear and steady, with enough space for a short Indonesian action and an optional SVG icon. The base padding and radius are recorded in frontmatter; minimum size is 44px wide by 52px high, the icon gap is 10px, and labels may wrap.

Primary uses Coral with White Surface text, deepening on hover and press. Secondary uses White Surface, Navy text and a one-pixel Control Border; quiet is transparent with Navy text. Secondary and quiet use Soft Navy on hover. Danger uses the Error pair. Pressing preserves geometry: there is no translated button. Background and color transitions use the built 140ms duration and exponential easing from the sidecar.

Focus uses a coral outline (3px, offset 3px) with a white separation (2px). Disabled controls use the Pending pair at full opacity and native disabled semantics. Busy buttons are disabled and expose `aria-busy`; they retain Coral/White Surface and add a rotating spinner with progress text. Reduced motion disables the authored transition and spinner animation.

### Status badges

Small, descriptive and non-interactive. Pending, success, review, error and information variants pair an inline SVG icon with visible text. Labels can wrap; color alone never communicates state. A badge is not a button and does not need a false hover or focus state.

### Cards / Containers

The white service panel is a single flat work area. Its shape and padding are recorded in frontmatter. User, vehicle and phase content share the panel; phase sections have 20px vertical spacing and a one-pixel Quiet Divider between them. Do not duplicate the panel with stacked inner cards. The reference snippets use illustrative labels and times rather than asserting a business calculation.

### Inputs / Fields

Open, visibly labelled fields use White Surface, Navy text and a one-pixel Control Border. Their exact height, padding and type are in frontmatter. Placeholders use Supporting Ink at full opacity; the caret uses Coral. Focus changes the border to Coral and adds a coral outline (2px, offset 2px), without a shadow. Invalid fields use the Error border and connect to visible error text with `aria-describedby`. Disabled fields use the Pending pair and keep full opacity.

The password field reserves 58px of right padding for a 44px show/hide button with a changing accessible name and `aria-pressed`. Login supports username/current-password autocomplete and paste. Local validation preserves input, focuses the first relevant field and exposes an alert. The demo shows busy and error behavior without claiming a production authentication result.

### Navigation

Four labelled SVG destinations—Beranda, Layanan, Riwayat and Akun—sit on a flat white bar. Default items use Supporting Ink; the current item uses Navy and a heavier label while retaining the same unfilled outline icon, exposed through `aria-current="page"`. Hover adds Soft Navy to the hit area; press retains position and size. Global visible focus applies to each native button. Icons are 22px with a consistent line treatment. The isolated example switches local content; it does not claim that shared production routes or V4 sessions are integrated.

### Loading, empty and error states

Loading mirrors the complete ready content: section heading, support line, known User name when available, vehicle, Pagi schedule/status, Pulang content and action space. Placeholder copy is transparent and hidden from assistive technology; a separate status announces loading. The skeleton pulse uses 1.6 seconds and stops for reduced motion. Ready/loading panel height and CTA offset matched in the reviewed 320/390/480px pairs and the long-name 320px pair.

Empty state names the absence and offers the relevant next action. Error state explains the load failure, exposes an alert and offers Coba lagi. They use a 36px SVG, a centred title with a 22ch maximum and supporting copy with a 32ch maximum. Retry in the preview demonstrates local loading-to-ready recovery; it is not a real network request. Future API work must wire these components to actual request state and preserve useful user input.

### Icons and browser details

Reuse the existing SVG/Lucide system. Beside visible labels, decorative icons are hidden from assistive technology; standalone icon buttons have an accessible name. Common icon sizes are 22px and 17px with restrained strokes; User and state illustrations use their observed component sizes. The built preview also themes selection, caret, scrollbar and tabular schedule numerals. No bitmap product artwork ships in this stage.

## Do's and Don'ts

### Do:

- Do use Navy for identity and readable information, Coral for the main action, and semantic pairs with text/icons for status.
- Do keep the local Geist hierarchy, visible labels, keyboard focus and text-entry controls at 16px or larger.
- Do let phones fill their available width and reserve the full bottom-navigation area in scrolling content.
- Do reuse the flat service panel and shared controls, with concise Indonesian labels and SVG icons.
- Do show loading, empty, error, disabled and busy states honestly, and keep illustrative data visibly marked.
- Do preserve pending V4 decisions until their own implementation stage resolves them.

### Don't:

- Don't treat this prototype palette as an official AST corporate brand guideline.
- Don't import the legacy monochrome palette or invent a separate palette and typography system for each screen.
- Don't cap every phone at 430px or turn the mobile portal into a desktop dashboard automatically.
- Don't add ticket decoration, purple gradients, paper textures, emoji icons or excessive nested cards.
- Don't move controls on press, hide labels, disable zoom or use color as the only status cue.
- Don't present mock login, service evidence or pending work-time policy as completed production behavior.

Button color revision: all action variants rest and hover in header navy, press in coral, and return to navy on release. Busy stays navy with a spinner; disabled stays neutral. Phase and history buttons follow the same colors; selected phases use a slightly heavier label without underlines.

Dropdowns: reuse PortalSelect with a native select and decorative20px Lucide ChevronDown. Keep16px inline-end inset, vertical centering,48px end padding,52px control height and16px text. Open-state rotation uses180deg with the existing motion tokens; reduced motion disables the transition. Unsupported open-state selectors leave the icon static. Labels, disabled states and focus remain on the select itself.
