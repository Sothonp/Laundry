# Financial rules

How the system counts money. Everything here is enforced in `app/Services` and covered by tests.

## Currencies and accounts

* The shop prices every service in **riel (KHR)**.
* Customers may pay with **KHR cash**, **USD cash** or **ABA KHQR** (which arrives in KHR).
* These map to three separate accounts: *KHR Cash Register*, *USD Cash Register*, *ABA Account (KHR)*.
  Reports and the cash register always show them separately, each in its own currency, and never add riel to dollars.
* All amounts are stored as `DECIMAL(18,2)` (exchange rates `DECIMAL(18,4)`) and calculated with bcmath. No floats.
  Riel amounts must be whole numbers; dollar amounts have at most two decimals.

## When money counts

| Situation | Counted as income |
|---|---|
| Order created, nothing paid | No. It appears under "unpaid". |
| Part payment | Only the amount actually received, on the day it was received. |
| Balance paid on a later day | That later amount, on that later day. |
| Payment entered by mistake and **voided** | Never. It stays on record, marked voided. |
| Payment later **refunded** | It stays income on its original day. The refund is an outflow on the day it was paid back. |
| Order **cancelled** | The order is not counted as a sale. Any money already received must be refunded explicitly as part of cancelling. |

Selecting ABA KHQR never marks an order paid. A payment exists only after staff type the amount received and confirm it.

## Payments in a different currency from the price

* A payment keeps the **original currency and amount** (`amount`), the **exchange rate used** (`exchange_rate`)
  and its riel value (`amount_khr`).
* If a customer pays more than the balance in cash, the difference is **riel change** handed out of the KHR cash
  drawer (`change_khr`). Only the part the order kept is credited to it (`credited_khr = amount_khr - change_khr`).
  Example: a 6,000 order paid with $5.00 at 4,000: received $5.00, change ៛14,000, credited ៛6,000.
* ABA payments can never exceed the balance, so they never produce change.

## Net per currency

```
KHR net = KHR cash received + ABA received - riel change given - KHR refunds paid - KHR expenses
USD net = USD received - USD refunds paid - USD expenses
```

The reports also show one **estimated combined KHR** figure for convenience:
`sum of credited_khr received - sum of credited_khr refunded - sum of expenses (amount_khr)`.
It uses each record's own stored rate, never today's rate.

## Exchange rate

* Set manually by an admin (Settings). Allowed range 1,000 to 10,000 KHR per USD. Never fetched automatically.
* Every payment and expense stores the rate in force when it was recorded.
* Changing the rate affects **new** records only. Daily, monthly and yearly figures for past dates do not change.
* A dollar expense that is edited later keeps its original rate.
* A refund returns dollars at the rate the customer originally paid with.
* Prices are in riel, so an order's balance does not move when the rate does.

## Expenses

* Recorded with a category, an amount and the account the money came from (KHR cash, USD cash or ABA).
* An expense is in the currency of the account it was paid from: pay from the USD account and it is a dollar expense,
  pay from the KHR cash or ABA account and it is a riel expense.
* Reported as outflow; never netted against revenue. Voided expenses are excluded but stay on record.

## Cash register

Each account, each day:

```
Expected closing = Opening + received + manual money in
                   - expenses paid - refunds paid - change given (KHR cash only) - manual money out
```

* **Opening** is the previous reconciliation's *counted* balance (or the account's starting balance), plus
  everything that moved since. So tomorrow starts from what was really counted, not from what was expected.
* The admin enters the counted amount; the system stores expected, counted and the **difference**.
  Counting again the same day updates that day's record (and is audited).
* *Other money in / out* (owner withdrawal, bank deposit, float top-up, adjustment) is for cash that is neither a
  customer payment nor an expense. Admin only, and can be voided with a reason.

## Day boundaries

The business day follows **Asia/Phnom_Penh** (UTC+7), set in `APP_TIMEZONE` and in the MySQL connection. A payment at 23:30 belongs
to that calendar day; one at 00:30 belongs to the next. Order, payment and expense codes (`LND-`, `PAY-`, `EXP-` +
`YYYYMMDD-0001`) restart each day.

## Audit trail

Every financial change writes an append-only row to `audit_logs` (who, when, what, before and after): orders created,
edited and cancelled; payments recorded, voided and refunded; expenses; exchange-rate changes; cash-register counts
and movements; services, employees and settings; sign-ins. The application cannot update or delete audit rows.

## Who may change what

See the roles table in the README. In short, employees can create orders and record payments; anything that rewrites
or reverses a financial record (edit, cancel, void, refund, reconcile, change the rate) needs an admin and a written reason.
