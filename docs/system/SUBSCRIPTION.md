# Subscription context

Status: maintained map of the code on `main`, last checked 2026-12-16. Start with [the system overview](OVERVIEW.md). How gateways, callbacks and subscriptions must work is in `rules/payments.md`; the code does not meet it everywhere yet, the gaps are steps 19 and 20 of [TECH_DEBT](../TECH_DEBT.md#step-19-subscription-payments). The plan roles and their limits belong to User ([USER.md](USER.md#entity-limits)).

Billex's own subscriptions: plans, their features, subscriptions of a user to a plan and the card payments of a subscription through GoPay. The payments of the user's business are a different thing and belong to Payment ([PAYMENT.md](PAYMENT.md), [D-052](../adr/D-052-payments.md), point 1); subscription payments are never matched with documents. Composition root: `SubscriptionServiceProvider`.

## Entities

| Entity | Table | Code |
|---|---|---|
| Subscription plan | `subscription_plans` (price, currency, `billing_period`, `billing_interval`, `is_active`) | `App\Models\SubscriptionPlan`, `SubscriptionPlanDTO`, `SubscriptionPlanId`, `BillingPeriod`; port `SubscriptionPlanReadRepositoryInterface` (`EloquentSubscriptionPlanReadRepository`) |
| Plan feature | `subscription_plan_features`, joined by `subscription_plan_subscription_plan_feature` | `App\Models\SubscriptionPlanFeature`: display lines of the plan pages, no limits |
| Subscription | `subscriptions`, owned by a user | `App\Models\Subscription`, `SubscriptionDTO`, `SubscriptionId`, `SubscriptionWriteData`, `SubscriptionStatus`; ports `SubscriptionDtoReadRepositoryInterface` and `SubscriptionDtoWriteRepositoryInterface` (`EloquentSubscriptionDtoReadRepository`, `EloquentSubscriptionDtoWriteRepository`, mapper `EloquentSubscriptionMapper`) |
| Subscription payment | `subscription_payments`, one per gateway attempt of a subscription; status `pending`, `processing`, `completed`, `failed`, `cancelled`, `refunded`, `partially_refunded` (strings) | `App\Models\SubscriptionPayment`, `SubscriptionPaymentDTO`, `SubscriptionPaymentWriteData`; ports `SubscriptionPaymentDtoReadRepositoryInterface` and `SubscriptionPaymentDtoWriteRepositoryInterface` (`EloquentSubscriptionPaymentDtoReadRepository`, `EloquentSubscriptionPaymentDtoWriteRepository`, mapper `EloquentSubscriptionPaymentMapper`) |

Labels are in `lang/*/subscriptions.php`: the plans under `plans`, the features under `features`, the subscription payments under `payments`.

## Use cases

Commands in `app/Application/Subscription/Commands/`, queries in `app/Application/Subscription/Queries/`. The frontend uses `Frontend\SubscriptionController` (`subscriptions.*` routes) and `Frontend\SubscriptionPaymentController` (`subscriptions.payment.return`, `subscriptions.payment.notify`); the admin uses `Admin\SubscriptionCrudController`.

| Use case | Frontend | Admin | Access |
|---|---|---|---|
| `Subscribe` | `subscribe` (`allowed`) | — | `subscription.create` with owner |
| `CancelSubscription` | `cancel` (`allowed`) | — | `subscription.cancel` |
| `FindActiveSubscription` | `index`, `mySubscription` | — | `subscription.view` |
| `HandlePaymentCallback` | `return`, `notify` | — | public |
| `CreateSubscription`, `UpdateSubscription`, `DeleteSubscription` | — | `store`, `update`, `destroy` | `subscription.create` with owner, `subscription.update`, `subscription.delete` |

No use case is limited by an entity limit or a rate limiter. `Subscribe`, `CancelSubscription` and `HandlePaymentCallback` call the gateway, so they implement `CallsOutsideDatabaseInterface` and open their own transactions. The plan list and the plan detail (`index`, `show`) read `App\Models\SubscriptionPlan` directly and the gateway list through `GatewayApplicationService`, outside the gate.

Reference data without use cases, written by Backpack through the model: plans (`SubscriptionPlanCrudController`, `subscription_plan.*`; `store` and `update` sync the features) and plan features (`SubscriptionPlanFeatureCrudController`, `subscription_plan_feature.*`).

## Subscribing and the gateway callback

| Step | Code |
|---|---|
| Plan pages | `resources/views/frontend/subscriptions/{index,show,my-subscription}.blade.php` |
| Validation | `SubscribeRequest`: the gateway, only `gopay` |
| Return and notify URLs | `SubscriptionController::subscribe()`; outside production `GOPAY_TEST_RETURN_URL` and `GOPAY_TEST_NOTIFY_URL` replace them (`config/services.php`, `gopay`) |
| Pending subscription | `SubscribeHandler`: refuses a second active subscription (`ActiveSubscriptionExistsException`), stores a `PENDING` subscription at the plan's price |
| Gateway payment | `SubscriptionPaymentService::processSubscriptionPayment()` stores a `pending` subscription payment and calls `PaymentGatewayInterface::createPayment()` from `GatewayRegistryInterface`; the customer is redirected to the gateway's URL. A refused payment deletes the subscription again |
| Callback | GoPay calls `GET /subscription/payment/return` (the customer) and `GET /subscription/payment/notify` (server to server) with the payment id; both run `HandlePaymentCallback` with `Actor::anonymous()` |
| State | `SubscriptionPaymentService::handlePaymentCallback()`: `GoPayGateway::processPaymentReturn()` asks GoPay for the state (`verifyPayment()`); under a lock of the payment (`findByGatewayPaymentIdForUpdate()`) the status is stored, and the first `completed` activates the subscription |
| Activation | `activateById()` sets `ACTIVE` with the start now and the end from `BillingPeriod::end()` and the plan's interval |
| Answer | `notify` answers 200 after processing and 503 on any failure, so GoPay repeats it; `return` redirects with a flash message |

`GoPayGateway` is the only gateway (`app/Infrastructure/Gateways/Subscription/GoPayGateway.php`, credentials in `config/services.php`); `SubscriptionPaymentService` registers it in the registry under `gopay`, and `php artisan subscription:gateway-guard` (`GatewayGuardCommand`, run in CI) checks the registered gateways. Tests replace it with the fakes in `tests/Support/Fakes/Subscription/` and `tests/Support/Fakes/GoPay/`.

What is not built: activation does not assign the plan's role, so a subscription changes no permissions or limits ("Plan roles are not built", [TECH_DEBT](../TECH_DEBT.md#step-20-subscription-plans)); nothing renews or expires a subscription and `findActive()` ignores `ends_at` ("Subscriptions never renew or expire"); a failed payment is only logged; there are no refunds ("Build refunds"). The known defects of this flow (GoPay called inside the transaction, several pending subscriptions, a cancelled subscription activated by its payment, an inactive plan, the admin setting any status) are the items of step 19.

`CancelSubscriptionHandler` sets `CANCELLED` and then cancels the pending payments at the gateway (`cancelSubscriptionPayment()`).

## Events

No Subscription use case publishes a domain event, and no observer watches the Subscription models. A subscription changes nothing in other contexts yet (see "What is not built" above).
