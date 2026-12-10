# Laundry Manager

Business management and financial tracking for a laundry shop in Cambodia. Built with
**Laravel 13, Livewire 4, Blade, Tailwind CSS 4, Alpine.js, Chart.js and MySQL**. There is no separate
JavaScript front-end: Laravel serves every page.

Phase 1 is fully manual. Staff record what the customer paid and how; the system never talks to a bank.
ABA KHQR payments are typed in by hand after staff see the money arrive. The code is already structured so
a real ABA PayWay integration can be added later without rewriting anything
(see [docs/ABA_INTEGRATION.md](docs/ABA_INTEGRATION.md)).

## What it does

| Page | Who | Purpose |
|---|---|---|
| Dashboard | Admin | Today and this month: income by method, expenses, net, unpaid orders, five charts. Refreshes itself every 10 seconds. |
| New Transaction | Everyone | Tap services, set quantity, choose how the customer paid, confirm, save. ID, date and time are automatic (Asia/Phnom_Penh). Partial and split payments, discount, extra charge. |
| Transactions | Everyone | Search and filter history; open an order to record the rest of a payment, print the receipt. Admins can edit, cancel, void and refund. |
| Payments | Admin | Every payment with filters and per-currency totals. |
| Expenses | Admin, and employees an admin allows | Record, filter, export CSV, print. Admins edit or void. |
| Cash Register | Admin | Three separate accounts (KHR cash, USD cash, ABA KHR): opening, received, paid out, expected closing, counted amount, difference. |
| Daily / Monthly / Yearly reports | Admin | Charts, tables, print and PDF. Yearly has a year-to-year comparison. |
| Services & Pricing, Employees, Settings | Admin | Prices, accounts and roles, exchange rate, business details, expense categories. |
| Audit Log | Admin | Permanent, read-only record of every financial change: who, when, before and after. |

Receipts print on an 80 mm slip or download as PDF.

## Requirements

* PHP 8.3 or newer with the `bcmath`, `mbstring`, `gd` (PDF) and `pdo_mysql` extensions
* Composer 2
* Node 20 or newer and npm (only to build the CSS and JavaScript)
* MySQL 8.0 or newer (or MariaDB 10.6+)

## Install (local)

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Create the database and a user for it (run as a MySQL admin):

```sql
CREATE DATABASE laundry_app      CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE laundry_app_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;  -- used only by the test suite
CREATE USER 'laundry'@'localhost' IDENTIFIED BY 'choose-a-strong-password';
GRANT ALL PRIVILEGES ON laundry_app.*      TO 'laundry'@'localhost';
GRANT ALL PRIVILEGES ON laundry_app_test.* TO 'laundry'@'localhost';
FLUSH PRIVILEGES;
```

Put that password in `.env` (`DB_PASSWORD`) and choose the first admin's details (`SEED_ADMIN_*`), then:

```bash
php artisan migrate --seed      # creates the tables, the 3 accounts, 3 payment methods, the 7 services, expense categories, rate 4,000 and the admin
npm install
npm run build
php artisan serve               # http://localhost:8000
```

Sign in with the `SEED_ADMIN_EMAIL` / `SEED_ADMIN_PASSWORD` from `.env`, then **change that password
(Employees → your account) right away**. For development with live asset reloading run `composer run dev`.

### Price list

| Service | Cold water | Warm water | Hot water |
|---|---|---|---|
| Washer 15 kg (one load) | ៛6,000 | ៛7,000 | ៛8,000 |
| Washer 20 kg (one load) | ៛8,000 | ៛9,000 | ៛10,000 |

Dryer: **៛1,000 per 5 minutes**. Set the quantity to the number of 5-minute cycles, so 20 minutes is quantity 4
(៛4,000). The list lives in `database/seeders/ServiceSeeder.php`; the tests use their own round-number fixture
services, so changing a real price never breaks a test.

### First-day setup (in the app)

1. **Services & Pricing**: the seeder loads the shop's price list (see below). Change a price here whenever it
   changes; re-running the seeder never overwrites a price you have edited.
2. **Settings**: set today's exchange rate and your business name, phone and receipt footer.
3. **Cash Register**: on each account press *Starting balance* and enter the money you have right now.
4. **Employees**: add your staff. Tick *Allowed to record expenses* only for people you trust with it.

