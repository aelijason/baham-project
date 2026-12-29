# Baham CSS architecture

2026-12-27 (public plans): `.home-plan a` and `.home-plan-premium a` became `:not(.baham-button)`, so `<x-button>` plan buttons keep their own colours. Added `.home-plan-price`, `.home-plan-lead`, `.home-plan-features`, `.plan-amount`, `.plan-duration` and `.plan-featured`; plan buttons and `.plan-status` sit at the card bottom. The "/ month" suffix uses `--font-sans`. Removed the obsolete `.home-plan-status` rule and its two selector references (no markup uses it any more).

2026-12-26 (owner request, order page): the proof form's submit button no longer stretches across the form (`.payments-form > .baham-button { justify-self: start; }`). The receipt file input shows its `::file-selector-button` as a pill outline button (emerald border, cream hover, no transition with reduced motion); the native input stays full width (no border or background), so keyboard access, focus ring and validation are unchanged. `.payments-form > :is(fieldset, .payments-field) { min-width: 0; }` stops a fieldset or picker from widening the form past its card on 360px phones. `.payments-choice-text` stacks a bank name, IBAN and instructions under each account choice. The `.payments-account` card styles are still used by the admin accounts page.

2026-12-26 (browser audit): payment tables (member history, admin reviews and the admin attempt history) switch to labelled cards below 1200px, two per row from 768 to 1199px and one below 768px, because six to seven columns no longer fit beside the sidebar. The card block resets the shared `.admin-table { min-width: 590px }`, which otherwise squeezed values out of the cards. The shared rule `.admin-table a` is now `.admin-table a:not(.baham-button)` so `<x-button>` links inside any admin table keep their own colours; plain text links are unchanged. Table wrappers are `position: relative` so the visually hidden table caption cannot widen the page. New payments-only selectors: `.payments-code` (no wrapping for account numbers such as 0300-1234567), `.payments-cell-stack > .payment-status` (a status pill keeps its size above a note), `.payments-dd-text` (multi-line admin text such as a rejection reason), and a focus ring for date inputs. Checkout plan cards use an auto-fit grid, and the account Edit/Deactivate row wraps the open edit form onto its own line. Admin-entered text (account titles, bank names, instructions, reasons) is isolated with `<bdi>`/`dir="auto"` so it reads correctly in Urdu.

2026-12-26 (Phase 2): Added `payments-filter-panel`, `payments-filters`, `payments-chips`/`payments-chip`, `payments-toolbar`, `payments-subtle`, `payments-cell-stack`, `payments-row-actions`, `payments-receipt-card` and `payments-steps`/`payments-step--*` to the payments block. `.payments-stats` now uses an auto-fit grid for five cards. Filters use four columns at 1024px and wider, two from 768 to 1023px, and one below 768px. The filter `<details>` is collapsed below 1024px by `resources/js/app.js` only when no filter is active.

2026-12-26: Payments & Transactions uses `payments-*` and `payment-status--*` selectors at the stylesheet tail for summary cards, plan/duration choices, order layout, account cards, timeline, admin filters and decision steps. Payment tables become labelled cards via `data-label` (below 1200px since the 2026-12-26 audit, see above); all other styling reuses member cards, settings tabs, admin tables and `<x-button>`.

2026-12-20: `.member-membership` styles the read-only membership overview, native expandable plan cards and comparison table. The grid uses four columns on wide screens, two below 1000px and one below 600px; the comparison table scrolls inside its panel. Existing shared card, tab and button components remain authoritative.

## Entry points and build

- `resources/css/app.css` is the single application stylesheet and Vite entry. It imports the local Inter, Playfair Display, Noto Nastaliq Urdu and Noto Sans Arabic variable fonts, Tailwind CSS v4, and `intl-tel-input/styles`.
- `vite.config.js` includes `resources/css/app.css`, `resources/js/app.js`, and `resources/js/verification/identity-capture.js` in the production build. Keep the local MediaPipe asset-copy plugin intact.
- `@source` declarations in `app.css` scan Blade templates, application JavaScript, Laravel pagination templates and compiled Blade views. Tailwind-generated utility classes are content-driven. Custom component selectors are ordinary CSS and are not purged by Tailwind.
- The only other CSS found in application resources is the Laravel mail layout’s embedded, email-client-specific style block. Keep email CSS inline because many email clients do not load the application stylesheet. The profile-completion ring’s `--profile-progress` inline custom property is data-driven and remains necessary.

## Tokens and typography

- Global colors, typography and the approved button tokens live in the first `:root` block in `resources/css/app.css`.
- Tailwind font-family tokens are declared in `@theme` for body, display and Urdu UI/text families.
- Keep semantic status colors for alerts/toasts separate from brand/action colors. Reuse the `--baham-*` tokens for approved button variants.
- Preserve legacy palette variables where current page selectors still consume them. Do not equate similarly named historical variables unless usages and rendered values have been checked.

## Shared components and conventions

