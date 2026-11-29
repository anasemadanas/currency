# Smart Currency Converter — AI Handoff

**Prepared:** 2026-11-27

**Repository root:** `C:\Users\D4RK\Documents\Git\currency`

**Purpose:** Resume work from the current checkout without losing project decisions, repeating completed work, or damaging existing data or Git changes.

> **Source of truth:** This handoff is based on inspection of the current working tree, not solely on the older `CURRENCY_PROJECT_HANDOFF.md` or prior audit summaries. Some features exist only as untracked files in this checkout. The live MySQL database could not be reached, so the SQL-defined schema and migration files are documented separately from any claims about the live database.

## Status terminology

- **VERIFIED** — checked in current code and exercised by a relevant test.
- **PARTIAL** — code exists, but live, end-to-end, or required edge-case testing is incomplete.
- **UNVERIFIED** — evidence is insufficient to confirm the behavior or state.
- **FAIL / INCOMPLETE** — a required implementation element is missing or does not meet the stated requirement.
- **BLOCKED** — verification depends on an unavailable system, such as MySQL.

## 1. Project overview and environment

- **Project:** Smart Currency Converter, a plain PHP/MySQL application for public currency conversion, public gold and cryptocurrency market references, user accounts, and an administrator area.
- **Stack:** PHP 8.2.12 (XAMPP), procedural `mysqli`, MySQL/MariaDB, browser JavaScript, HTML, and CSS. No application framework or Composer dependency was identified in the inspected project.
- **Local run command** (from the project root, after configuring PHP and starting the database if needed):

  ```powershell
  C:\xampp\php\php.exe -S localhost:8000
  ```

  Open `http://localhost:8000`.
- **Database configuration:** `config.php` is the local settings file; `config.example.php` is the template. The inspected connection target is host `localhost`, database `smart_currency`. Do not copy credentials into this document or commit them.
- **Database status:** MySQL CLI is installed at `C:\xampp\mysql\bin\mysql.exe`, but the connection attempt to localhost failed with Windows socket error 10061 (connection refused). No live schema or migration status could be read. No SQL or migrations were run for this handoff.
- **External data providers:**
  - Exchange rates: ExchangeRate-API, `https://open.er-api.com/v6/latest/{base}`; no API key is configured in the inspected code.
  - International gold spot/history: XAUS Gold Data API.
  - Jordanian local gold prices: GoldPrice JO.
  - Cryptocurrency market/history: CoinGecko public API.
- **Authentication:** PHP sessions and MySQL user records, with email verification, password reset, CSRF protection, role-based admin checks, and file-backed request throttling.

## 2. Current architecture

### Public and private pages

| Page / endpoint | Access and responsibility |
|---|---|
| `index.php` | Public currency converter and visitor-local recent conversion history. |
| `convert.php` | Public POST conversion endpoint; calculates a quote and returns/redirects with the result. It does not insert conversion rows into MySQL. |
| `gold.php` | Public gold reference prices, currency selection, calculator, and historical chart. |
| `crypto.php` | Public cryptocurrency market list, calculator, search/sort/pagination, and historical chart. |
| `market.php` | Compatibility redirect to the gold page. |
| `market-history.php` | Public JSON endpoint for supported cryptocurrency chart history; validates request type, coin, and period. |
| `plans.php` | Public plan and entitlement comparison; requires database plan data to render the plans. |
| `register.php`, `login.php`, `verify.php`, `resend-verification.php`, `forgot.php`, `reset.php` | Registration, authentication, email verification, resend, and password reset. |
| `logout.php` | POST-only, CSRF-protected logout. |
| `dashboard.php`, `logs.php`, `profile.php` | Authenticated account dashboard, account-local history, and profile/settings. Each calls `require_login()`. |
| `admin.php` | Admin-only user administration; calls `require_admin()`. |
| `initialize_admin.php` | CLI-only one-time bootstrap; refuses to create another admin once one exists. |

### Shared code and data flow

