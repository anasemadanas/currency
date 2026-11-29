# Currency Project — Handoff / Continuation Notes

**Last updated:** 2026-11-27  
**Project folder:** `C:\Users\D4RK\Documents\Git\currency`  
**Stack:** Plain PHP 8.2, MySQL (XAMPP), HTML/CSS/JavaScript; no framework.

## How to continue in a new ChatGPT conversation

1. Upload this file to the new conversation.
2. Tell the assistant: **"اقرأ ملف handoff وكمّل معي من آخر نقطة. لا تعيد تنفيذ مراحل خلصت، وخلينا نمشي خطوة خطوة ونراجع تقرير Codex قبل المرحلة التالية."**
3. Keep working in the existing local project. Do not recreate the app or reset its database.

## Project goal

A currency-converter web application with a public conversion experience and authenticated users who can save conversion history and use account features. The project is being built in planned phases, with Codex implementing code and ChatGPT helping review reports, plan safe next steps, and troubleshoot commands/results.

## Technology / local environment

- PHP 8.2, plain PHP (not Laravel or another framework)
- MySQL through XAMPP
- Database: `smart_currency`
- Local development server command:
  ```powershell
  C:\xampp\php\php.exe -S localhost:8000
  ```
- MySQL CLI command:
  ```powershell
  C:\xampp\mysql\bin\mysql.exe -u root smart_currency -e "..."
  ```
- Start MySQL in XAMPP Control Panel before using database CLI commands.
- The exchange-rate API currently used is: `https://open.er-api.com/v6/latest/{base}`

### PowerShell migration command

PowerShell does not accept the Unix-style `<` input redirection in this context. Use:
```powershell
Get-Content .\migrations\MIGRATION_FILE.sql | C:\xampp\mysql\bin\mysql.exe -u root smart_currency
```
Replace `MIGRATION_FILE.sql` with the actual migration filename.

**Safety:** Do not run `setup.sql` on an existing database; it is destructive (drops/recreates tables). Before rerunning any migration, inspect whether its changes already exist. Duplicate-column errors mean check the schema before taking action; don't blindly rerun.

## Phase roadmap and status

1. **Public converter / core:** Reported implemented. Public conversions work without login; logged-in users can have their own history. Caching/stale-rate fallback and related security improvements were reported. MySQL testing was initially unavailable, but later the database was started and used in subsequent phases.
2. **Registration, login, email verification:** Implemented in code, but email sending/SMTP delivery still needs configuration and real testing. Registration uses validation, prepared statements, password hashing, CSRF, rate limits, verification-token hashing, and a 24-hour expiry (per Codex report). Do not assume email delivery is working until tested.
3. **Profile/account settings:** Reported implemented. Username updates with duplicate checks; password change validates current password, hashes new password, rate-limits, and rotates current session/CSRF; preferred currency is saved and used as the converter default for logged-in users. Email remains read-only pending a secure verification flow.
4. **Dashboard:** Reported implemented. Authenticated dashboard with account information, stats, recent history, and links. Conversion queries are scoped to the signed-in user's ID. A two-user isolation test was not performed live at the time of the report.
5. **Plans and entitlements (Free/Pro):** Codex was implementing this when the Credits ran out. A progress report was received, but the final report had not yet been pasted/reviewed. See Phase 5 section below.
6. **Payments:** Not started. First decide on payment provider/gateway options suitable for Jordan and verify current merchant availability/requirements before implementation.
7. **Gold/metals feature:** Deferred; not part of current work.
8. **Future advanced features:** Not started; avoid expanding scope prematurely.

## Phase 1 — Core converter/security (reported complete)

Reported work included:
- Public converter; logged-in users can save their own conversion history.
- Rate timestamp/cache behavior and stale-rate fallback.
- Password-reset infrastructure improvements.
- Removed default admin credentials from fresh DB provisioning.
- PHP syntax, JS, diff, and rate-related checks reported passing.
- MySQL tests were initially unavailable, so distinguish early checks from later database-backed checks.