## Roles

| | Admin | Employee |
|---|---|---|
| Create transactions, record payments, view history, print receipts | yes | yes |
| Record expenses | yes | only if allowed |
| Edit, cancel an order; void or refund a payment; edit or void expenses | yes | no |
| Dashboard, reports, payments list, cash register, services, employees, settings, audit log | yes | no |

This is enforced in three places: route middleware, policies, and again inside the services and Livewire
actions, so hiding a button is never the only protection.

## Money rules in short

Full detail in [docs/FINANCIAL_RULES.md](docs/FINANCIAL_RULES.md).

* Income is counted on the **day the money was received**, not the order date. Unpaid orders are not income;
  a part-payment counts only what was paid.
* **KHR cash, USD cash and ABA (KHR) are never mixed.** Each is shown in its own currency.
* Every payment and expense stores the exchange rate it was recorded with, so **changing the rate never
  changes a past report**.
* Expenses are an outflow, never negative revenue.
* A payment entered by mistake is **voided**; money really handed back is **refunded**. Both stay visible.
* Amounts are exact decimals (bcmath), never floating point.

## Tests

```bash
php artisan test
```

The suite needs the `laundry_app_test` database from the install step (it is wiped and rebuilt for each
test, so never point it at real data). It covers the 15 scenarios from the brief, plus authorization, pages,
PDFs, sign-in and the cashier's screens:

| # | Scenario | Test file |
|---|---|---|
| 1-6 | KHR cash, USD cash, ABA KHQR, partial payment, balance paid another day, several customers | `PaymentScenariosTest` |
| 7-8, 9-12 | KHR and USD expenses, daily / monthly / yearly report correctness, cash register closing | `ReportScenariosTest` |
| 13, 15 | Exchange rate change leaves history alone; voided, refunded and cancelled money is reflected | `FinancialIntegrityTest` |
| 14 | Employees cannot modify restricted records | `AuthorizationTest` |
| | Pages, receipts, PDFs, sign-in | `PagesTest` |
| | New Transaction and order page flows | `LivewireFlowsTest` |
| | Services, Employees, Settings | `AdminScreensTest` |
| | The shop's real price list and 5-minute dryer | `ServiceSeederTest` |
| | Money arithmetic | `tests/Unit/MoneyTest` |

## Deployment

1. Server with PHP 8.3+ (extensions above), Nginx or Apache pointing at `public/`, MySQL, and a TLS certificate.
   Receipts, the cash drawer and passwords all pass through this app, so serve it over HTTPS only.
2. Deploy the code, then in `.env` set `APP_ENV=production`, `APP_DEBUG=false`, the real `APP_URL`, and the
   database settings. Keep `APP_TIMEZONE=Asia/Phnom_Penh` and `DB_TIMEZONE=+07:00`.
3. Run:
   ```bash
   composer install --no-dev --optimize-autoloader
   npm ci && npm run build
   php artisan key:generate        # first deploy only; never change the key afterwards
   php artisan migrate --force
   php artisan db:seed --force     # first deploy only
   php artisan config:cache && php artisan route:cache && php artisan view:cache
   ```
4. Make `storage/` and `bootstrap/cache/` writable by the web user.
5. **Back up the database every day** (`mysqldump`). The database is the books; the code can always be redeployed.
6. After each update: `php artisan migrate --force` and the three cache commands.

## Project layout

```
app/Enums               Currency, PaymentStatus, SettlementStatus, Role
app/Support/Money.php   exact decimal maths (bcmath)
app/Services            PaymentService, TransactionService, ExpenseService, CashRegisterService,
                        ReportService, ExchangeRateService, AuditLogger, SequenceService
app/Services/Payments   PaymentProvider interface, ManualPaymentProvider, ABAPaymentProvider (placeholder)
app/Livewire            one component per page
app/Policies            Transaction, Payment, Expense
resources/views         Blade views, receipts and PDF templates
tests                   PHPUnit (15 scenarios and more)
docs                    FINANCIAL_RULES.md, ABA_INTEGRATION.md
```

All money logic lives in the `app/Services` classes. The Livewire pages only collect input and show results,
and the reports, dashboard and cash register all read from the same `ReportService` and
`CashRegisterService`, so they cannot disagree with each other.
