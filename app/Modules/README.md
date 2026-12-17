# Module boundaries

Modules use the existing `App\` PSR-4 mapping: `App\Modules\<Module>\...`. Create domain classes only when their numbered task is authorized. The current implemented namespaces are Identity (role enum, workspace policy, middleware and controller) and PublicSite (home controller).

`App\Models\User` remains the shared authentication principal to preserve Laravel factory/auth conventions. `AppServiceProvider` registers cross-cutting gates. Route declarations remain explicit in `routes/web.php`; views remain under `resources/views`. Avoid dynamic module discovery and unused service providers.

Planned module boundaries, not implemented features:

| Namespace | Responsibility when authorized |
| --- | --- |
| Identity | Account lifecycle, roles and authentication |
| Profiles | Profiles, preferences, privacy and private media |
| Verification | Restricted review and identity-document lifecycle |
| Discovery | Eligible discovery, likes, genuine views and saved profiles |
| Matching | Requests, canonical matches and disclosure consent |
| Billing | Packages, prices, orders, provider adapters, subscriptions and ledgers |
| Assisted | Assignments, proposals, commission and withdrawals |
| Messaging | Authorized conversations and notifications |
| Safety | Blocks, reports, moderation and audit |
| PublicSite | Public-facing content and shared presentation |

Modules own their business policies and validation. Controllers remain small. Financial transitions use transactions and row locks with database constraints. Cross-module operations must call explicit application actions rather than reaching into another controller. These are architecture conventions, not authorization to build the planned modules.
