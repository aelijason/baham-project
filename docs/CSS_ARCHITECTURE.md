# Baham CSS architecture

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
- The administrator overview uses scoped `admin-overview-*` layout selectors for summary cards, queue links, shortcuts and activity timelines; it reuses the existing button, member-card and admin-table styles. Its layout uses logical direction and collapses for smaller screens.
- Administrator account settings use existing cards and global buttons with scoped form and session-list layout styles. The admin header global search uses scoped `admin-global-*` styles; its input deliberately overrides the later dashboard input focus outline because its containing control supplies the visible focus ring. Member and agent workspace search keeps the shared navigation panel.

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
- Administrator notification filters and date-group rows use scoped admin-notifications selectors; action buttons continue to use the shared button component.

## Cleanup and review

- Treat a selector as removable only after checking static templates plus dynamic and permission-dependent consumers. Preserve uncertain selectors.
- Consolidate tokens and genuinely duplicated declarations only when cascade behavior is equivalent. Do not delete a later override that intentionally supersedes an earlier component version without checking specificity, media conditions and state selectors.
- After CSS changes, inspect the Vite CSS asset bytes using the same build configuration, run the full sequential regression suite and Vite build, and report browser visual checks separately from source-level verification.
## CSS cleanup record (2026-12-12)

A source usage scan covered 343 application, Blade, JavaScript, route and test files. It confirmed 28 old member-card, old public-home, old auth-context and obsolete profile-search class names had no consumers. Their 63 rules, 76 selector branches and five dead nested alternatives were removed. Dynamic toast variants, shared button variants, status classes, the phone-input plugin, identity/camera/upload styles and all uncertain cascade rules were preserved.

Three unique global token groups were consolidated into one `:root` block, and duplicate `body` declarations were merged with the same computed values. The production CSS asset decreased from 273,351 bytes (53.28 kB gzip) to 268,205 bytes (52.29 kB gzip), a 5,146-byte (1.883%) reduction using the same Vite build. No stylesheet imports, keyframes, Tailwind source paths or email-specific inline styles were removed.