- `includes/header.php` renders guest navigation or authenticated navigation, adds the administrator link only for the admin role, and sets document direction from the selected language.
- `includes/auth.php` owns session setup, current-user checks, login/logout, CSRF tokens, and login/admin guards.
- `includes/users.php` contains account SQL and user/profile operations.
- `includes/security.php` contains filesystem-backed throttling and environment/config setting lookup.
- `includes/rates.php` handles exchange-rate provider requests, rate validation, currency-pair quotes, and supported-currency lists.
- `includes/market_data.php` handles gold and crypto provider requests, validation, caching, throttling, coin specifications, and market/history normalization.
- `assets/script.js` handles converter and shared browser interactions. `assets/history.js` handles IndexedDB history. `assets/market.js` handles gold/crypto market UI, calculators, currency changes, and charts.
- `includes/i18n.php` contains English and Arabic text. `includes/header.php` sets `lang` and `dir` (`ltr` for English, `rtl` for Arabic). `assets/style.css` contains shared and responsive styling.
- Market pages do not require a login and do not execute trades. Converter, gold prices/calculator, and crypto prices/calculator are public.

### Important file map

```text
.
|-- index.php                         Public currency converter
|-- convert.php                       Conversion endpoint
|-- gold.php                          Public gold page
|-- crypto.php                        Public cryptocurrency page
|-- market.php                        Legacy redirect to gold
|-- market-history.php                Crypto chart-history JSON endpoint
|-- plans.php                         Plan comparison
|-- register.php / login.php          Registration and login
|-- verify.php / resend-verification.php
|-- forgot.php / reset.php             Email verification and password reset
|-- dashboard.php / logs.php           Account dashboard and IndexedDB history
|-- profile.php / admin.php            Profile and administrator pages
|-- logout.php                         POST-only logout
|-- initialize_admin.php               CLI-only first-admin setup
|-- config.example.php                 Safe configuration template
|-- config.php                         Local settings; do not disclose secrets
|-- setup.sql                          Destructive fresh-database setup
|-- migrations/
|   |-- 20261127_email_verification.sql
|   |-- 20261127_profile_preferred_currency.sql
|   |-- 20261127_subscription_plans.sql
|   |-- 20261127_subscription_plans_assignment_start_correction.sql
|   `-- 20261127_subscription_tiers_usd.sql
|-- includes/
|   |-- db.php                         MySQL connection
|   |-- auth.php / security.php        Sessions, CSRF, request throttling
|   |-- users.php                      Account SQL and operations
|   |-- subscription.php               Plan/entitlement lookup and fallback
|   |-- converter.php                  Conversion calculations
|   |-- rates.php                      Exchange-rate API and cache
|   |-- market_data.php                Gold/crypto APIs, cache, normalization
|   |-- email.php                      Verification/reset email helpers
|   |-- i18n.php                       English and Arabic translations
|   `-- header.php                     Shared navigation/layout
`-- assets/
    |-- script.js                      Converter/shared browser interactions
    |-- history.js                     IndexedDB conversion history
    |-- market.js                      Gold/crypto UI, calculators, line charts
    `-- style.css                      Shared and responsive styles
```