- New standard actions use `<x-button>` and the documented variant/size API in `BUTTON_DESIGN_SYSTEM.md`.
- Existing specialized controls may retain their layout and semantic classes while using `.baham-interactive` for shared motion, focus, pressed and reduced-motion behavior. Do not add page-specific button systems.
- Alerts and floating toasts use the shared `.baham-alert`, `.baham-toast`, and `.baham-toast-region` classes. Persistent warnings and validation errors remain inline.
- Persistent, actionable member reminders use the shared `member-reminder` component and `.member-reminder` styles. Status notices and validation errors retain their existing semantics and styling.
- Native modal dialogs use the shared viewport-centering rule near the end of `app.css`. The dashboard navigation drawer and Search Profiles filter drawer intentionally retain their edge-aligned layouts; nonmodal settings fallbacks remain in the page flow.
- Keep component classes grouped near their component styles in the existing global stylesheet. The stylesheet is intentionally kept as one entry file; do not split it into many small files as a cosmetic cleanup.
- Search Profiles filter form, compact result toolbar, removable filter chips, mobile drawer, and Advanced Filters styles use the `profile-search-*` selectors in `resources/css/app.css`. The newest advanced-panel overrides are at the stylesheet tail so their responsive and open/closed behavior takes precedence over earlier search-filter rules. Keep City and multi-country criteria in Advanced Filters; retain native query parameter names and externally associated sort/view controls when adjusting the layout.
- Page-specific selectors are appropriate for genuinely different structure or behavior. Preserve specific camera/file, navigation, pagination, admin review and destructive-action treatment.
- The member notification page uses dashboard cards, settings tabs and panels, and shared buttons. Its `member-notification-*` selectors at the stylesheet tail provide only inbox layout, state and responsive behavior. Tabs wrap at wide dashboard widths so category counts do not hide the last tab; narrow screens keep the shared horizontal tab scroll. The header dropdown retains the shared dashboard disclosure behavior.

## Dynamic classes

- Before removing a class, search Blade, PHP-rendered views, JavaScript `classList`/`className`, Alpine `:class` bindings and conditional permission/state branches.
- JavaScript-generated classes must be literal or safelisted in Tailwind source detection when using Tailwind utilities. Custom CSS classes remain available without a Tailwind safelist.
- Preserve loading, validation, disabled, current/selected, open/closed, review-status and camera-capture states.

## Responsive, RTL and accessibility

- Use logical properties (`margin-inline`, `padding-block`, `inset-inline-*`, `border-inline-*`, `text-align: start/end`) for direction-sensitive layouts. Retain explicit `html[dir="rtl"]` rules when they reverse directional icon movement or third-party behavior.
- Keep mobile breakpoints with the component rules they refine. Test 360px, tablet and desktop layouts when browser tooling is available.
- Preserve `:focus-visible`, reduced-motion preferences, minimum interactive target sizes, semantic state attributes, and status/live-region behavior.

## Animation conventions

- Prefer named, component-scoped keyframes and explicit transitions. Avoid `transition: all`.
- Movement must respect `prefers-reduced-motion`; hover elevation is only for hover-capable devices. Directional icons use logical markers and reverse under RTL.
- Keep toast entrance/exit/countdown and button states independent; do not merge their timing or selectors merely because both animate.

## Intentional exceptions

- Email markup carries inline styles for email-client compatibility.
- The profile completion ring uses a server-calculated custom property.
- The Laravel welcome scaffold keeps a compiled Tailwind fallback for the no-manifest case; the live `/` route uses the Baham home controller/view.
- The phone-input library stylesheet is used by `resources/js/registration-phone.js`.
- Camera/file inputs, interactive choice widgets, and role-specific navigation/review controls need their own state styling.

## Cleanup and review

- Treat a selector as removable only after checking static templates plus dynamic and permission-dependent consumers. Preserve uncertain selectors.
- Consolidate tokens and genuinely duplicated declarations only when cascade behavior is equivalent. Do not delete a later override that intentionally supersedes an earlier component version without checking specificity, media conditions and state selectors.
- After CSS changes, inspect the Vite CSS asset bytes using the same build configuration, run the full sequential regression suite and Vite build, and report browser visual checks separately from source-level verification.
## CSS cleanup record (2026-12-12)

A source usage scan covered 343 application, Blade, JavaScript, route and test files. It confirmed 28 old member-card, old public-home, old auth-context and obsolete profile-search class names had no consumers. Their 63 rules, 76 selector branches and five dead nested alternatives were removed. Dynamic toast variants, shared button variants, status classes, the phone-input plugin, identity/camera/upload styles and all uncertain cascade rules were preserved.

Three unique global token groups were consolidated into one `:root` block, and duplicate `body` declarations were merged with the same computed values. The production CSS asset decreased from 273,351 bytes (53.28 kB gzip) to 268,205 bytes (52.29 kB gzip), a 5,146-byte (1.883%) reduction using the same Vite build. No stylesheet imports, keyframes, Tailwind source paths or email-specific inline styles were removed.
