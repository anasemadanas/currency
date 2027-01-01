# Smart Currency Converter (PHP + MySQL)

A plain PHP port of the original Java/Spring Boot app: live exchange rates,
browser-local conversion history, public market data, user accounts, and an admin area.

Currencies: the converter allowlist is USD, EUR, GBP, JPY, CAD, and JOD (edit
`CURRENCIES` in `config.php` to change). The gold display selector separately
uses the valid currencies returned by the exchange-rate provider.

## Requirements

- XAMPP 8.2 (PHP 8.2 + MariaDB/MySQL), installed at `C:\xampp`
- Internet access (rates come from https://open.er-api.com, no API key needed)

## First-time setup

1. Start **MySQL** from the XAMPP Control Panel.
2. Copy the config (already done if `config.php` exists):
   ```
   copy config.example.php config.php
   ```
3. Create the database and tables (this also wipes existing data, so only run it once):
   ```
   C:\xampp\mysql\bin\mysql.exe -u root < setup.sql
   ```

For an existing database, do not run `setup.sql`. Apply only missing
migrations, in this order:

1. `migrations/20261127_email_verification.sql` adds verification fields and
   marks existing accounts verified.
2. `migrations/20261127_profile_preferred_currency.sql` adds the preferred
   currency column with a USD default.
3. `migrations/20261127_subscription_plans.sql` adds the Free/Pro plan schema
   and assigns existing users to Free.
4. `migrations/20261127_subscription_plans_assignment_start_correction.sql`
   corrects the start date of affected initial Free assignments from step 3.
5. `migrations/20261127_subscription_tiers_usd.sql` adds Premium, USD monthly
   and annual pricing, assignment billing intervals, and expiry support.

For a new database, run `setup.sql` first, then apply steps 3 through 5. The
fresh schema already includes the email-verification and preferred-currency
columns from steps 1 and 2. For an existing database, never run `setup.sql`;
apply only the migrations that are not already present.

Each migration is a one-time operation. Before considering step 3, check
whether its schema is already present:

```powershell
$mysql = 'C:\xampp\mysql\bin\mysql.exe'
& $mysql -u root smart_currency -e "SELECT (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'plan_code') AS plan_code_column, (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('subscription_plans', 'subscription_plan_entitlements', 'user_plan_assignments')) AS subscription_tables;"
```

The expected values for an applied migration are `plan_code_column = 1` and
`subscription_tables = 3`. If all three tables exist, verify the seed data
before deciding whether the migration completed:

```powershell
& $mysql -u root smart_currency -e "SELECT plan_code FROM subscription_plans ORDER BY plan_code; SELECT plan_code, COUNT(*) AS entitlement_count FROM subscription_plan_entitlements GROUP BY plan_code ORDER BY plan_code;"
```

The plans should be `free` and `pro`, with five entitlement rows for each. If
the migration is already applied, do not run it again. If the schema check
shows a partial migration, inspect the database before taking action rather
than rerunning the script.

From the project directory, apply step 3 only when those checks confirm it is
not already applied:

```powershell
Get-Content .\migrations\20261127_subscription_plans.sql | C:\xampp\mysql\bin\mysql.exe -u root smart_currency
```

Step 4 must only be considered after step 3 and after reviewing its SQL. Check
whether affected rows remain with:

```powershell
& $mysql -u root smart_currency -e "SELECT COUNT(*) AS pending_corrections FROM user_plan_assignments a JOIN users u ON u.id = a.user_id WHERE a.assignment_source = 'migration' AND a.plan_code = 'free' AND a.ends_at IS NULL AND a.starts_at = u.created_at AND a.starts_at <> a.created_at;"
```

Only a nonzero result indicates rows targeted by the correction; zero means no
correction is pending. Do not rerun the original subscription migration to
apply this correction. If rows are pending, review step 4's SQL and apply it
once with:

```powershell
Get-Content .\migrations\20261127_subscription_plans_assignment_start_correction.sql | C:\xampp\mysql\bin\mysql.exe -u root smart_currency
```

Apply step 5 only after steps 3 and 4. Check whether it has already been
applied:

```powershell
& $mysql -u root smart_currency -e "SELECT (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'subscription_plans' AND column_name = 'requires_expiration') AS expiration_column, (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'user_plan_assignments' AND column_name IN ('billing_interval', 'duration_days')) AS assignment_columns, (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'subscription_plan_prices') AS price_table;"
```

For an applied migration, the expected values are `expiration_column = 1`,
`assignment_columns = 2`, and `price_table = 1`. Also verify that the Premium
plan exists and that each plan has monthly and annual prices:

```powershell
& $mysql -u root smart_currency -e "SELECT plan_code, billing_interval, duration_days, price, currency FROM subscription_plan_prices ORDER BY plan_code, billing_interval; SELECT plan_code FROM subscription_plans WHERE plan_code = 'premium';"
```

If these checks confirm the migration is already applied, do not run it again.
If the schema is partial or the data is inconsistent, inspect it before taking
action rather than rerunning the migration. When the checks confirm it is not
applied, run this once from the project directory:

```powershell
Get-Content .\migrations\20261127_subscription_tiers_usd.sql | C:\xampp\mysql\bin\mysql.exe -u root smart_currency
```

## Run

From this folder:

```
C:\xampp\php\php.exe -S localhost:8000
```

Open http://localhost:8000. The converter, gold prices, and cryptocurrency
prices are public. Guests have a separate local history; signed-in users see
only history keyed to their account in IndexedDB on this browser/device.
Guest history is never merged into an account. Local history does not
synchronize between devices and can be lost if browser data is cleared.

## First administrator

Fresh database setup no longer inserts a shared administrator account. Create
the first administrator from a local terminal after the tables exist. The
initializer is CLI-only, refuses to run if an administrator already exists,
and does not change existing users.

In PowerShell, enter a hidden password prompt and run:

```powershell
$secure = Read-Host "Initial administrator password" -AsSecureString
$env:ADMIN_INITIAL_PASSWORD = [Net.NetworkCredential]::new("", $secure).Password
& C:\xampp\php\php.exe .\initialize_admin.php
Remove-Item Env:ADMIN_INITIAL_PASSWORD
```

The initializer prompts for username and email and requires at least 12 Unicode
characters, with a maximum of 72 UTF-8 bytes. The same policy applies to
registration, administrator-created accounts, password reset, and password
changes. If the command fails, correct the reported issue and run it again.
Never rerun `setup.sql` against an existing database: it drops the app's tables
and data.

## Password reset email

Set `APP_BASE_URL` to the public site URL and `MAIL_FROM` to a sender address in
the local `config.php` (or the matching environment variables). Configure PHP's
mail transport through the host. Use HTTPS for `APP_BASE_URL` in production.
Until mail is configured and verified, new users cannot receive verification
links and cannot log in. Reset and verification pages return generic responses
where appropriate and never print action tokens.

## Pages

| Page         | Who        | What                                              |
|--------------|------------|---------------------------------------------------|
| `login.php`  | everyone   | Log in                                            |
| `register.php` | everyone | Register; new accounts require email verification |
| `verify.php` | everyone | Verify an email address                           |
| `resend-verification.php` | everyone | Request another verification email |
| `profile.php` | logged in | View and update account settings                 |
| `forgot.php` | everyone   | Request password reset instructions by email     |
| `reset.php`  | everyone   | Set a new password from an emailed reset link     |
| `index.php`  | everyone   | Public converter and recent local history for the current visitor |
| `gold.php`   | everyone   | Public gold reference prices, history chart, and calculator |
| `crypto.php` | everyone  | Public cryptocurrency prices and calculator |
| `market.php` | everyone  | Compatibility redirect to the gold page |
| `dashboard.php` | logged in | Account details, subscription, and local conversion history |
| `logs.php`   | logged in  | Full local conversion history for the signed-in account |
| `plans.php`  | everyone   | Subscription plan and entitlement comparison     |
| `admin.php`  | admin only | List users, create users                          |

## Notes

- Rates are cached on the server until the provider's stated next update (with
  a bounded fallback if that timestamp is missing). If the provider is
  unavailable, a cached quote up to 24 hours old may be used with a stale-data
  warning.