Suggested architectural separation discussed: `index.php` for rendering, `convert.php` endpoint, converter logic in `includes/converter.php`, rate/provider/cache helpers in `includes/rates.php`. Confirm actual files in the project if needed; don't assume every suggested refactor was completed.

## Phase 2 — Registration/authentication (reported complete, mail delivery pending)

Codex reported adding:
- `register.php`
- `verify.php`
- `resend-verification.php`
- `includes/email.php`
- `migrations/20261127_email_verification.sql`

Reported changes also touched `includes/users.php`, `login.php`, `forgot.php`, `setup.sql`, `assets/script.js`, and README.

Reported design: validation, prepared SQL, `password_hash`, CSRF, rate limits, fixed role assignment, hashed SHA-256 email-verification token with 24-hour expiration; existing accounts were marked verified in migration.

**Email verification caveat:** SMTP / `mail()` delivery is not configured or confirmed. A prior registration test did not create the expected new user or deliver email; subsequent schema/migration troubleshooting occurred. Test mail delivery later, once configured.

## Phase 3 — Profile/account settings (reported complete)

- Authenticated `profile.php` page.
- Username change with duplicate checks.
- Password change checks current password, hashes new one, rate limits, rotates current session and CSRF token.
- Preferred currency selected from existing configured `CURRENCIES`, stored in DB and applied as logged-in converter default.
- Email is read-only for now.
- Other active sessions are not revoked because session tracking was not implemented.

Migration previously associated with this phase:
`migrations/20261127_profile_preferred_currency.sql`
```sql
ALTER TABLE users
    ADD COLUMN preferred_currency CHAR(3) NOT NULL DEFAULT 'USD';
```
The user saw a duplicate-column error when attempting to apply it; `SHOW COLUMNS` confirmed `preferred_currency` already existed. Do not rerun without checking.

## Phase 4 — Dashboard (reported complete)

- `dashboard.php` authenticated overview.
- `dashboard_conversions_for_user()` in `includes/conversions.php`, queries scoped by logged-in user ID.
- Dashboard link added to `includes/header.php`; responsive CSS.
- Tests reportedly included PHP lint, diff, guest redirect, authenticated rendering via temporary session fixture and real DB, existing user query, empty-history query for a nonexistent ID, and public converter/login/registration/profile checks.
- No DB schema change reported for this phase.

## Phase 5 — Subscription Plans & Entitlements (final report pending)

### Intended product rules from the Phase 5 request

Two plans:
- **Free**: code `free`, price 0 JOD, default active plan.
- **Pro**: code `pro`, configurable/tentative JOD price, future upgrade plan; no user-facing Pro activation in this phase.

Feature matrix intended:
| Feature | Free | Pro |
|---|---:|---:|
| Conversion history | 50 records | Unlimited |
| Favorites | 3 | 20 |
| Alerts | 0 | 20 |
| Historical charts | Basic/unavailable | Available |
| Advanced statistics | No | Yes |

Implementation scope requested:
- Centralized plan metadata and entitlement helper (expected `includes/subscription.php`).
- Additive migration, plan catalog, current `users.plan_code`, and plan-assignment history table.
- Existing users assigned Free during migration; new users assigned Free during registration.
- Free history cap enforced on the **server** at save path (likely `add_conversion()`), not just UI. Preserve existing history; do not delete old records.
- Pro unlimited history; no payment integration or Pro activation path yet.
- Plans page (`plans.php`) with pricing/features/current-plan display. Guests get register/login links; no payment buttons.
- Dashboard shows current plan and relevant limits.
- Admin permissions remain role-based and independent from plan; admin should still be assigned Free.
- Avoid payment tables, gold feature, alerts implementation, chart implementation, admin subscription management, OAuth, or unrelated refactoring.

### Codex progress report (not the final report)
Codex said it inspected the project and actual database before changes. The existing conversion save path was `add_conversion()`, identified as the correct enforcement point. It intended to use additive tables, a `users.plan_code` default, plan assignment history, and explicit Free assignment at registration. It also planned row-locking while checking the 50-record limit to avoid race conditions.

