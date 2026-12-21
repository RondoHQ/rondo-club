# AGENTS.md

This file provides guidance to Agents when working with code in this repository.

## Claude specific
Prefer Read over `cat`, Grep over `grep/rg` in Bash, and Glob over `find` in Bash. Use Bash only for: running tests, executing build commands, git operations, and multi-step shell scripts. 

## Project Overview

**Rondo Club** is a React-powered WordPress theme for sports team management. This theme provides a modern, single-page application interface for managing people, teams, and club operations.

**Tech Stack:**
- Backend: WordPress 7.1+, PHP 8.0+, native post/term metadata
- Frontend: React 19, React Router 6, TanStack Query, Tailwind CSS v4
- Build: Vite 8

## Development Commands

All commands run from `rondo-club/`:

```bash
npm run dev      # Start Vite dev server (port 5173, HMR enabled)
npm run build    # Production build to dist/
npm run lint     # ESLint check (max-warnings: 0)
npm run preview  # Preview production build
composer lint    # phpcs — run before every deploy
composer test    # Codeception wpunit suite
```

**Important:** The deploy script (`bin/deploy.sh`) runs `npm run build` automatically before syncing. You do not need to build separately before deploying. However, when creating PRs, run `npm run build` to verify the frontend compiles before committing.

### Running the PHP test suite

**The suite is green: 437 tests, 0 failures. Keep it that way — a red suite is a regression, not
the status quo.** It also runs in CI on every push and pull request.

`composer test` needs a WordPress install with the theme symlinked in and MySQL (not
SQLite — it cannot evaluate the `DATETIME` meta comparisons this codebase uses). Full setup, and
the conventions for writing tests, are in **[docs/testing.md](docs/testing.md)**.

```bash
docker start rondo-test-db && composer test
vendor/bin/codecept run Wpunit AgeGroupAccessTest   # one file
```

Two things that will otherwise waste an afternoon:

- **REST routes must be booted in the test.** The theme only instantiates its controllers on real
  REST requests, so routes do not exist and every dispatch answers 404 — indistinguishable from a
  permission check working. Use `$this->bootRestControllers( [ Controller::class ] )`.
- The suite intentionally boots without field plugins. `SmokeTest` guards this and verifies the
  native field API on every run.

## Fetching feedback items

Users file feature requests and bug reports as `rondo_feedback` posts, referenced by URLs like
`https://rondo.svawc.nl/feedback/8658`. In remote/cloud sessions there is no SSH access, but the
environment provides `RONDO_API_URL`, `RONDO_API_USER`, and `RONDO_API_PASSWORD` (a WordPress
application password). Fetch a feedback item with:

```bash
curl -sS -u "$RONDO_API_USER:$RONDO_API_PASSWORD" "$RONDO_API_URL/wp-json/rondo/v1/feedback/<id>"
```

The response contains `title`, `content`, `author`, and `meta` (feedback_type, status, priority,
`url_context` — the app page the user was on, `use_case`, plus steps/expected/actual for bugs).
Comments live at `/wp-json/rondo/v1/feedback/<id>/comments`. When you start work on an item, record
your branch, and when your work is ready for review, update the status (allowed: `new`, `approved`,
`in_progress`, `in_review`, `resolved`, `declined`, `needs_info`; resolving requires
`resolution_summary`):

```bash
curl -sS -X POST -u "$RONDO_API_USER:$RONDO_API_PASSWORD" \
  -H 'Content-Type: application/json' \
  -d '{"status":"in_review","agent_branch":"claude/feedback-<id>-xxxxx","pr_url":"<pr-url>"}' \
  "$RONDO_API_URL/wp-json/rondo/v1/feedback/<id>"
```

## Production data access with the Rondo AWC MCP connector

Use the configured `rondo_awc` MCP server (display name **Novamira — AWC Rondo**) for live
production record inspection and repair. Prefer it over the REST helper or SSH/WP-CLI when the
task is about production WordPress data and the connector is available.

The connector exposes three adapter tools:

1. `mcp-adapter-discover-abilities` — list the available WordPress abilities and site guidance.
2. `mcp-adapter-get-ability-info` — load the input/output schema and safety instructions for an
   ability before first use.
3. `mcp-adapter-execute-ability` — execute an ability.

### Read workflow: use the typed Rondo abilities first

For production data queries, always use the MCP connector and prefer Rondo's typed, read-only
abilities over `novamira/execute-php`, REST helpers, SSH, or WP-CLI:

| Ability | Use it for |
|---------|------------|
| `rondo/search-records` | Find accessible people, teams, and committees and resolve exact IDs |
| `rondo/get-record` | Read one accessible record with canonical, permission-filtered fields |
| `rondo/get-field-schema` | Discover canonical field names and client-safe field contracts |

Discover the connector abilities first, load an ability's schema before its first use, and then
execute it through `mcp-adapter-execute-ability`. A normal lookup should search first, verify the
exact record identity, and then fetch only the fields needed. These abilities reuse Rondo's row-
and field-level access controls; never work around a missing or hidden result.

Use `novamira/execute-php` only when the typed abilities cannot answer a necessary read or when a
tightly scoped repair is required. For those cases, use WordPress and the native Rondo field APIs,
keep the operation as narrow as possible, and preserve the same access and verification rules.

For record updates, use `rondo/update-record` after searching and reading the exact record.
Load its schema first and supply only changed canonical `fields` plus their current
`get-record` values in `expected_fields`. This uses the app’s REST permissions and
field processing and advances the modification time used by reverse sync. Read back
afterwards; saving in Rondo does not confirm Sportlink delivery. Do not substitute a
generic post-meta write for this ability.

Production-write rules:

- Read first and verify exact IDs, post types, titles, and stable external identifiers before a
  mutation.
- Use WordPress and ACF APIs; do not query or update the database directly.
- Treat the connector as unrestricted production access. Get explicit approval for broad,
  permanent, or destructive changes, and run a separate read-only verification afterwards.
- Never print, commit, or document connector credentials. MCP bundles may contain application
  passwords in plaintext; keep those values redacted.
- ACF's `update_field()` can return `false` even when a repeater update was persisted. Do not retry
  blindly. Re-read the field and its raw references to distinguish an unchanged/saved value from
  a genuine failure.
- Before permanently deleting a team that is still referenced by `work_history`, preserve history
  by converting each relation to the existing external-team representation: set `team` to false,
  fill `team_name_text`, set `entity_type` to `external_team`, and close current roles on the
  correct end date. Delete the team only after verifying that no numeric relationship references
  remain.

## Development Setup

1. Set `WP_DEBUG = true` in `wp-config.php` for development mode
2. Theme auto-detects Vite dev server at `http://localhost:5173` when debug is enabled
3. Production mode loads assets from `dist/` via manifest.json

## Architecture

### Backend (Theme Functions)

Entry point: `functions.php`

**Initialization flow (`rondo_init()`):**
- Registers the native field schema, storage services, and read-only WordPress abilities
- Loads classes from `includes/` conditionally on `after_setup_theme` and `plugins_loaded`
- Core classes (PostTypes, Taxonomies, AccessControl, UserRoles, DemoProtection) load on every request
- REST API classes load only for REST requests; Reminders only for admin/cron
- iCal requests get early returns after loading only their specific class
- ~50 class files in `includes/`, organized by function

**Key class groups:**
- **Core:** PostTypes, Taxonomies, AccessControl, UserRoles, AutoTitle, VolunteerStatus
- **Abilities:** Registrar (typed, authenticated record search, reads, and field-schema discovery)
- **REST controllers:** Api (dashboard/search/timeline), People, Teams, Commissies, Todos, Feedback, Calendar, GoogleContacts, GoogleSheets, CustomFields, ImportExport
- **Collaboration:** CommentTypes (notes/activities), Mentions, MentionNotifications
- **Integrations:** GoogleOAuth, ICalFeed
- **Other:** Reminders, MembershipFees, FeeCacheInvalidator, VogEmail, DemoProtection, ClubConfig

**Field definitions** live in `includes/config/field-registry.php`. It is the source of truth for
canonical API names, legacy-compatible storage names, types, validation, and repeater children.

### Frontend (React SPA)

Entry point: `src/main.jsx`

**React app structure:**
- `router.jsx` - Route definitions with lazy-loaded pages and ProtectedRoute
- `App.jsx` - Root layout wrapper (version check, theme, offline banner)
- `api/client.js` - Axios client with WordPress nonce injection
- `hooks/` - Custom hooks (useAuth, usePeople, useDashboard, etc.)
- `pages/` - Route components (People, Teams, Commissies, Feedback, VOG, Contributie, Settings, etc.)

**State management:**
- TanStack Query for server state/caching
- WordPress config via window globals (`wpApiSettings`)