The tree represents files present in the current working tree, not necessarily files committed to `main`. See [Git worktree state](#9-git-worktree-state).

## 3. Database schema and migration state

### Important safety warning

[`setup.sql`](setup.sql) explicitly drops and recreates `conversions` and `users`. It is destructive. **Never run it against an existing database.** No database reset, SQL update, or migration was performed while preparing this handoff.

### SQL-defined schema (not verified as live)

The inspected `setup.sql` defines:

- **`users`**
  - `id INT UNSIGNED AUTO_INCREMENT` primary key.
  - `username VARCHAR(50)` and `email VARCHAR(128)`, both unique and not null.
  - `password_hash VARCHAR(255)`, not null.
  - `role ENUM('admin','user')`, default `user`.
  - `preferred_currency CHAR(3)`, default `USD`.
  - `email_verified_at DATETIME NULL`.
  - `verification_token_hash CHAR(64) NULL`, `verification_expires DATETIME NULL`.
  - `reset_token_hash CHAR(64) NULL`, `reset_expires DATETIME NULL`.
  - `created_at DATETIME`, default current timestamp.
  - Verification-token index. Subscription migrations add `plan_code` and its index/FK.
- **`conversions`** (legacy)
  - `id INT UNSIGNED AUTO_INCREMENT` primary key; `user_id INT UNSIGNED` not null.
  - `from_currency CHAR(3)`, `to_currency CHAR(3)`.
  - `amount DECIMAL(15,2)`, `rate DECIMAL(18,6)`, `converted_amount DECIMAL(18,2)`.
  - `created_at DATETIME`, default current timestamp.
  - Indexes on user and creation date; FK to `users.id` with `ON DELETE CASCADE`.
- **`subscription_plans`** (migration-defined)
  - `plan_code VARCHAR(20)` primary key, name, summary/base price and currency, tentative-price flag, active flag, creation time; later migration adds `requires_expiration`.
- **`subscription_plan_entitlements`**
  - Composite primary key `(plan_code, feature_code)`, optional unsigned numeric limit, enabled flag; FK to plans with `ON DELETE CASCADE`.
- **`user_plan_assignments`**
  - `id BIGINT UNSIGNED AUTO_INCREMENT` primary key, user and plan FKs, start/end timestamps, assignment source, created timestamp; later migration adds billing interval and duration.
  - Assignment history index `(user_id, starts_at, id)`. User deletion cascades assignments; plan deletion is restricted.
- **`subscription_plan_prices`**
  - Composite primary key `(plan_code, billing_interval)`, interval enum (`monthly`, `annual`), duration days, decimal price, currency; FK to plans with `ON DELETE CASCADE`.

These are definitions from checked-in/current SQL only. **They are not confirmation of the live schema.** The current MySQL connectivity failure blocks confirming table/column presence, row contents, foreign keys, user records, or migration completion. The migration scripts do not create a migration-ledger table, so the files alone cannot prove which migrations ran.

### Migration order and defined effects

The order currently documented in [`README.md`](README.md) is:

1. `migrations/20261127_email_verification.sql` — adds verification fields/index to an existing schema and marks existing users verified using their account creation time. Fresh `setup.sql` already includes these fields.
2. `migrations/20261127_profile_preferred_currency.sql` — adds `preferred_currency` with USD default to an existing schema. Fresh `setup.sql` already includes it.
3. `migrations/20261127_subscription_plans.sql` — creates Free/Pro plans, base entitlement rows, user plan field/FK, assignments, and seeds current users to Free. Original seeded assignment `starts_at` is `users.created_at`.
4. `migrations/20261127_subscription_plans_assignment_start_correction.sql` — narrowly corrects matching migration-seeded, active Free assignments by setting `starts_at` to that assignment row's own `created_at`.
5. `migrations/20261127_subscription_tiers_usd.sql` — changes plan currency/pricing, adds expiration/billing support, Premium, monthly/annual prices, and a small set of crypto/gold trading entitlements.

For a fresh database, the README says to run setup first and skip migrations 1 and 2, then apply migrations 3–5 in order. For an existing database, setup must not be run. Each migration is one-time; inspect the actual live schema/data and use the checks in the README before considering any migration. If MySQL is still unavailable, stop before any database-dependent work.

### Existing conversion-history architecture

- Current conversion history is browser-local IndexedDB (`smartCurrencyLocalHistory`, version 2), keyed by `"guest"` or `"account:<id>"`.
- Current PHP source inspected does not query or insert into the legacy MySQL `conversions` table; the table remains in SQL and existing rows are intended to remain untouched.
- IndexedDB is device/browser-profile local and is not synchronized to a server or other devices. Owner keys separate guest and account views, but this is not a confidentiality boundary against a person with access to that browser profile or its developer tools.
- Subscription SQL still includes a legacy `conversion_history` entitlement (Free limit 50; Pro/Premium unlimited). The current local-history code does not enforce this entitlement limit. Treat this as a known architecture/entitlement cleanup item, not as evidence of a current MySQL history feature.

### Subscription seed and enforcement facts

- The SQL defines Free at $0; Pro at $5 monthly / $48 annually; Premium at $15 monthly / $144 annually. Paid terms are 30 days monthly and 365 days annually.
- Migration seed rows include favorite currencies, price alerts, historical charts, advanced statistics, legacy conversion history, `crypto_access`, and `gold_virtual_purchase`.
- The requested `crypto_portfolio`, `crypto_transaction_history`, `gold_portfolio`, and `gold_transaction_history` entitlement rows are absent from the migrations. They are named in the PHP fallback/UI but are not persisted by these SQL seeds.
- `includes/subscription.php` validates the four base entitlement codes and both monthly/annual price records. A missing/invalid plan or failed query returns a conservative Free fallback. `subscription_for_user()` selects an active, time-valid assignment and resolves expired/missing assignments to Free without rewriting assignment history.
- Helper checks for crypto and gold trading exist, but no virtual-trading endpoints, portfolio/history implementation, or trading database tables were found in the inspected code. Do not treat the helpers as an implemented trading feature or add trading now.
- `plans.php` is informational; plan purchase/payment or self-service plan changes are not implemented.

## 4. Feature review against current code

| Feature | Status | Current evidence and remaining verification |
|---|---|---|
| Public currency converter | **PARTIAL** | `index.php`, `convert.php`, `includes/converter.php`, `assets/script.js`; converter is separated from gold/crypto and uses the configured six-currency allowlist in `config.php`. Live conversion/browser testing was not completed for this handoff. |
| Exchange-rate API and cache | **PARTIAL** | `includes/rates.php`; uses ExchangeRate-API, validates rates, caches to a temporary file until provider refresh metadata, and may serve a stale quote up to 24 hours. Current provider/network behavior was not independently tested during this handoff. |
| Registration and login | **PARTIAL** | `register.php`, `login.php`, `includes/users.php`, `includes/auth.php`; code includes password hashing, verification-required login, prepared statements, session and throttling logic. MySQL-backed registration/login was not tested because MySQL is unavailable. |
| Email verification and password reset | **PARTIAL** | `verify.php`, `resend-verification.php`, `forgot.php`, `reset.php`, `includes/email.php`; token hashes and expiration checks exist. Actual mail transport and token flows were not tested. |
| Profile and preferred currency | **PARTIAL** | `profile.php`, `includes/users.php`; code is present. Database-backed profile reads/updates were not tested. |
| Dashboard | **PARTIAL / BLOCKED** | `dashboard.php` calls `require_login()`, loads account/plan data, displays account-specific local history and stats. Live authenticated dashboard testing is blocked by MySQL unavailability. |
| Guest/auth/admin navigation and private-page checks | **PARTIAL** | `includes/header.php`, `includes/auth.php`, `admin.php`, `dashboard.php`, `logs.php`, `profile.php`; server guards are present on private pages. Guest rendering is reflected in the code and prior market browser checks; signed-in/admin E2E checks were not completed. |
| IndexedDB local conversion history | **PARTIAL** | `assets/history.js`, `index.php`, `dashboard.php`, `logs.php`; storage and owner-key filtering, delete/clear, and account/guest separation are implemented. Multi-account, logout/login, and browser persistence scenarios were not fully E2E-tested in this handoff. |
| Free/Pro/Premium plan display and server entitlement lookup | **FAIL / INCOMPLETE** | `includes/subscription.php`, `plans.php`, subscription migrations; expiry-aware lookup and fallback exist, but requested portfolio/transaction entitlements are missing from SQL seed, legacy conversion-history entitlement remains, and DB state is unknown. |
| Public gold page and dynamic display currency | **VERIFIED in current checkout** | `gold.php`, `includes/rates.php`, `includes/market_data.php`, `assets/market.js`, `includes/i18n.php`, `assets/style.css`; see the detailed Phase 6.3.2 section below. |
| Public crypto markets and charts | **PARTIAL** | `crypto.php`, `includes/market_data.php`, `market-history.php`, `assets/market.js`; API list, UI controls and real-data chart request paths are present. Interactive browser testing and the exact live response count were not independently verified in this handoff. |
| English/Arabic and responsive design | **PARTIAL** | Translation dictionary, direction-aware shared header, market CSS/UI are present. Arabic RTL and a 360px viewport were exercised for the gold page; other pages/devices were not comprehensively tested. |
| Security controls | **PARTIAL** | Code inspection confirmed CSRF helpers, prepared user SQL, output escaping, role guards, session protections, expiring hashed tokens, and file-backed throttles. This was not a dedicated security/penetration review; do not interpret it as a security sign-off. |
| Live database schema and applied migrations | **BLOCKED / UNVERIFIED** | MySQL connection refused; no live schema or migration records were inspected. |

### Phase 6.3.1 audit-result reconciliation

The prior audit summary reported Gold PASS only for the then-implemented JOD/USD behavior and said dynamic currency was still pending; it reported Crypto, converter, navigation/authentication, IndexedDB, and dashboard as partial, and subscription entitlements as incomplete. The current checkout has since changed the gold currency behavior: current code and the preceding browser validation confirm dynamic provider-driven gold currencies. **Use the current code and test evidence here, not the stale “JOD/USD only” note.** The other partial/blocked statuses remain unless new tests and database access establish more.

## 5. Phase 6.3.2 — dynamic gold display currency

### Current implementation

- `gold.php` calls `get_supported_currency_rates("USD")` and builds the option list from the provider response, after filtering to uppercase three-letter codes and positive numeric rates in `includes/rates.php`. The converter's `CURRENCIES` allowlist remains separate and unchanged.
- JOD is selected by default when supported; USD is the fallback if JOD is unavailable. The gold page remains public.
- `assets/market.js` stores/restores a local browser selection and recalculates from original source values. International gold values have USD source values; Jordanian market buy/sell rows retain JOD source values and are converted once to the selected display currency.
- The selected currency updates 24K/22K/21K/18K gram spot values, 24K ounce/kilogram, Jordanian buy/sell references, coin values, calculator values, and gold chart values/tooltips. The interface displays currency code/symbol, source/last-update information, and warns about stale/unavailable rates.
- `includes/market_data.php` centralizes coin assumptions: Rashadi 100 Kurush, 7.216 g at 0.917 fineness (Numista source); English sovereign, 7.98 g at 22/24 fineness (Royal Mint source). These are calculated reference metal values, not market buy/sell quotations. The source URLs are present in code and README; source facts were not independently re-researched while preparing this handoff.
- Jordanian local prices are identified as JOD-source data. Other selected currencies display converted Jordanian reference values, not local jeweller quotations in the visitor's country. International spot prices remain separately identified.
- Gold history uses XAUS provider observations (up to five years) and exposes 7-, 30-, 90-, and 365-day ranges. It plots provider data only; no synthetic historical prices are generated.

### Browser evidence from the preceding Phase 6.3.2 work

The previous implementation session recorded these actual browser checks:

- Provider response returned **166 supported currency codes at that test time**. This is a measurement from that run, not a guarantee of the provider's future list.
- Required currencies JOD, USD, SAR, AED, EGP, KWD, EUR, and GBP were selectable.
- Changing currency updated all 16 displayed gold prices and calculator/chart values from the original source currency; chart tooltips followed the selected currency/karat.
- JOD defaulted when no saved preference existed; a chosen preference persisted in local storage and was restored on return.
- Unsupported stored currency handling was exercised; the UI fell back to a supported currency and showed a warning.
- Guest access, Arabic RTL, and a 360px mobile viewport without horizontal page overflow were checked.

**Reconcile the task prompt:** The latest supplied requirement says dynamic gold currency is still pending, but current code and prior browser evidence show the core Phase 6.3.2 work is already present. The next agent should review this implementation against requirements and identify any actual gap before editing; do not blindly redo the phase.

## 6. Cryptocurrency and market-data notes

- `includes/market_data.php` requests CoinGecko markets in USD with `per_page=100`, `page=1`, market-cap order and 24-hour change. The UI shows the first 20, supports local search by name/symbol, sorting by market cap/price/change, and pagination.
- Crypto history is fetched only when requested, for a coin in the fetched market list. Supported period values are 1, 7, 30, 90, and 365 days. The provider-returned prices are exposed as chart points; unavailable data is reported rather than fabricated.
- Cache freshness is 5 minutes; valid cached market responses may be served stale for up to 1 hour on provider errors. Request guards allow at most four CoinGecko requests per minute and one GoldPrice JO request per minute. Providers are external and can still fail or change response limits.
- The exact number of cryptocurrency rows actually returned by CoinGecko was **not independently measured in this handoff**. Do not claim that 100 were returned merely because `per_page=100` is requested.
- Gold providers and coin source links are described in [README.md](README.md). Local GoldPrice JO data may identify a bulletin or an estimate; estimates are labelled separately in the UI.

## 7. Subscription and product decisions to preserve

### Plan and access policy

- **Free:** $0; public currency conversion, public gold and crypto prices, public calculators, and local conversion history.
- **Pro:** $5 monthly / $48 annually; 30-day monthly period / 365-day annual period; planned virtual crypto trading, crypto portfolio, and crypto transaction history.
- **Premium:** $15 monthly / $144 annually; 30-day monthly period / 365-day annual period; all Pro features plus planned virtual gold trading, gold portfolio, and gold transaction history.
- Gold prices/calculator, crypto prices/calculator, and currency conversion are public/free. Viewing public market prices is not a paid entitlement.
- Trading, when implemented in a later approved phase, is virtual only. No real financial transactions or real wallet connections.
- Guests cannot trade or save account-based trading transactions. Expired subscriptions must block new trades but must not delete existing transaction history. Future histories must be stored in MySQL and scoped to the owning user; never allow cross-user reads.
- Conversion history remains in browser IndexedDB, separated by guest/account owner key; do not move it back to MySQL.

### Do not implement in this handoff or before the applicable phase

- Do not implement PayTabs or real payments.
- Do not implement real trading, wallet connections, or premature trading tables.
- Do not change prices or term durations.
- Do not make public market price viewing a paid feature.
- Do not run `setup.sql`, reset the database, drop tables, delete user data, or infer migration status from old reports.
- Do not overwrite or clean the pre-existing dirty worktree.

## 8. Validation performed and limitations

### Verified during this handoff

- PHP syntax: **33 PHP files passed** `php -l`.
- JavaScript syntax: **3 files passed** `node --check`.
- `git diff --check`: **passed**. Git printed only line-ending conversion warnings for existing modified files (`includes/rates.php`, `index.php`, `reset.php`); no whitespace errors were reported.
- Read-only source review covered the pages, provider/cache logic, migration SQL, README instructions, and current Git status/log.
- No PHP page was connected to a live MySQL database during syntax checks, and no database data was changed.

### Not verified / blocked

- Live MySQL connectivity, schema, applied migration state, real plan rows, account records, and database-dependent flows: **BLOCKED** (localhost connection refused).
- Registration/login, email delivery, profile updates, dashboard with a real account, admin management, expiration against live assignments, and authenticated cross-account history behavior: **not end-to-end tested**.
- Crypto live market response count, browser search/sort/pagination, and chart period behavior against the current provider: **not independently tested in this handoff**.
- Broad security assessment and full application-wide visual/accessibility testing: **not performed**.
- Gold coin reference links and numerical assumptions are centralized and visible in source, but source validation was not repeated for this document.

## 9. Git worktree state

Captured before creating this handoff:

- Branch: `main`, tracking `origin/main`, at `7d16945` (`Create API Currency.txt`).
- `HEAD` equals `origin/main` (`0` commits ahead, `0` behind). `upstream/main` is shown at `cb8f360`.
- Recent commits: `7d16945`, `52d589d`, `cb8f360`.
- No staged changes were shown.
- Tracked diff: **19 files**, approximately **1,786 insertions and 318 deletions**. Modified tracked files include `README.md`, `admin.php`, `assets/script.js`, `assets/style.css`, `azure-pipelines.yml`, `config.example.php`, `forgot.php`, `includes/auth.php`, `includes/header.php`, `includes/rates.php`, `includes/users.php`, `index.php`, `login.php`, `logs.php`, `reset.php`, and `setup.sql`. Deleted tracked files: `.claude/settings.json`, `includes/conversions.php`, and `includes/history_table.php`.
- Untracked work includes the current market/account implementation (`gold.php`, `crypto.php`, `convert.php`, `dashboard.php`, `profile.php`, `plans.php`, `register.php`, `verify.php`, `market-history.php`, multiple `includes/` and `assets/` files, and the `migrations/` directory), plus `CURRENCY_PROJECT_HANDOFF.md`, `smart-currency-converter-main.rar`, and a strangely named file `"tatus --short"`.
- These modifications/deletions/untracked files predate creation of this document. Do not assume the untracked implementation is committed. Do not delete, restore, reset, stage, or rewrite any of it without explicit direction.

After this document is created, the only intended additional worktree change is the new untracked `AI_HANDOFF.md`.

## 10. Known gaps and risks

1. **Database is unavailable.** No live schema/migration facts can be safely asserted until MySQL is restored and inspected read-only.
2. **Entitlements are incomplete.** Four planned Pro/Premium portfolio and transaction-history features have no SQL entitlement rows. Legacy conversion-history rows remain although conversion history is now local IndexedDB and that limit is not enforced there.
3. **No migration ledger.** Determine migration status from actual live columns/tables/data; never rerun scripts merely because a file exists.
4. **Subscription and trading UI are not a purchase/trading implementation.** Pricing and entitlement display do not grant paid accounts or implement trades.
5. **Account/browser history is local.** It does not synchronize, and browser-local owner keys are not server-side security.
6. **Public provider dependencies.** API outages, stale data, changed limits, and changed formats may affect public market pages; provider values must not be replaced with invented values.
7. **Password policy mismatch:** registration/admin initialization require at least 12 characters, while `reset.php` accepts passwords from 8 bytes. Review this discrepancy in an appropriate security/password-policy task; do not silently change it as part of the gold phase.
8. **Worktree is heavily dirty.** Several substantial current features and all migration files are untracked. Preserve them.

## 11. Roadmap (in the agreed order)

1. **Immediate: Phase 6.3.2 — dynamic gold display currency.** Start by auditing the implementation already present in this checkout against the requested requirements and its recorded browser evidence. Fix only confirmed gaps; do not recreate working behavior.
2. Complete missing Pro/Premium entitlements and safely remove/reconcile the legacy conversion-history entitlement, without changing plan prices/durations or public access.
3. Restore MySQL connectivity; inspect live schema and data read-only; compare with the migration SQL. Do not assume migration state.
4. Propose only necessary additive migrations, explain exact effects, and wait for approval before applying any migration.
5. Test guest, Free, Pro, Premium, expired subscription, and administrator cases, including expiry enforcement and user-history isolation.
6. Complete end-to-end testing across currency conversion, gold, crypto, local history, and dashboard; review security and data isolation.
7. Only after these gates, begin **Phase 6.4 — PayTabs Sandbox integration research/implementation**, following a separate approved scope.

## START HERE — INSTRUCTIONS FOR THE NEXT AI AGENT

1. Read this `AI_HANDOFF.md` first, then inspect the actual current files and Git status before proposing or making changes. The older `CURRENCY_PROJECT_HANDOFF.md` is stale and must not override current code.
2. Preserve all pre-existing modified, deleted, and untracked files. Do not reset, clean, revert, stage, or overwrite them. Do not run `setup.sql`, migrations, or destructive SQL.
3. The starting scope is Phase 6.3.2 only. The user-provided prompt calls dynamic gold currency pending, but the current checkout already has provider-driven currency selection and recorded browser validation. Verify the current code and its evidence first; implement only a gap that is actually confirmed.
4. MySQL was unreachable during this review. Check connectivity before database work; if available, inspect the live schema and migration/data state read-only before recommending changes. Never infer that a migration was or was not applied.
5. Do not start Phase 6.4, payment integration, trading, schema changes, or unrelated refactoring until the current phase has been reviewed and explicitly approved.
6. Report exact changed files, tests actually run, database/migration limitations, and any remaining blockers. Keep public market viewing and calculators free and unauthenticated.