Codex reported:
- Schema initially contained only `users` and `conversions`, one account and three conversions, with `users.plan_code` absent.
- It applied its new additive migration locally, seeded Free and Pro plan metadata, assigned the existing account to Free, and created an initial plan-assignment history row without changing conversions.
- It tested a disposable newly registered Free account, reached 50 saved records, and verified a direct CSRF-protected POST to `convert.php` still returned the conversion result with a “not saved” warning when the cap was reached. It reported the next save was rejected from persistence.
- It removed only that temporary test account and its test history. Existing DB was reported back at one user and three conversions.
- Guest and authenticated access to `plans.php`, dashboard Free-plan section, and public converter tests reportedly passed.
- PHP lint and `git diff --check` reportedly passed.
- It was still doing a final security/scope review; **the full final report has not been reviewed yet**.

### Phase 5 review checklist — do not mark complete until the final report is checked

- [ ] Get and review the full Codex final report, not just the progress excerpt.
- [ ] Confirm migration filenames, exact tables/columns, and migration applied status.
- [ ] Confirm existing user(s) and new registrations are assigned `free`.
- [ ] Confirm assignment-history record is written and plan metadata is centralized.
- [ ] Confirm no ordinary user can change `plan_code` via form, request, URL, or endpoint.
- [ ] Confirm Pro has no accidental activation or payment path.
- [ ] Confirm the Free 50-history cap is server-side and concurrency-safe, and existing records are preserved.
- [ ] Confirm behavior at limit: conversion remains usable if intended, but saving is blocked with clear warning (verify exact behavior from report/code).
- [ ] Confirm admin is still role-based and remains on Free plan.
- [ ] Confirm plans page/dashboard display accurate entitlements and current plan.
- [ ] Review tests and explicitly note any skipped/untested cases.
- [ ] Confirm only intended files were changed and `git diff --check` is clean.

**Migration caution:** The Phase 5 migration was reported as already applied to the local `smart_currency` database. Do not tell the user to re-run it unless the final report or schema inspection confirms it was not applied.

## Known database notes

- DB name: `smart_currency`.
- Account previously seen: `admin`, `admin@example.com`, role `admin` (avoid using or exposing any credentials; none are documented here).
- Before Phase 5, database had one user and three saved conversions per Codex's schema/data inspection. Temporary Phase 5 test account was reportedly removed afterward.
- The actual DB schema changed over time; check live schema rather than relying solely on this handoff.

Useful safe inspection commands:
```powershell
C:\xampp\mysql\bin\mysql.exe -u root smart_currency -e "SHOW TABLES;"
C:\xampp\mysql\bin\mysql.exe -u root smart_currency -e "SHOW COLUMNS FROM users;"
C:\xampp\mysql\bin\mysql.exe -u root smart_currency -e "SELECT id, username, email, role, plan_code FROM users;"
```
If `plan_code` is absent, that last query will fail; inspect the columns first.

## Workflow / collaboration preferences

- Use Jordanian Arabic for explanations.
- Proceed step by step, with one phase or one troubleshooting step at a time.
- Codex implementation prompts should generally be in English, clear, scoped, and include safety constraints/tests.
- User runs prompts in Codex and pastes reports/terminal output back for review.
- Do not jump to the next phase until the current phase's final report is reviewed and approved.
- Give PowerShell commands compatible with Windows/PowerShell (avoid Bash syntax such as `<` redirects).
- Protect the existing DB and code: avoid destructive resets, don't assume migrations are safe to rerun, and inspect before making changes.
- Explain what commands do before asking the user to run them, and avoid large batches of steps when a single step is enough.

## Immediate next action

Wait for the **full Codex final report for Phase 5**. Review it against the checklist above. If satisfactory, mark Phase 5 as complete and then plan Phase 6 (payments) with a current investigation of payment providers that are available to merchants in Jordan. Do not start payments yet without discussing provider options and user approval.