**API client uses two namespaces:**
- `/wp/v2/` - Standard WordPress REST (people, teams, commissies)
- `/rondo/v1/` - Custom endpoints (dashboard, search, timeline)

## Data Model

**Custom Post Types:**
- `person` - Contact records with relationships, work history, photo gallery
- `team` - Teams with logo and contact info (post type slug remains `team` for backward compatibility)
- `commissie` - Committees with staff members and team structure
- `rondo_todo` - Task/todo items linked to people
- `rondo_feedback` - User feedback items with agent processing workflow
- `calendar_event` - Calendar events
- `discipline_case` - Discipline/incident tracking

**Taxonomies:**
- `relationship_type` - Relationship classifications
- `seizoen` - Season classification for discipline cases

## Access Control

- All approved users can see and edit all data (shared access model)
- Unapproved users see nothing until an administrator approves them
- Filtering applied at WP_Query level and REST API response level
- Authentication via WordPress session with REST nonce (`X-WP-Nonce` header)

## User Roles

- **Rondo User** - Custom role created automatically on theme activation
  - Minimal permissions: can create/edit/delete their own people and teams, upload files
  - Cannot access WordPress admin settings, manage other users, or install plugins/themes
  - Role is automatically removed on theme deactivation (users reassigned to Subscriber)

## Key Files

**Backend (PHP):**
- `functions.php` - Theme initialization, asset loading, SPA routing, class loading
- `includes/class-post-types.php` - All CPT registrations
- `includes/class-rest-api.php` - Core custom endpoints (dashboard, search, timeline)
- `includes/class-rest-people.php` - Person CRUD endpoints
- `includes/class-rest-feedback.php` - Feedback endpoints with comment support
- `includes/class-access-control.php` - Permission logic
- `includes/class-membership-fees.php` - Per-season fee category system

**Frontend (React):**
- `src/main.jsx` - React app entry point
- `src/router.jsx` - Route definitions with lazy loading
- `src/App.jsx` - Root layout (version check, theme, offline/install prompts)
- `src/api/client.js` - Axios client with nonce injection
- `src/hooks/` - Custom React hooks
- `src/pages/` - Route components
- `src/components/layout/Layout.jsx` - Sidebar navigation, capability-based menu filtering
- `vite.config.js` - Build configuration

## Mollie Payment Integration

### Critical Rule: Always Use Payment Links API

**NEVER use `$mollie->payments->create()` for any payment that could be opened later.** Regular Mollie payments expire in ~15 minutes. Use `$mollie->paymentLinks->create()` instead — payment links remain valid until paid or archived.

This applies to all payments, including installments. The only exception would be a payment where the user is immediately redirected to Mollie checkout in the same request (and even then, payment links are preferred for consistency).

### Two Mollie APIs

| API | Method | Expiry | Webhook ID | Use case |
|-----|--------|--------|------------|----------|
| Payment Links | `$mollie->paymentLinks->create()` | Never | `pl_xxx` | All invoices and installments |
| Payments | `$mollie->payments->create()` | ~15 min | `tr_xxx` | **Legacy only** — do not use for new code |

### Payment Flows

**Membership fee invoices** (created by cron via `MembershipFees`):
1. Invoice created → `PublicPaymentPage::generate_token()` stores `/betaling/{token}` as the `payment_link` field
2. Email sent with `{betaallink}` → links to `/betaling/{token}` (public page, always valid)
3. Member visits public page → selects plan (full / 3 termijnen / 8 termijnen)
4. `InstallmentPaymentService::create_payment()` creates a Mollie **payment link** (`pl_xxx`)
5. Member is redirected to Mollie checkout
6. Webhook fires → settles the installment when the amount matches
7. For multi-installment plans: webhook marks installment paid, creates next payment link, cron sends email when due

**Discipline case invoices** (created manually via admin):
1. `MolliePayment::create_payment_link()` creates a Mollie **payment link** (`pl_xxx`)
2. Checkout URL stored in `payment_link` and emailed directly
3. Webhook fires → invoice becomes `rondo_paid` when the amount matches

### Webhook Routing

File: `includes/class-mollie-webhook.php` — single endpoint at `POST /rondo/v1/mollie/webhook`

Every issued link keeps a `_mollie_pid_{pl_xxx}` lookup on its invoice, also after it is replaced:
the value is the installment number, or `0` for a direct link. Older direct links are found through
`_mollie_payment_link_id`. Legacy `tr_xxx` IDs are ignored.

The amount decides what a payment settles, never the link alone:

