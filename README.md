# Selcom PGW for Laravel (`optinet/selcom-pgw`)

A beginner-friendly, maintainable, and scalable Laravel package for integrating the **Selcom Payment Gateway** (Tanzania).

Accept payments across **any** feature in your Laravel app—e-commerce orders, donations, subscriptions, invoices, event tickets—without duplicating HS256 signing logic, payment tables, or webhook controllers.

---

## Why This Architecture?

The package is split into **three clean layers** so it stays easy to understand today and easy to scale tomorrow:

1. **Transport & Request Objects (`src/Selcom/`)** — `SelcomTransport` handles Selcom's `Authorization`, `Timestamp`, `Signed-Fields`, and `HS256` signing once for all `GET`, `POST`, and `DELETE` endpoints. Every Selcom endpoint is its own small `SelcomRequest` class.
2. **Polymorphic Payment Ledger & `Payable` Contract (`src/Models/Payment.php`, `src/Contracts/Payable.php`)** — One `payments` table serves every payable model in your app (`Order`, `Donation`, `Subscription`, etc.).
3. **Lifecycle Orchestrator & Webhook Reconciler (`src/Services/PaymentProcessor.php`)** — Persists payments before calling Selcom, verifies webhooks against Selcom's authoritative `/checkout/order-status` endpoint, checks for amount/currency tampering, locks rows in a database transaction, and polls pending transactions every 3 minutes.

---

## Requirements

- PHP **8.2+**
- Laravel **11, 12, or 13**

---

## 1. Installation

### Local Development (Path Repository)

In your Laravel app's `composer.json`, add a local repository pointing to this package:

```json
"repositories": [
    {
        "type": "path",
        "url": "../Packages/selcom-pgw"
    }
]
```

Then install it:

```bash
composer require optinet/selcom-pgw:@dev
```

### Run the Artisan Installer & Migrations

```bash
php artisan selcom:install
php artisan migrate
```

*(If you want to customize the migration first, publish it with `php artisan vendor:publish --tag=selcom-migrations` and set `'load_migrations' => false` in `config/selcom.php`.)*

---

## 2. Configuration (`.env`)

Add your Selcom credentials to your `.env` file:

```dotenv
# Sandbox: https://apigwtest.selcommobile.com/v1
# Live:    https://apigw.selcommobile.com/v1
SELCOM_BASE_URL=https://apigwtest.selcommobile.com/v1
SELCOM_VENDOR=TILL123456
SELCOM_API_KEY=your-api-key
SELCOM_API_SECRET=your-api-secret
SELCOM_CURRENCY=TZS
```

> **Recommended:** Register a morph map in `AppServiceProvider::boot()` so renaming a model class later never breaks old rows in your `payments` table:
>
> ```php
> use Illuminate\Database\Eloquent\Relations\Relation;
>
> Relation::enforceMorphMap([
>     'order' => \App\Models\Order::class,
>     'donation' => \App\Models\Donation::class,
> ]);
> ```

---

## 3. Make Any Model Payable

Implement `Payable` and use the `HasSelcomPayments` trait on any Eloquent model:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Optinet\SelcomPgw\Concerns\HasSelcomPayments;
use Optinet\SelcomPgw\Contracts\Payable;
use Optinet\SelcomPgw\Data\BuyerData;
use Optinet\SelcomPgw\Models\Payment;

class Order extends Model implements Payable
{
    use HasSelcomPayments;

    public function payableAmount(): string
    {
        return (string) $this->total_amount; // e.g. "25000.00"
    }

    public function payableBuyer(): BuyerData
    {
        return new BuyerData(
            name: $this->customer->name,
            email: $this->customer->email,
            phone: $this->customer->phone, // "0712 345 678" is auto-normalized to "255712345678"
        );
    }

    public function payableReturnUrl(): ?string
    {
        return route('orders.show', $this);
    }

    public function payableCancelUrl(): ?string
    {
        return route('orders.checkout', $this);
    }

    public function onPaymentCompleted(Payment $payment): void
    {
        $this->update([
            'status' => 'paid',
            'paid_at' => now(),
        ]);
    }