- New conversion history is saved only in browser IndexedDB and is scoped to
  either the guest visitor or the signed-in account on that browser. It is not
  uploaded, merged across identities, or synchronized. Existing MySQL
  `conversions` rows are legacy records; the application leaves them untouched
  and does not add new conversion rows.
- Gold and cryptocurrency prices, available charts, and calculators are
  public reference data on separate pages; they do not require an account or
  subscription and do not execute trades.
- Gold spot prices and up to five years of daily closing data come from the
  keyless [XAUS Gold Data API](https://xaus.com/api/). The page offers 7-, 30-,
  90-, and 365-day chart ranges and only plots provider-returned observations.
  Gold is displayed in JOD by default when JOD is present in the provider's
  supported currencies. The selector is built from all valid currency codes
  returned with the cached USD-base response from ExchangeRate-API, and a
  visitor's choice is saved in browser-local storage. International spot prices
  use the USD source value; Jordanian jeweller prices retain their JOD source
  value. Each is converted once into the selected currency using the provider's
  USD-base rates. Displayed values include the currency symbol and code, and
  non-JOD Jordanian prices are reference conversions, not local quotations for
  the visitor's country. The page shows the provider and last update time.
  Current local shop sell/buy prices come from the
  [GoldPrice JO API](https://goldpricejo.com/en/api), which republishes the
  General Syndicate of Jewellery Shop Owners bulletin. The feed is licensed
  CC BY 4.0 and requires a visible "Source: GoldPrice JO" link. Local prices
  exclude workmanship; provider estimates are explicitly labelled and are not
  presented as an issued bulletin. Responses are cached for five minutes and
  the app enforces the provider's one-request-per-minute limit.
  Rashadi 100 Kurush reference specifications use [Numista](https://en.numista.com/34989);
  English sovereign specifications use [The Royal Mint](https://www.royalmint.com/sovereign/all/1887-Victoria-Gold-Sovereign/).
  Coin values are calculated spot-metal values in the selected display currency,
  not market buy/sell prices.
- The cryptocurrency page uses CoinGecko's keyless markets and historical
  endpoints. It displays the API's available top 100 USD markets with local
  search, sorting, and pagination; historical requests are made only when a
  chart is requested. The application allows at most four CoinGecko requests
  per minute, below the provider's documented shared, variable keyless limit of
  about five requests per minute. CoinGecko requires attribution
  ([API documentation](https://docs.coingecko.com/docs/keyless-public-api)).
  Market responses are cached for five minutes and real cached values may be
  served for up to one hour during provider errors; otherwise unavailable data
  is reported rather than fabricated.
- Password reset links expire after 30 minutes; only a SHA-256 token hash is
  stored. Delivery uses PHP's configured `mail()` transport.
- Registration verification tokens are also stored as SHA-256 hashes, expire
  after 24 hours, and become unusable after verification or resend.
- Login and reset requests are throttled using lock-protected files in the
  system temporary directory. Ensure the PHP process can write there and that
  the temporary directory is private to the application user in production.
- All SQL with user input uses prepared statements (procedural mysqli).
- All output is escaped with `htmlentities()`; every form has a CSRF token.
- Code layout: pages handle the request and render; account SQL lives in
  `includes/users.php`; rate and public market API calls are in
  `includes/rates.php` and `includes/market_data.php`;
  sessions/login/CSRF are in `includes/auth.php`.
- Rates are provided by [ExchangeRate-API](https://www.exchangerate-api.com).