| Paid amount | Result |
|-------------|--------|
| Exactly the installment (including admin fee) | Marks that installment, creates the next link, completes the invoice after the last one |
| At least the invoice total | Invoice to `rondo_paid`; anything extra is recorded for review |
| Anything else, or already paid | Recorded in `_mollie_payment_reviews`, shown on the invoice; reminders pause until it is signed off |

The webhook answers `503` when Mollie could not be reached, so that Mollie retries, and `200` otherwise.

Rules for new code:

- Create, replace and settle links inside `MolliePaymentLinks::locked()`.
- Never delete a lookup. Close links with `MolliePaymentLinks::retire_all()`; Mollie's delete call only
  works for links that were never opened.
- Check `MollieWebhook::sync_open_links()` before replacing a link or sending a reminder.

### Key Files

| File | Purpose |
|------|---------|
| `includes/class-mollie-payment.php` | `MolliePayment` — creates payment links for discipline/full invoices |
| `includes/class-installment-payment-service.php` | `InstallmentPaymentService` — creates payment links for installments |
| `includes/class-mollie-webhook.php` | `MollieWebhook` — handles all incoming Mollie webhook notifications |
| `includes/class-mollie-payment-links.php` | `MolliePaymentLinks` — locks, reuses and archives links; records payments for review |
| `includes/class-mollie-client.php` | `MollieClient` — wraps Mollie SDK initialization with API key from config |
| `includes/class-public-payment-page.php` | `PublicPaymentPage` — standalone HTML page at `/betaling/{token}` for plan selection |
| `includes/class-installment-email-sender.php` | `InstallmentEmailSender` — sends installment emails and reminders with payment links |
| `includes/class-invoice-email-sender.php` | `InvoiceEmailSender` — sends discipline case invoice emails with PDF attachments |

### Meta Storage Pattern

Invoices use flat numbered post meta for installment tracking:

```
_installment_plan              → full | quarterly_3 | monthly_8
_installment_count             → number of installments
_installment_{N}_amount        → base amount for installment N
_installment_{N}_admin_fee     → admin fee for installment N
_installment_{N}_status        → pending | sent | betaald
_installment_{N}_due_date      → Y-m-d due date
_installment_{N}_mollie_payment_id → pl_xxx (payment link ID)
_installment_{N}_payment_link  → Mollie checkout URL
_mollie_pid_{pl_xxx}           → N, or 0 for a direct link (kept forever, for webhook matching)
_mollie_terms_{pl_xxx}         → amount in cents, account and archived flag of the link
_mollie_settled_{pl_xxx}       → when its payment was applied
_mollie_payment_reviews        → received payments that did not match what was owed
_payment_token                 → 64-char hex token for public payment page
_mollie_payment_link_id        → pl_xxx (for discipline case invoices via MolliePayment)
```

## Git Workflow

This is a single repository containing both backend (PHP) and frontend (React) code. All changes should be committed together to keep the system in sync.

## Extending the System

**Adding fields:** Add the definition to `includes/config/field-registry.php`, use a canonical
snake_case API name, keep the existing storage key where compatibility matters, and add contract,
storage-layout, permission, and formatting tests.

**Adding REST endpoints:** Extend `Rondo\REST\Api` class in `includes/class-rest-api.php`

**Adding React pages:** Create component in `src/pages/`, add route in `src/router.jsx`

**Adding PHP classes:** Create new class file in `includes/`, load it in `functions.php` via `rondo_init()`

## Common Pitfalls

### Canonical field writes are partial and strictly validated

Send domain updates under `fields` and include only values that changed. Field names are canonical
snake_case names from the registry. Dates use `YYYY-MM-DD`, datetimes use RFC 3339 with an explicit
timezone, and times use `HH:mm`. Use `null` to clear a nullable scalar and `[]` to clear a repeater.
Unknown, read-only, invalid, and retired legacy payloads receive field-specific HTTP 400 errors.

### `former_member=true` persons are read-only end-to-end

Sportlink rejects every contact / profile write for the lidsoorten that map to `former_member=true` ("Oud bondslid", "Oud verenigingslid"). Accepting an edit here just generates reverse-sync work in the `rondo-sync` repo that can never land. The policy is enforced in two places that **MUST stay in sync** if you touch either side:

- **Backend:** `class-rest-people.php` — `block_former_member_edits()` rejects non-admin `fields` writes with `HTTP 403 rondo_former_member_readonly`. Administrators and the sync integration remain exempt.
- **Frontend:** `src/pages/People/PersonDetail.jsx` — `canEditPeople` flips to `false` when `fields.former_member === true`, hiding every existing edit affordance. A "Oud-lid — alleen-lezen" banner explains why and tells the user to ask a beheerder.

