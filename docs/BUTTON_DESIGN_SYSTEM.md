# Baham button design system

Use `<x-button>` for new standard actions. It supports `gold`, `emerald`, `burgundy`, `outline-gold`, `outline-burgundy`, `secondary`, `danger`, `ghost`, and `icon` variants; sizes are `xs`, `sm`, `md`, `lg`, and `full`.

```blade
<x-button variant="gold" size="lg" type="submit">Search profiles <span data-direction="forward" aria-hidden="true">→</span></x-button>
<x-button variant="outline-gold" href="{{ route('member.home') }}">Back</x-button>
<x-button variant="danger" type="submit">Delete account</x-button>
```

The shared class API is `.baham-button` with `--gold`, `--emerald`, `--burgundy`, `--outline-gold`, `--outline-burgundy`, `--secondary`, `--danger`, `--ghost`, or `--icon`, and optional sizes `--xs`, `--sm`, `--md`, `--lg`, `--full`. Navigation uses `.baham-nav-pill` and `.baham-nav-card`. Mark the current choice with `aria-current="page"` or `aria-selected="true"`.

Tokens: gold `#B6810C` / hover `#906207` / pressed `#704B06`; emerald `#093F31` / hover `#075B43` / pressed `#063226`; burgundy `#AD0E40` / hover `#8B0A32` / pressed `#680724`; sage hover `#EDF3E8` / selected `#DCEEDB`.

Hover transitions run for 240ms with a restrained 2px lift and matching shadow on hover-capable devices. Press feedback uses 0.98 scale and deeper color. Directional icons move 4px and use logical direction markers (`data-direction="forward"` or `"back"`) so RTL reverses correctly. Nondirectional icons stay still. Focus uses a visible 3px gold outline. Reduced-motion preferences disable movement animation. Destructive actions retain danger styling and confirmation requirements.

For a real submission loading state, mark the submit button with `data-loading-label` and `data-loading-label-ur`; loading changes its text, shows a spinner and sets `aria-busy`. Native disabled semantics prevent duplicate activation. Do not add artificial loading delays. Only use this on forms whose normal request lifecycle will navigate or refresh; preserve validation and restore controls if an asynchronous operation fails in place.

Intentional exceptions include header Login/Join treatments selected by the owner, destructive controls, compact icon-only controls, native file/camera controls, pagination/filter chips, tabs and text links. Apply the corresponding variant to new actions without flattening their semantics.

## Existing application integration (2026-12-12)

The standard Blade component renders `.baham-button`, its selected variant and size, and `.baham-interactive`. Existing specialized controls keep their own layout, navigation, file input, camera, tab, menu, choice, pagination and destructive-action classes; `.baham-interactive` supplies the common motion, focus, pressed and reduced-motion behavior without replacing their semantic color or geometry. This lets existing custom controls keep their established behavior while using the same interaction language.

Source inventory: 156 literal `<button>` openings in Blade templates across 58 files carrying the shared class, spanning the following roots. One is the reusable `components/button.blade.php` template; the other 155 concrete markup controls carry `.baham-interactive` or `.baham-button` styles. The shared component emits canonical classes when rendered. Five JavaScript-generated control families were reviewed and received matching treatment, including combobox option rows which retain `role="option"` and selected-state styling.

| Blade area | Button openings inspected | Shared interaction applied | Notes |
|---|---:|---:|---|
| Public/home (`home.blade.php`, `public`, `welcome.blade.php`) | 3 | 3 | Public CTAs and forms |
| Shared components | 14 | 13 | 1 is the component template itself; header, account menu and navigation included |
| Shared layouts | 2 | 2 | Layout actions |
| Discovery and search | 36 | 36 | Filters, requests, reports, dialogs, saved searches and pagination actions |
| Profile and preferences | 25 | 25 | Profile, partner preference, settings and section actions |
| Identity module | 35 | 35 | Member and administrator review controls |
| Verification module | 19 | 19 | Capture, upload and submission controls |
| Assisted module | 15 | 15 | Existing controls only; no unfinished feature behavior added |
| Payments module | 7 | 7 | Existing controls only |
| Errors | 0 | 0 | No button elements |
| **Total** | **156** | **155 concrete controls** | **100% of concrete Blade button elements** |

Existing navigation pills/cards, icon controls, danger actions, field widgets and file/camera controls remain intentional specialized variants. JavaScript-created report-dialog cancel and profile-choice clear/toggle/remove controls use shared interaction classes; option rows also use `.baham-choice-option` and preserve listbox semantics. Remaining CSS hover declarations are limited to intentional local color/background or role-state feedback; shared rules own common elevation, press feedback, directional motion and focus treatment. The duplicate home gold hover declaration was removed and the generic legacy emerald hover color now matches the approved emerald token.

Automated source inventory and focused/full tests passed. Vite compiled the updated stylesheet and scripts. No browser automation is configured in the project, so rendered visual, hover, keyboard and mobile acceptance remains an owner browser check.