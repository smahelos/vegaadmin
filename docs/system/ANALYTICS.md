# Analytics context

Status: maintained map of the code on `main`, last checked 2026-12-07. Start with [the system overview](OVERVIEW.md). Analytics owns no records: it reads invoices ([INVOICE.md](INVOICE.md)), received documents ([RECEIVED_DOCUMENT.md](RECEIVED_DOCUMENT.md)), businesses and contacts ([PARTY.md](PARTY.md)), subscriptions ([SUBSCRIPTION.md](SUBSCRIPTION.md)) and users. Permissions are in `rules/permissions.md`.

The user's dashboard with its counts and charts, and the statistics of the admin dashboard over every owner. Composition root: `AnalyticsServiceProvider`.

## Read models

| Read model | Source | Code |
|---|---|---|
| User statistics | counts of the owner's issued invoices, contacts and businesses, the revenue of the issued invoices | `UserStatisticsDTO`; port `AnalyticsReadRepositoryInterface` (`EloquentAnalyticsRepository`) |
| Customer totals | the revenue of the owner's issued invoices grouped by customer (a contact, or a one-off customer by company number or name), then the contacts without an invoice | `CustomerTotalDTO`, `CustomerRevenueQuery`, mapper `EloquentAnalyticsMapper` |
| Chart rows | the owner's issued invoices and received documents by month, customer, status and payment method | rows as `list<array<string, mixed>>`; port `ApiStatisticsRepository` in Application (`EloquentApiStatisticsRepository`) |
| Platform statistics | counts of every owner's issued invoices, active businesses and contacts, users and active subscriptions; revenue per currency | `PlatformStatisticsDTO` |
| User activity | the `user_activity_summary` database view (`database/migrations/2026_11_30_000001_move_invoices_to_issued_documents.php`): issued invoices by `issued_at` | `App\Models\UserActivitySummary`, `UserActivityStatisticsDTO`, `UserActivityDTO`, `ActivityLevel` (by invoices in the last 30 days) |

The chart period is `StatisticsPeriod` (whole months back from the current month); `StatisticsFilter` holds it with an optional date range, which wins, and the chosen contacts.

## Revenue

A draft is no revenue and no invoice in the counts (D-050). Revenue includes issued documents of every type, so corrective documents lower or raise it in the period of their day of correction, which they store as their tax point date; the invoice counts, the user activity and the status and payment method charts read only the `invoice` type. Every revenue sum, of the user and the admin dashboard alike, is the tax base of issued documents: `RevenueQuery::issued()` selects the issued documents with the sum of their VAT lines, and `RevenueQuery::BASE` subtracts it from the payment amount. A non-payer's invoice has no VAT lines, so its revenue is the payment amount. The charts take the period and the month of an invoice from its tax point date, the admin revenue of the month too (from the first day of the month in Billex's local time). An unpaid invoice past its due date counts as overdue in the status chart only when its amount owed, the invoice total plus its issued corrective documents (`RevenueQuery::AMOUNT_OWED`), is above zero; a fully corrected invoice (`RevenueQuery::FULLY_CORRECTED`) counts as `fully_corrected` whatever its payment status, as the invoice list labels it. The paid revenue of the monthly chart counts a corrective document by the payment status of its invoice (`RevenueQuery::CASE_STATUS`), which stands for the whole business case. The expenses of the revenue-and-expenses chart are bases too: a received document with VAT counts the sum of the bases of its VAT summary (`received_vat_lines`), one without VAT, an other expense included, its total, in the month of its DUZP or of the other expense's date (`EloquentApiStatisticsRepository::expenses()`).

## Use cases

Queries in `app/Application/Analytics/Queries/`; there are no Commands. Every Query needs `statistics.view`.

| Use case | Entry | Access | Returns |
|---|---|---|---|
| `GetDashboard` | `Frontend\DashboardController::index()` (`frontend.dashboard`) | `statistics.view`; without it the page renders with no statistics | `DashboardDTO`: user statistics, customer totals of contacts, the formatted total |
| `GetMonthlyRevenue`, `GetCustomerRevenue`, `GetInvoiceStatus`, `GetPaymentMethods`, `GetRevenueExpenses` | `Api\StatisticsController`, the `api.statistics.*` routes in `routes/api.php` | `statistics.view` (`allowed`), `api.access` (`RequireFrontendApiAccess`) | chart rows |
| `GetAdminDashboard` | `Admin\AdminController::dashboard()` (`backpack.dashboard`) | `statistics.view` in the admin guard, over all owners (`Access::allOwners()`); without it the dashboard renders with no statistics | `AdminDashboardDTO`: platform statistics and user activity |

## The user's dashboard

| Step | Code |
|---|---|
| Counts and customer list | `GetDashboardHandler` reads `DashboardService`, which caches the user statistics and the customer totals for 10 minutes under the tag `analytics.user.<id>` (`CacheServiceInterface`); the total is formatted by `MoneyFormatterInterface` |
| Page | `resources/views/frontend/dashboard.blade.php`; the recent invoices and latest parties on it are Invoice's `InvoiceListRecent` and Party's `PartyListLatest` |
| Charts | `resources/js/dashboard-statistics.js` (loaded from `resources/js/app.js`) calls `/api/statistics/<chart>` with the period, dates and contacts; `StatisticsRequest` validates them and builds the `StatisticsFilter` (a year by default) |
| Chart data | the chart handlers read `ApiStatisticsRepository` from the filter's start; `GetRevenueExpensesHandler` merges the revenue and received document rows by month |

Every sum adds amounts in different currencies into one number, and the dashboard total and customer totals call it CZK ("Dashboard statistics sum amounts across currencies" in [TECH_DEBT](../TECH_DEBT.md)). The user statistics and customer totals include invoices without a contact and archived businesses and contacts, which keeps the meaning the metrics had before archiving (A22 in [the party PRD](../prd/PRD_BUSINESSES_AND_CONTACTS.md)); the platform statistics count only active ones.

## The admin dashboard

`GetAdminDashboardHandler` reads the platform statistics (recent counts from 30 days back, recent invoices by `issued_at`; revenue per currency in total and from the start of the month) and the five most active users, both through `AnalyticsReadRepositoryInterface`. `AdminDashboardPresenter` formats the revenue, the activity rate, the last invoice date and the colour of the activity level for `resources/views/vendor/backpack/ui/dashboard.blade.php`. The admin dashboard has no charts ("Admin dashboard has no charts" in [TECH_DEBT](../TECH_DEBT.md)).

## Events

Analytics publishes no events; it clears the owner's cached dashboard (`DashboardService::invalidateUserCache()`) when the data change, wired in `EventServiceProvider`:

| Event | Published by | Listener |
|---|---|---|
| Party events (`PartyEvent`) | the Party command handlers | `InvalidateOwnerDashboard` |
| `UserDataChanged` | `IssuedDocumentObserver` | User's `InvalidateUserCache` |

Received documents do not reach the cached dashboard; their only statistics are the uncached revenue-and-expenses chart. The observer is "Move cache invalidation from observers to domain event handlers" in [TECH_DEBT](../TECH_DEBT.md).