The only allowed non-admin write is the `former_member` field itself, so an admin can flip a person back to active to make them editable. When adding new edit UI: route through the same `canEditPeople` gate (don't introduce a parallel "can edit" boolean), and don't try to relax the REST filter for "just one field" — the next reverse-sync loop will find you.

### REST dates are canonical; storage dates remain compact

REST consumers receive `YYYY-MM-DD` and should use `parseFieldDate()` from
`src/utils/formatters.js`. Storage-oriented PHP code uses `Fields` and the registry formatter;
consumer code must not depend on compact metadata dates.

## Required rules for every change

### Rule 0: Use WordPress native data models

**NEVER create custom database tables.** Always use WordPress native data storage:

| Data Type | Storage Method |
|-----------|---------------|
| Entities (contacts, events, etc.) | Custom Post Types (`register_post_type`) |
| Entity metadata | Post meta (`update_post_meta`, `get_post_meta`) |
| Complex/repeatable fields | Native numbered post-meta rows declared in the field registry |
| Categories/tags | Custom Taxonomies (`register_taxonomy`) |
| User settings | User meta (`update_user_meta`, `get_user_meta`) |
| Site-wide settings | Options API (`update_option`, `get_option`) |
| Temporary/cached data | Transients API (`set_transient`, `get_transient`) |

**Use WordPress native functions:**
- Queries: `WP_Query`, `get_posts()`, `get_users()` - never raw SQL
- CRUD: `wp_insert_post`, `wp_update_post`, `wp_delete_post`
- Cron: `wp_schedule_event`, `wp_cron` hooks
- REST: Extend `WP_REST_Controller` or register via `register_rest_route`
- Caching: Use WordPress object cache, transients, or WP_Query caching

**Native field layer:**
- Use `Rondo\Fields\Fields` for domain field reads and writes.
- Keep canonical API names separate from compatible storage names in the registry.
- Repeaters use one count row plus numbered child rows; write them as one logical update so stale
  rows are removed and domain side effects run once.

### Rule 1: Semantic Versioning

### What is it?

*Semantic Versioning* follows the format: ⁠ MAJOR.MINOR.PATCH ⁠ (bijv. ⁠ 1.10.7 ⁠)

* ⁠*MAJOR* (x.0.0): Breaking changes which break existing functionality
* ⁠*MINOR* (0.x.0): New features that are backward compatible
* ⁠*PATCH* (0.0.x): Bug fixes and small improvements

Update the version of the theme in style.css and package.json after every milestone, following the semantic versioning system.

Planning-only changes confined to `docs/prd/` are not theme milestones. Do not bump the theme version for those changes.

## Rule 2: Update the Changelog

After each milestone, add a changelog entry in in [Keep a Changelog](https://keepachangelog.com/) format:

* ⁠*Added*: New features
* ⁠*Changed*: Changes in existing functionality
* ⁠*Fixed*: Bug fixes
* ⁠*Removed*: Removed features

You will find the changelog in /CHANGELOG.md

Planning-only changes confined to `docs/prd/` do not need a changelog entry.

### Rule 3: Don't Repeat Yourself (DRY)

Apply DRY principles to all coding. If you see multiple changes you're doing are the same code, make sure you properly apply DRY principles and clean up the code where possible.

### Rule 4: 95% sure rule

If you're less than 95% sure about the changes you're going to make: *ASK QUESTIONS!*

*When you should ask:*
* Before making big changes
* For architectural decisions
* When you have unclear requirements
* When there are trade-offs between options
* Before making big architectural changes

*How you should ask:*
* ⁠Present up to 3 options with pros and cons
* Select your recommended option and tell me why
* Wait for approval before implementing
* When making big architectural changes, explain what you're going to do and ask for confirmation.

### Rule 5: Self testing

Test your changes as much as you can before claiming something works.

### Rule 6: Daily developer documentation maintenance

Developer documentation lives in the **developer docs site** at `../developer/src/content/docs/`. This site is deployed to `developer.rondo.club`.

Developer documentation is maintained by a separate daily automation in the `developer` repository. It reviews the previous 24 hours of changes across the Rondo repositories and updates the relevant documentation. Do not update the developer docs site as part of each code change unless the user explicitly asks for it.

The daily run follows `../developer/AGENTS.md`. Each doc file requires Starlight frontmatter (`title:` in YAML front matter). The docs are organized as:
- `api/` — Rondo Club REST API reference
- `features/` — Feature documentation (access control, relationships, etc.)
- `integrations/` — iCal, import
- `architecture/` — Frontend, PHP autoloading, relationship system

PRDs and product specs still live in `docs/prd/` within this repo.

The daily run also documents newly added systems that do not yet have documentation.

### Rule 7: Git Commit & Push

#### What is it?

*ALWAYS* commit & push after every milestone phase, with clear commit messages:

*Format*: ⁠ 

type: Description ⁠
* ⁠⁠ feat: ⁠ - New feature
* ⁠⁠ fix: ⁠ - Bug fix
* ⁠⁠ chore: ⁠ - Maintenance (version updates, config changes)
* ⁠⁠ docs: ⁠ - Documentation
* ⁠⁠ refactor: ⁠ - Code refactoring
* ⁠⁠ perf: ⁠ - Performance improvement
* ⁠⁠ style: ⁠ - Code formatting

*Workflow:*
```⁠ bash
cd "<project directory>"
git add -A
git commit -m "<git commit summary>"
git push
```

### Rule 8: Deploy to Production

**WHEN you're in a worktree, do not EVER push to production**

**ALWAYS deploy to production BEFORE asking for verification or UAT.** The user tests on production, not locally.

Production deployment is automatic:

Pushes whose changes are confined to `docs/prd/` are ignored by the CI/deploy workflow and do not deploy to production.

1. Commit and push the milestone.
2. A commit on `main` runs `.github/workflows/ci.yml`.
3. JavaScript lint/build and PHP coding standards must pass.
4. GitHub Actions builds a production release, deploys it over SSH, clears
   WordPress caches (and SiteGround caches when available), and verifies the live version and URL.
5. Wait for the **CI and deploy** workflow to complete successfully before
   presenting verification or UAT steps.

Feature and worktree branches do not deploy. When a pull request is used, merge
it into `main` and wait for the resulting `main` workflow.

`bin/deploy.sh` is a break-glass fallback only. It reads exported deployment
variables first and uses `.env` only when required values are absent:

```bash
bin/deploy.sh --prune
```

Use the **Roll back production** GitHub workflow with a full earlier commit SHA
from `main` to restore a previous release.

**Production URL:** See the GitHub `production` environment or local `.env`.

### Rondo Club Sites

Production and demo run on **srv1.rondo.club (81.24.6.19), SSH port 22**, under separate service accounts with key-based authentication.

| Site | URL | SSH User | Purpose |
|------|-----|----------|---------|
| **Production** | https://rondo.svawc.nl | `rondo-prod` | Live site — deploy target, user tests here |
| **Demo** | https://demo.rondo.club | `rondo-demo` | Demo environment |
| **Old site** | https://stadion.svawc.nl | `u19-uuugmprbtnev` | Legacy — only access when explicitly asked |

Production lives at `/srv/rondo-prod/public_html`; demo lives at `/srv/rondo-demo/public_html`.
Each theme is at `wp-content/themes/rondo-club`, with atomic releases in the account's `.rondo-releases` directory.
Administrative access uses `ssh srv1.rondo`; run WordPress commands as the relevant service account.

The legacy site remains on `c1130624.sgvps.net`, **port 18765**, at `~/www/stadion.svawc.nl/public_html/`.
The former production and demo origins are frozen rollback copies, not deployment targets.
Nginx includes `ops/nginx/wordpress-protection.conf` to preserve private upload and credential protections while allowing OAuth discovery and Apple association files.
WordPress cron runs through `rondo-wp-cron@prod.timer` and `rondo-wp-cron@demo.timer`; request-triggered cron stays disabled.
Do not activate either old origin without first stopping writes on srv1 and transferring the latest data back.

### SSH Access

When connecting via SSH, **always include the port**. Use `.env` for production credentials:

```bash
source .env && ssh -p "$DEPLOY_SSH_PORT" "$DEPLOY_SSH_USER@$DEPLOY_SSH_HOST" "command here"
```

For WP-CLI commands on production:

```bash
source .env && ssh -p "$DEPLOY_SSH_PORT" "$DEPLOY_SSH_USER@$DEPLOY_SSH_HOST" "cd $DEPLOY_REMOTE_WP_PATH && wp <command>"
```

**Important:** Never deploy to or run destructive commands on the old site (stadion.svawc.nl) unless the user specifically asks.