    public function onPaymentFailed(Payment $payment, ?string $reason = null): void
    {
        $this->update(['status' => 'payment_failed']);
    }
}
```

---

## 4. Initiate a Payment

Use the `Selcom` facade (or inject `PaymentProcessor` in your controller/service):

### Option A: Hosted Checkout Page (Cards + Mobile Money)

```php
use Optinet\SelcomPgw\Enums\CheckoutMode;
use Optinet\SelcomPgw\Facades\Selcom;

$payment = Selcom::initiate($order, CheckoutMode::FullHosted);

return redirect()->away($payment->checkout_url);
```

### Option B: Minimal Hosted Checkout (No Billing Address Needed)

```php
$payment = Selcom::initiate($order, CheckoutMode::MinimalHosted);

return redirect()->away($payment->checkout_url);
```

### Option C: Direct Mobile Money USSD Push (M-Pesa, Tigo Pesa, Airtel Money, Halopesa)

```php
$payment = Selcom::initiate($donation, CheckoutMode::WalletPush);

return response()->json([
    'payment_id' => $payment->uuid,
    'status' => $payment->status->value,
    'fallback_url' => $payment->checkout_url,
], 202);
```

### Cancelling an Unpaid Payment

```php
Selcom::cancel($payment);
```

### Manually Checking Payment Status (Code or Artisan)

```php
$payment = Selcom::reconcile($payment->uuid);
```

Or from the terminal (and schedulable in `routes/console.php`):

```bash
# Reconcile all pending/processing payments
php artisan selcom:reconcile

# Reconcile a single payment UUID
php artisan selcom:reconcile 11111111-1111-4111-8111-111111111111
```

### Querying Payments with Eloquent Scopes

```php
use Optinet\SelcomPgw\Models\Payment;

$pending = Payment::unfinished()->get();
$paid = Payment::completed()->latest('paid_at')->get();
$flagged = Payment::needsReview()->get();
```

---

## 5. Webhooks, Queue Polling & Events

- **Webhook Route:** Automatically registered at `POST /webhooks/selcom` (route name: `selcom.webhook`, using the `api` middleware so no CSRF token is needed).
- **Queue Worker:** Make sure your Laravel queue worker is running (`php artisan queue:work`) so incoming webhooks and 3-minute safety-net reconciliation jobs (`ReconcileSelcomPaymentJob`) are processed automatically.
- **Events:**
  - `Optinet\SelcomPgw\Events\PaymentCompleted` — Dispatched after `onPaymentCompleted()` commits. Great for sending receipts or emails.
  - `Optinet\SelcomPgw\Events\PaymentFlaggedForReview` — Dispatched if Selcom reports `COMPLETED` with a mismatched amount or currency. Great for alerting your finance team.

---

## 6. Scaling: Adding New Selcom API Endpoints

Need to add Selcom Disbursements, Utility Payments, or Stored Cards? Create a single class implementing `SelcomRequest`—you never have to touch `SelcomTransport`:

```php
<?php

namespace App\Payments\Requests;

use Optinet\SelcomPgw\Contracts\SelcomRequest;
use Optinet\SelcomPgw\Enums\HttpMethod;

/** @implements SelcomRequest<array<string, mixed>> */
readonly class UtilityLookupRequest implements SelcomRequest
{
    public function __construct(
        public string $utilityCode,
        public string $utilityRef,
    ) {}

    public function method(): HttpMethod
    {
        return HttpMethod::GET;
    }

    public function endpoint(): string
    {
        return '/utilitypayment/lookup';
    }

    public function payload(string $vendor): array
    {
        return [
            'utilitycode' => $this->utilityCode,
            'utilityref' => $this->utilityRef,
        ];
    }

    public function parseResponse(array $response): array
    {
        return $response;
    }
}
```

Then send it through the signed transport:

```php
$result = Selcom::send(new UtilityLookupRequest('LUKU', '123456789'));
```

---

## 7. Running Tests

```bash
composer install
composer test
```

---

## License

MIT
