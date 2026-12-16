# System overview

Status: maintained map of the code on `main`, last checked 2026-11-24. It describes how Billex works today; how code must be written is in [the rules](../../.claude/rules/), why it was decided in [the ADRs](../adr/), and known gaps in [TECH_DEBT](../TECH_DEBT.md). When this page and the code disagree, the code is right and the page is fixed in the same pull request.

Read this page first, then the page of the context you change (table below).

## Bounded contexts

| Context | Owns | Page |
|---|---|---|
| Analytics | dashboards and statistics | [ANALYTICS.md](ANALYTICS.md) |
| Content | public CMS pages and their categories | [CONTENT.md](CONTENT.md) |
| ReceivedDocument | received documents, the expenses of the interface ("Výdaje") | [RECEIVED_DOCUMENT.md](RECEIVED_DOCUMENT.md) |
| Invoice | issued invoices, their items, PDFs, payment reminders | [INVOICE.md](INVOICE.md) |
| Party | the user's businesses and their contacts, bank accounts, the parties stored on documents | [PARTY.md](PARTY.md) |
| Payment | QR payments, banks, payment methods; the payments of the user's business are built in step 14 ([D-052](../adr/D-052-payments.md)) | [PAYMENT.md](PAYMENT.md) |
| Product | products and product categories | [PRODUCT.md](PRODUCT.md) |
| Subscription | subscription plans and their features, subscriptions, their gateway payments (GoPay) | [SUBSCRIPTION.md](SUBSCRIPTION.md) |
| System | admin system screens: caches, cron tasks, database maintenance | [SYSTEM.md](SYSTEM.md) |
| User | accounts, roles and permissions, entity limits, locale | [USER.md](USER.md) |
| Shared | the ports to the framework, money, VAT rates, VAT summary lines, files, events and the use case gate contracts | [SHARED.md](SHARED.md) |

Every context uses User (permissions, limits) and Shared. Beyond those, Invoice uses Party, Product and Payment; ReceivedDocument and Analytics use Party; User uses ReceivedDocument for the default categories of a new account; Payment uses Party and Invoice; Product uses Invoice. How one context may use another is in `rules/architecture.md` (Bounded contexts).

## Entry points

| Entry | Routes and code | Reaches a use case through |
|---|---|---|
| Frontend pages | `routes/web.php`, `app/Http/Controllers/Frontend/` | the `allowed` middleware on the route, then `AuthorizingUseCaseRunnerInterface::run()` with `Actor::user()` |
| Livewire components | `app/Livewire/<Context>/` | the same gate; the action asks the use case's declaration on its first line |
| Admin (Backpack) | `routes/backpack/custom.php`, `app/Http/Controllers/Admin/` | `setup()` allows the operations whose permission the admin holds; owned records are written by Commands in overridden `store`/`update`, reference data by Backpack through the model |
| API | `routes/api.php`, `app/Http/Controllers/Api/` | the session of the frontend or admin guard and the `allowed` middleware |
| Console and schedule | `app/Console/Commands/`, `routes/console.php` | `Actor::system()`; every scheduled command is a cron task managed in the admin |

## Path of a request

1. The route names its use case in the `allowed` middleware, which refuses with 403 before validation (`rules/http.md`).
2. The form request validates the input; the controller builds the Command or Query from it.
3. The gate, `AuthorizingUseCaseRunner`, checks the permission and the owner, issues the scope, opens the transaction and calls the handler (`rules/permissions.md`, `rules/application.md`).
4. The handler works with domain services and ports; a use case that creates a limited record calls `EntityLimit` first ([USER.md](USER.md#entity-limits)).
5. The ports are implemented by Eloquent repositories and mappers in `app/Infrastructure/Persistence/Eloquent/<Context>/` (`rules/persistence.md`).
6. Domain events go through `EventPublisherInterface`; Laravel listeners run after the commit (`rules/architecture.md`, Events).

### Detail pages

A frontend detail page (contact, business, received document) is a controller action that renders a Livewire component. The controller runs the detail Query and passes only the id; the component runs the same Query again in `render()`, so the first load reads the record twice. The first run is what makes a missing permission a 403 and another user's record a 404: an exception thrown while Blade renders the component arrives wrapped in `Illuminate\View\ViewException`, which hands the response only to an exception with its own `render()`. The domain exceptions have none, `ExceptionHandling` maps them by class and does not see the wrapped one, and the page would answer 500. The component queries on every render because Livewire keeps only its public properties between requests, and a DTO kept there would travel to the browser in the snapshot and go stale after the component's own actions.

## Events

Wired in `EventServiceProvider`.

| Event | Published by | Reaction |
|---|---|---|
| Party events (`BusinessCreated`, `ContactArchived`, `DefaultBusinessChanged`, …) | the Party command handlers | `InvalidateOwnerDashboard` clears the owner's dashboard cache |
| `UserDataChanged` | `IssuedDocumentObserver` | `InvalidateUserCache` clears the user's dashboard cache |
| `FormDataChanged` | `ProductObserver`, `ProductCategoryObserver`, `TaxObserver` | `InvalidateFormDataCache` clears cached form options |

The observers are a known gap: "Move cache invalidation from observers to domain event handlers" in [TECH_DEBT](../TECH_DEBT.md).
