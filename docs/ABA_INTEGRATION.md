# Future ABA PayWay integration

**Phase 1 (now) has no bank connection.** ABA KHQR payments are recorded by hand: staff see the money in the ABA app,
type the amount, and confirm. No ABA credentials are needed and nothing is faked. This document describes where the
real integration will plug in later.

## What already exists

```
config/payments.php                 provider key => class, and the (empty) ABA credentials block
app/Services/Payments/
    PaymentProvider.php             interface: key(), initiate(PaymentRequest): PaymentResult
    PaymentRequest.php              order, payment method, amount, reference, user
    PaymentResult.php               status (PaymentStatus) + provider + reference
    ManualPaymentProvider.php       Phase 1: returns Confirmed immediately
    ABAPaymentProvider.php          PLACEHOLDER: throws PaymentProviderNotConfigured
    PaymentProviderManager.php      picks the provider named in payment_methods.provider
app/Enums/PaymentStatus.php         pending, confirmed, failed, voided, refunded
```

* Every payment method row has a `provider` column. Today all three are `manual`.
* `PaymentService::record()` is the single place payments are written. It asks the method's provider for the initial
  status, so swapping providers needs no change to the screens, reports or cash register.
* `payments.reference` stores the bank's transaction id; duplicates for the same method are refused already.
* **Only `confirmed` (and later `refunded`) payments count as income.** `pending` and `failed` are in the schema but
  are ignored by every report, so a Phase 2 payment that has not settled can never inflate income.

## Steps to add it

1. **Get access.** Apply for ABA PayWay merchant access and obtain the merchant id, API key and sandbox URL.
   Put them in `.env`:
   ```
   ABA_PAYWAY_MERCHANT_ID=
   ABA_PAYWAY_API_KEY=
   ABA_PAYWAY_BASE_URL=
   ```
   (Already read by `config/payments.php`.) Never commit them.
2. **Implement `ABAPaymentProvider::initiate()`.** Call PayWay to create a payment request / dynamic KHQR for the exact
   amount and return `PaymentStatus::Pending` with the PayWay transaction id as `reference`. The cashier screen then
   shows the QR instead of asking for an amount.
3. **Add a webhook route** (outside the `auth` group, CSRF-exempt) that:
   * verifies the PayWay **signature** and rejects anything unsigned;
   * finds the payment by `reference` and ignores ones already confirmed (idempotent);
   * moves it to `Confirmed` through a new `PaymentService::confirm()` that also calls `$transaction->recalculate()`,
     stamps `paid_at` / `paid_date` with the confirmation time, and writes an audit row;
   * marks it `Failed` when PayWay reports failure or expiry.
4. **Reconcile.** Add a small command that lists `pending` payments older than a threshold and re-queries PayWay, so a
   missed webhook cannot leave an order silently unpaid.
5. **Switch over.** Set `payment_methods.provider = 'aba_payway'` for the `aba_khqr` method. Keep the manual path available
   (a second method, or a fallback) for when the bank is down.
6. **Test** with the PayWay sandbox: successful payment, duplicate webhook, bad signature, expired QR, underpayment.
   The existing scenario tests should still pass unchanged.

## Rules to keep

* Never mark an order paid because a method was *selected*, only on a confirmed payment.
* Never trust a webhook without verifying its signature.
* Keep storing the amount, currency and the exchange rate used on every payment.
* Keep one payment row per real bank transaction; use `reference` to prevent double entry.
