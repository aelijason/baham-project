# Homepage redesign — compatibility review

Reviewed against the owner-provided instructions and visual references on 2026-12-04. This is an inspection and proposal, not approval to begin the redesign or evidence of live functionality.

Subsequent owner direction approves the redesign, shared header/footer branding, the existing original logo and use of the images supplied in the project folder (owner reports them licensed). Search and featured profiles are to be hidden. Clearly labeled fictional story examples are authorized. This supersedes the pending-decision statements below where applicable; it does not approve live purchasing, new backend behavior or verification claims.

## Current architecture and design

- `HomeController` renders `resources/views/home.blade.php`; the homepage shares `resources/views/layouts/app.blade.php`, `resources/css/app.css`, and the existing Vite JavaScript with other pages. A header/footer redesign in the shared layout would affect other pages, so the homepage needs scoped layout variants or components to respect the homepage-only scope.
- The current proposal uses forest `#153f35`, gold `#88682d`, paper `#fcfdfa`, Georgia/Times and system sans, with a typographic wordmark. The supplied reference proposes brighter emerald/gold, warm ivory, burgundy and different fonts. Existing tokens are provisional rather than final approved branding. Confirm the new direction before replacement.
- `logo/logo-dark.png`, `logo/logo-white.png` and related icons exist. The dark logo is green/gold with a decorative B; confirmation that it is the approved original and permission to use it as a public asset are pending. The logo directory is ignored by Git, so any public copy must be intentionally added without altering originals.
- Existing dependencies include Laravel, Blade, Vite and Alpine.js. No new frontend framework is required. The reference is a design target, not a source of licensed image assets.

## Section compatibility

| Reference section | Status | Proposed treatment |
| --- | --- | --- |
| Announcement, hero, trust indicators | Partially supported | Implement visual layout with accurate copy. Registration, verification and matchmaking are not live; don't claim they are already operating. Hero photography needs licensed assets. |
| Header, footer and language | Partially supported | Existing named public routes and language switch exist. Preserve current routes and accessible menu; homepage-specific variants avoid redesigning other pages. No live blog, public profile directory, newsletter or approved social destinations identified. |
| Quick search and city browsing | Not implemented for live profiles | Existing discovery/search operates only on synthetic fixtures for authorized local preview accounts. Hide live search and city-result controls until approved real discovery exists; no invented counts or broken links. |
| How it works | Partially supported | Present the planned four-step process accurately, including mutual agreement, required payments and separate consent where relevant; link to existing informational route. |
| Featured profiles | Not implemented for real public use | Do not expose synthetic fixtures as members. Hide until consented, eligible real-profile discovery and display policies are implemented. |
| Membership | Partially supported | Existing public page describes proposed Free/Basic/Standard/Premium options; prices, benefits and purchases are not available as an approved live package data source. Do not present proposed prices as live prices or create checkout buttons. |
| Personal matchmaking | Partially supported | Existing informational route is available. Agent, assignment and package workflows are synthetic; describe the service as planned and avoid claims of active staff or completed proposals. |
| Success stories | Not implemented | No genuine approved testimonial source identified. Hide instead of reproducing fictional stories or ratings. |
| Privacy and safety | Partially supported | Link to existing status pages and describe planned controls accurately. Real verification, real-member reporting and production security controls remain unfinished; do not imply NADRA or liveness verification. |
| Articles | Not implemented | No published-article CMS or blog route identified. Hide until approved content and destinations exist. |
| FAQ and final call to action | Partially supported | Reuse existing FAQ component and real informational routes. Registration is closed on server review; use an accurate informational CTA instead of promising active signup. |
| Newsletter | Not implemented | Hide; no consent or subscription workflow identified. |

## Assets and open decisions

- Confirm the existing green/gold B logo or provide the intended original.
- Decide whether to supply properly licensed South Asian wedding/family photography, select licensed assets, or use temporary placeholders. No license to reuse people or images in the supplied reference has been established. Landmark and decorative assets will also be needed for sections when those features are ready.
- Confirm the proposed emerald, gold, ivory and burgundy palette/typography direction. Font hosting and licensing must be checked before use.
- Homepage-only scope conflicts with a literal replacement of the shared site-wide header/footer; a homepage-scoped variant is proposed, preserving current shared pages and dashboards.
- Suggested subscription amounts are proposals in the existing requirements, not approved live prices. Four categories do not establish that purchase routes or listed benefits are available.
- Reference includes fictional profiles, testimonials and counts; these must not be copied. Identity verification, public search, payments and real registration remain closed, so a visually identical full-featured homepage is not currently achievable without additional backend and policy work.

## Implementation approach after owner approval

Build a homepage-scoped Blade presentation and reusable scoped tokens, preserve named-route and existing security behavior, use legitimate available assets, and conditionally omit unsupported sections. No database changes, permission changes, live workflows or duplicated business logic are proposed. Check keyboard navigation, reduced motion and responsive widths; run the relevant public and authorization tests, production build, visual comparison and document actual results. Obtain separate approval for any material backend or business-rule changes as required by the supplied instructions.
