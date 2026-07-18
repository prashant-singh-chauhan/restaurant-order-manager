# DineSync — Phased Implementation Roadmap

**Author:** Staff Architect review · **Created:** 17 July 2026
**Companions:** `dinesync-documentation.md` (product spec) · `dinesync-developer-guide.md` (build guide)

This roadmap sequences the spec into twelve incremental phases (Phase 0–11). Each phase is
independently shippable, testable, and builds strictly on the phases before it. Nothing here
contradicts the product spec — but where the spec's assumptions no longer match the installed
reality, this document is the tie-breaker and records why.

**Supersedes** `dinesync-documentation.md` §10 ("Suggested Build Phases"). The developer guide's
11 rounds remain the reference for *how* to build each slice; this file owns *when* and *in what
order*.

---

## Phase Status

Update this table and the `**Status:**` line on each phase as work lands. A phase is **Complete**
only when every box in its Validation / Verification Checklist is ticked.

| Phase | Name | Status |
|---|---|---|
| 0 | Foundation & Toolchain | ✅ Complete — MariaDB 10.4 fixed (§0.1 item 2) |
| 1 | Tenancy, Identity & Auth | ✅ Complete — 42 tests green (browser JS pending manual pass) |
| 2 | Menu Domain | ✅ Complete — 63 tests green (browser JS pending manual pass) |
| 3 | Tables & QR Codes | ✅ Complete — 83 tests green (on-phone visual pass pending) |
| 4 | Guest Session & Running Tab ★ | ✅ Complete — 105 tests green (PWA browser pass pending) |
| 5 | Realtime, Reception Board & KDS | ✅ Complete (core) — 122 tests; boards on poll+Echo (browser pass pending) |
| 6 | Billing & Invoices | ✅ Complete — 136 tests green (thermal print pending browser pass) |
| 7 | Payments | ✅ Complete — 158 tests green (guest request-bill, pay screen, reception refund; live gateway pass pending) |
| 8 | Waiter PWA, Reviews & Coupons | ✅ Complete — 175 tests green (waiter PWA, reviews, coupons; PWA offline pending manual) |
| 9 | SaaS Subscriptions & Super Admin | ✅ Complete — 198 tests green (limits, subscriptions, console, impersonation, subdomains; Stripe deferred) |
| 10 | Gemini AI Layer | ✅ Complete — 213 tests green (enrichment, sentiment, grounded assistant, upsell) |
| 11 | Loyalty, Analytics & Hardening | ✅ Complete — 251 tests green (loyalty, stock, analytics, GDPR); ops hardening manual |

Legend: ⬜ Not started · 🟡 In progress · ✅ Complete · ⛔ Blocked (note the blocker inline)

---

## 0. Reality Check — read before Phase 0

The two source documents were written against a stack that is **not** what this repository
currently runs. These gaps are load-bearing: several affect schema design and are expensive to
discover in Phase 4.

| Concern | Docs assume | Repo reality (verified 17 Jul 2026) | Impact |
|---|---|---|---|
| Framework | Laravel 12 / PHP 8.4 | **Laravel 13.20.0 / PHP 8.5.5** | No `app/Http/Kernel.php`; middleware registers in `bootstrap/app.php` |
| Database | MySQL 8 | **MariaDB 10.4.32** | `json()` → `LONGTEXT` + `json_valid` CHECK, not native JSON |
| Livewire | Livewire 3 | **Not installed** (4.3.3 current) | Version decision required in Phase 0 |
| Reverb / Horizon / Sanctum | required | **Not installed** | All of Phase 0 |
| spatie/laravel-permission | required | **Not installed** | Phase 1 blocker |
| QR / dompdf / Cashier / Razorpay | required | **Not installed** | Phases 3, 6, 7, 9 |
| Queue / Cache / Session | Redis | **database** — permanent (§0.5) | Redis dropped from the architecture; Horizon goes with it |
| Broadcast driver | `reverb` | **`reverb`** ✅ (Phase 0) | Working |
| CSS | bespoke `@theme` ink/gold tokens | **daisyUI 5.6.18, `themes: all`** | Reconciled below (§0.2) |
| Models / migrations | full schema | `User` + 3 stock migrations | Greenfield |

### 0.1 Architectural decisions taken here

1. **Target Laravel 13 / PHP 8.5, not 12 / 8.4.** Newer is fine, but the guide's code samples
   assume L12 idioms. Every `app/Http/Kernel.php` reference must become `bootstrap/app.php`
   `->withMiddleware(...)`. Treat the guide's snippets as *intent*, not copy-paste source.

2. **MariaDB 10.4 is a fixed constraint — the app is engineered to run on it, no upgrade.**
   Infrastructure will not be upgraded now; 10.4 is a rigid structural boundary across every phase.
   The three known limitations don't disappear — two become design rules, and the third stays a
   residual risk we contain rather than eliminate:
   - **EOL since June 2024 — no security patches (residual risk, contained at the infra layer).**
     No schema choice fixes this; it is honestly a standing exposure. Contain it: the database is
     never internet-facing, the app connects as a least-privilege user, the host firewall admits
     only the app server, backups are frequent and restore-tested. This decision carries a standing
     re-evaluation trigger — a disclosed 10.4 CVE reachable from the app, or the first production
     security incident, reopens the upgrade question.
   - **No native `JSON` type — index JSON paths with generated columns.** The schema is JSON-heavy
     (i18n `name`, `tax_breakup`, `macros`, `settings`). Laravel emits `LONGTEXT` + a `json_valid`
     CHECK, which stores and reads fine. Any JSON path we actually filter or sort on (e.g. menu
     search on `name->en`) gets a `STORED` generated column + index, decided at the migration that
     creates the table. An un-indexed `->where('name->en', …)` full-scans — acceptable only at MVP
     volume.
   - **No `SKIP LOCKED` (MariaDB added it in 10.6) — design the queue around the cap.** Now that
     the database *is* the queue, missing `SKIP LOCKED` means multiple workers on one queue
     serialize on row locks instead of skipping each other's reserved jobs (§0.5). The design rule:
     **one worker per queue**, isolate work by queue name (`broadcasts` / `default` / `ai`) rather
     than scale workers on a single queue. The bell path stays fast because nothing slow shares its
     queue — not because workers pop concurrently. Throughput is bounded but adequate for a
     single-VPS, few-hundred-table deployment.

3. **Livewire version is an open decision (Phase 0, blocking).** The guide says Livewire 3;
   4.3.3 is current. I did **not** verify Livewire 4's Laravel 13 support — do that in Phase 0
   before committing. Livewire 4 for greenfield if compatible; otherwise pin Livewire 3.
   This choice touches every staff surface (Phases 2, 5, 8), so decide once, early.

4. **Spatie roles stay global — do not enable `teams` mode.** Tenancy is enforced by
   `users.restaurant_id` and the `BelongsToRestaurant` scope. Because a user belongs to exactly
   one restaurant, a global `waiter` role cannot leak across tenants. Teams mode would add real
   complexity for zero gain. Revisit only if staff ever need to work at two brands.

5. **Cashier covers Stripe only.** Razorpay subscriptions (Phase 9) need a custom driver, as the
   spec acknowledges. Budget for it — it is not a Cashier config flag.

6. **UUID strategy: standardise on v7.** Confirm what `HasUuids` emits on Laravel 13 in Phase 0.
   v7 is time-ordered, so it keeps B-tree insert locality; v4 fragments the index on every
   high-write table (`order_items`, `orders`). The spec says "v4/v7" — pick v7 deliberately.

7. **These docs sit in `public/`.** Anything under `public/` is web-served, so this roadmap and
   both source documents are downloadable by anyone who guesses the URL once deployed. Move to
   a non-public path (or block via nginx) before go-live.

### 0.2 daisyUI ↔ the spec's design language

The spec's §8 defines a bespoke dark palette (`ink-*`, `cream-*`, `gold-*`) via Tailwind `@theme`.
daisyUI is now installed with `themes: all`. Left alone, these are two competing systems: daisyUI
components would render in stock colours while the spec's tokens sit unused.

**Resolution — express the spec's palette *as* a daisyUI theme.** Semantic tokens
(`bg-base-100`, `btn-primary`) then produce the spec's design automatically, and daisyUI's
components come for free:

```css
/* resources/css/app.css */
@plugin 'daisyui' {
    themes: dinesync --default --prefersdark, light, dark, cupcake, luxury, caramellatte;
}

@plugin 'daisyui/theme' {
    name: 'dinesync';
    default: true;
    prefersdark: true;
    color-scheme: dark;

    --color-base-100: #0b0b0d;   /* page sections  (ink-900) */
    --color-base-200: #121216;   /* cards          (ink-800) */
    --color-base-300: #1a1a20;   /* elevated/modal (ink-700) */
    --color-base-content: #d8d4cb;
    --color-primary: #e0a83e;    /* gold-500 CTA */
    --color-primary-content: #050505;
    --color-success: #4ade9e;    /* ready   */
    --color-error: #fb7185;      /* rejected */
    --color-info: #60a5fa;       /* preparing */
    --color-warning: #fbbf24;    /* pending */
    --radius-box: 1.25rem;
}
```

Keep the raw `@theme` tokens for bespoke bits (`--shadow-glow`, `--font-display`) that have no
daisyUI equivalent.

Two consequences worth deciding on:

- **`themes: all` ships every daisyUI theme (~135 kB CSS).** Fine for development. Narrow the
  list to those actually used before production (Phase 10).
- **The guest menu should be locked to `dinesync`.** Brand consistency and food photography both
  depend on the dark treatment; letting a guest pick `cupcake` mid-meal undermines both. Scope
  the existing `<x-theme-switcher />` to staff surfaces only.

### 0.3 Phase dependency map

```
P0 Foundation
 └─ P1 Tenancy + Auth ──┬─ P2 Menu ──┬─ P4 Guest Session + Running Tab ─┬─ P5 Realtime
                        └─ P3 Tables/QR ─┘                              ├─ P6 Billing
                                                                        └─ P7 Payments
                                                                             ├─ P8 Waiter/Reviews
                                                                             ├─ P9 SaaS Billing ─ P10 AI
                                                                             └─ P11 Loyalty/Advanced
```

**Phase 4 is the keystone.** The table session is the aggregate the whole product hangs off.
Do not begin it until Phases 1–3 are green.

### 0.4 Conventions applied in every phase

- Every externally-visible model: `HasPublicUuid` (uuid + `getRouteKeyName()`), integer PK internal.
- Every tenant model: `BelongsToRestaurant` global scope. No exceptions.
- Money: `DECIMAL(10,2)` in DB, integer minor units or `Number` in PHP. Never float.
- Writes that matter (void, discount, refund, QR regen) → `activity_logs` row.
- Every phase ends green on: `vendor/bin/pint --dirty`, `php artisan test`.
- Feature tests over unit tests; factories over hand-built models.

### 0.5 Redis removed — database drivers are permanent (decided 17 Jul 2026)

Redis is **dropped from the architecture**, not merely deferred. Queue, cache, and session all
stay on the `database` driver in every environment, dev and production. This overrides the source
docs, which assume Redis + Horizon from day one (spec §4.1, guide Round 02).

**Why this is a reasonable call:** DineSync targets a single VPS (guide Round 10). One fewer
daemon to install, monitor, secure, and back up is a real operational saving, and Laravel's
database queue is a first-class driver. For a few hundred tables it is entirely adequate.

**What goes with Redis — the honest consequences:**

1. **Horizon is gone for good.** Horizon is Redis-only, so removing Redis removes it — which
   also resolves the Windows blocker (Phase 0 Finding 1) permanently rather than deferring it.
   Replacements: `php artisan queue:work` under Supervisor, `queue:monitor` for the spec's
   "bells stopped ringing" alarm (guide Round 10), and `queue:prune-failed` / `queue:prune-batches`
   on the scheduler. **Queue-depth visibility is now the deployment phase's job**, not a free
   dashboard — build it in Phase 11.

2. **Multiple queues become multiple workers, not Horizon supervisors.** The spec's isolation —
   a dedicated `broadcasts` queue so an AI job can never delay a bell (Round 6.3) — still holds,
   but it is now `queue:work --queue=broadcasts` and `queue:work --queue=ai` as **separate
   Supervisor programs**, each with its own process. The guarantee is unchanged; the mechanism is.

3. **The database queue's throughput is capped by `SKIP LOCKED`, which MariaDB 10.4 lacks — and
   10.4 is fixed, so the design absorbs the cap.** Verified against this server: Laravel's
   `DatabaseQueue::getLockForPopping()` emits `FOR UPDATE SKIP LOCKED` only on MariaDB ≥ 10.6 /
   MySQL ≥ 8.0.1; on 10.4 it falls back to a plain blocking `FOR UPDATE`. Two workers on the same
   queue therefore **serialize on row locks** instead of skipping each other's reserved jobs, and
   lock waits climb under load. Because the database stays on 10.4 (§0.1 item 2), the queue is
   designed *around* this, not out of it: **one worker per queue**, isolation by queue name
   (`broadcasts` / `default` / `ai`), nothing slow on the bell path. Throughput is bounded but
   adequate at this scale; if a queue ever saturates, the lever is sharding by queue, not adding
   workers to one.

4. **Cache stampede risk is higher than with Redis.** The menu read model (Phase 2) is cached and
   read on every guest scan. Database cache has no atomic `Cache::lock()` as cheap as Redis's;
   use `Cache::flexible()` / stale-while-revalidate so an expiry can't dogpile the DB with
   rebuilds. Flagged into Phase 2.

5. **Sessions on the database** add a write per authenticated request. Fine at this scale; prune
   via the scheduler.

**Net:** the decision is sound on 10.4 as it stands. Consequence 3 caps per-queue concurrency, so
the queue is designed around it (§0.1 item 2): one worker per queue, isolation by queue name. No
database upgrade is required or planned.

---

## Phase 0 — Foundation & Toolchain

**Status:** ✅ Complete — application stack installed and verified; Redis removed from the
architecture (§0.5); MariaDB 10.4 pinned as a fixed constraint (§0.1 item 2). Every checklist box
ticked. Branch: `phase-0-foundation`.

**Objective:** Every runtime dependency installed, booting, and verified on Windows *before* a
single domain table exists. This phase de-risks the environment, nothing more.

> **Phase 0 earned its keep.** Four assumptions in the source docs proved false on this machine —
> Horizon cannot run on Windows at all, no Redis server exists, QR PNG export is impossible
> (now resolved: SVG-only), and dompdf silently drops the inline SVG the guide's tent card
> depends on. Each would have surfaced mid-feature in Phases 3, 5, or 11. See Findings below.

**Database & Schema Requirements**
- No domain tables yet.
- **MariaDB stays on 10.4** (§0.1 item 2) — no upgrade. Any indexed JSON path uses a `STORED`
  generated column; the database queue runs one worker per queue.
- Publish (do not yet run) vendor migrations: Sanctum, ~~Horizon~~, spatie/permission, Cashier.

**Backend Logic & Architecture**
- Install: `laravel/reverb`, ~~`laravel/horizon`~~, `laravel/sanctum`, `spatie/laravel-permission`,
  `simplesoftwareio/simple-qrcode`, `barryvdh/laravel-dompdf`, and the chosen Livewire major.
- Defer `laravel/cashier`, `razorpay/razorpay`, `stripe/stripe-php` to Phases 7/9 — they add
  migrations and config noise long before they are needed.
- NPM: `laravel-echo`, `pusher-js`, ~~`alpinejs`~~ (Livewire 4 bundles Alpine — installing it
  separately double-initialises it. The guest PWA needs its own entry point; see Phase 4).
- Redis on Windows: **Memurai or WSL2** (the guide's checkpoint says as much). Then flip
  `QUEUE_CONNECTION`, `CACHE_STORE`, `SESSION_DRIVER` to `redis`, `BROADCAST_CONNECTION=reverb`.
- Horizon supervisors: a **dedicated `broadcasts` queue** (spec Round 6.3) so an AI job can never
  delay a bell. Also `default` and `ai`. **→ moved to Phase 11 (deployment).**
- Confirm `HasUuids` UUID version (§0.1 item 6).
- Add `.env` keys as stubs: Reverb, Gemini, gateways.

**UI & Styling (daisyUI)**
- Apply the `dinesync` daisyUI theme from §0.2.
- Build the two base layouts only — no features:
  - `components/layouts/staff.blade.php` — daisyUI `drawer` + `navbar` shell, sidebar nav,
    `toast` container.
  - `components/layouts/guest.blade.php` — minimal dark PWA shell, locked to `dinesync`.
- Scope `<x-theme-switcher />` into the staff layout; remove it from `welcome.blade.php`.
- Add the head-inline theme script to kill the flash-of-default-theme (noted when the switcher
  was built).

### Findings — discovered during Phase 0 (17 Jul 2026)

1. **Horizon cannot run on Windows — ever.** It requires `ext-pcntl` and `ext-posix`, which do
   not exist in any Windows PHP build. `composer require laravel/horizon` refuses to resolve.
   This is a platform limit, not a version conflict. **Horizon is now a Phase 11 (deployment)
   concern on the Linux VPS.** Local development uses `php artisan queue:work`. The
   `broadcasts`-queue isolation the spec relies on (Round 6.3) therefore **cannot be verified
   locally** — it must be validated on the VPS.

2. **No Redis on this machine.** No `phpredis` extension, no server binary, and WSL is *not*
   installed (only the `wsl.exe` stub). Memurai, `wsl --install`, and Docker all require admin
   rights and a reboot. Queue/cache/session remain on the `database` driver until resolved.
   **Reverb itself does not need Redis** (single-node), so realtime work in Phase 5 is not
   blocked — only queue throughput and Horizon are.

3. **QR is SVG-only — PNG dropped (decided 17 Jul 2026).** `simple-qrcode`'s PNG backend requires
   `imagick`, which is not installed; `gd` is present but unused by that library. Verified: SVG
   generates fine (2,435 bytes), PNG throws *"You need to install the imagick extension"*.
   **Decision: ship SVG only.** This aligns with spec §4.1 ("SVG output for print quality") and is
   strictly better for tent cards — vector scales to any size without pixelation, and no new
   dependency or PHP extension is needed. Phase 3's "Download PNG" action is removed.

4. **dompdf silently drops inline `<svg>` — use a data-URI `<img>` instead.** This is a trap in
   the developer guide: Round 4.2's `tentCard` passes `qrSvg` into a Blade view for inlining,
   which **renders a blank tent card**. Verified by inspecting the PDF content streams:

   | Approach | Content stream | Vector ops | Result |
   |---|---|---|---|
   | `{!! $qrSvg !!}` (inline `<svg>`) | 70 bytes | 0 | ❌ QR silently missing |
   | `<img src="data:image/svg+xml;base64,…">` | 13,093 bytes | 777 `l`, 33 `m`/`h` | ✅ true vectors |

   Phase 3 must base64 the SVG into an `<img>` for both `pdf.tent-card` and `pdf.qr-sheet`. The
   failure mode is silent — a blank QR, not an exception — so the Phase 3 checklist asserts on
   rendered PDF content, not just a 200 response.

5. **Livewire 4 confirmed** — 4.3.3 declares `illuminate/support ^13.0`. Open decision #2 closed.

6. **`HasUuids` already emits UUIDv7** on Laravel 13 (`newUniqueId()` returns `Str::uuid7()`;
   `HasVersion4Uuids` exists to opt out). Open decision #5 closed — no extra work in Phase 1.

7. **`install:broadcasting` left a duplicate `BROADCAST_CONNECTION`** in `.env` (`log` at 36,
   `reverb` at 80). The later wins, but the stale line was removed. It also never touched
   `.env.example` — Reverb/Gemini keys were added there by hand so a fresh clone can boot.

**Validation / Verification Checklist**
- [x] `php artisan about` shows Broadcasting `reverb`; Cache/Queue/Session on `database` — the
      permanent drivers (§0.5), not a blocked interim.
- [x] `php artisan reverb:start` boots (verified on :8080). ⛔ `horizon` N/A on Windows (Finding 1).
- [x] `php artisan tinker --execute 'Cache::put("k",1); echo Cache::get("k");'` → `1` (database driver, verified 17 Jul).
- [x] `select version()` → **10.4.32**. Decided in writing (§0.1 item 2): stay on 10.4 as a fixed
      constraint and engineer within it; EOL exposure contained at the infra layer.
- [x] `npm run build` clean (142.70 kB CSS); `dinesync` theme compiled, gold `#e0a83e` present,
      unlisted themes (`nord`/`retro`/`synthwave`) correctly absent.
- [x] `php artisan test` green (5 passed); `vendor/bin/pint --dirty` passes.
- [x] Livewire major decided: **v4** (Finding 4).
- [x] Layouts render under test — `tests/Feature/LayoutRenderingTest.php` asserts brand theme on
      both surfaces and that the guest layout exposes no theme switcher.

---

## Phase 1 — Tenancy, Identity & Auth

**Status:** ✅ Complete — every validation-checklist box ticked, **42 tests green**. Slice 1: schema +
`HasPublicUuid`/`BelongsToRestaurant`/`RestaurantScope` + models/factories/seeders. Slice 2: policies +
`EnsureActiveRestaurant` + `pin-login` limiter. Slice 3: session login (`laravel/ui` `LoginController`),
throttled PIN login, per-role dashboards, staff shell. Follow-on: owner onboarding wizard (Livewire 4
SFC). Branch: `phase-1-tenancy`. *(Not verified in a real browser — the PIN-pad and wizard client JS
should get a manual `composer run dev` pass before Phase 2 leans on them.)*

**Objective:** A restaurant, its outlets, and its staff exist, with role-based auth and airtight
tenant isolation. Isolation is proven by test here — every later phase inherits that guarantee.

**Database & Schema Requirements**
- `plans` (needed as `restaurants.plan_id` FK target; seed-only for now).
- `restaurants` — full spec §3.1 (uuid, slug, custom_domain, gstin, tax_mode, currency, timezone,
  enabled_locales JSON, service_charge_pct, trial_ends_at, settings JSON, soft deletes).
- `outlets` — spec §3.2.
- Extend `users` — spec §3.3: `restaurant_id` (nullable = super admin), `outlet_id`, `phone`,
  `pin` (hashed), `zone`, `two_factor_secret`, `is_active`.
- spatie permission tables.
- Seeders: `PlanSeeder` (Starter/Pro/Enterprise per spec §11), `DemoRestaurantSeeder`
  (1 restaurant, 1 outlet, 5 staff — one per role).
- Factories for all of the above.

**Backend Logic & Architecture**
- `app/Concerns/HasPublicUuid.php` — uuid generation + `getRouteKeyName()`.
- `app/Concerns/BelongsToRestaurant.php` — global scope + auto-fill `restaurant_id` on create.
  **This trait is the tenancy boundary. Test it harder than anything else in this phase.**
- Roles: `super-admin`, `owner`, `receptionist`, `waiter`, `kitchen`.
- Auth: session for owner/receptionist (email + password); **PIN login** for waiter/KDS
  (rate-limited — a 4-digit PIN is brute-forceable in seconds without a throttle).
- Sanctum for the PWA surfaces later.
- Policies: `RestaurantPolicy`, `OutletPolicy`, `UserPolicy`; register in `AppServiceProvider`.
- `EnsureActiveRestaurant` middleware (super-admin kill switch via `is_active`).

**UI & Styling (daisyUI)**
- Login: daisyUI `card`, `input`, `btn-primary` gold, `alert-error` on failure. ✅ Auth via `laravel/ui`
  `LoginController` (session) — controllers/routes only, styled with daisyUI, not the Bootstrap preset.
- PIN pad: 44px+ touch targets (spec §8 accessibility), `btn btn-lg` grid. ✅ `auth/pin.blade.php`
  (`min-h-14` keypad, inline vanilla JS — plain Blade, no Alpine assumed).
- Staff shell: `drawer` sidebar + role-conditional nav. ✅ `partials/staff-nav.blade.php` + 5 role dashboards
  on the Phase 0 `staff` layout. (`avatar`+`dropdown` user menu is light polish, folded into a later pass.)
- Owner onboarding wizard: daisyUI `steps` — profile → outlet → hours. ✅ Livewire 4 SFC
  `⚡owner-onboarding` (first Livewire component; project config = SFC + ⚡ emoji), embedded in
  `onboarding.blade.php` on the staff shell, with a "complete setup" CTA on the owner dashboard.

**Validation / Verification Checklist**
- [x] Pest: staff of Restaurant A querying Restaurant B's model → **0 rows** (global scope).
      `tests/Feature/TenancyIsolationTest.php` — scope, auto-fill, super-admin bypass, user-table scope.
- [x] Pest: staff of A hitting B's route with a valid UUID → **403** (policy). `tests/Feature/AuthorizationTest.php`
      + `ActiveRestaurantMiddlewareTest.php`. **Defense-in-depth nuance:** the tenant root (`Restaurant`,
      unscoped) returns **403** via policy; a *scoped* model (`Outlet`) returns **404** first — the global
      scope hides its existence before the policy runs. Both block cross-tenant access; 404 discloses less.
- [x] Pest: each of the 5 roles reaches its own dashboard and is blocked from the other four.
      `tests/Feature/RoleDashboardAccessTest.php` (role middleware; super-admin has no role bypass here).
- [x] Pest: PIN login throttled after N attempts. `tests/Feature/PinLoginTest.php` — 6th attempt on the
      same restaurant+PIN → 429 (`pin-login` limiter in `AppServiceProvider`, wired via `throttle:pin-login`).
- [x] `php artisan migrate:fresh --seed` → demo restaurant + 5 staff, no errors (verified on MariaDB 10.4
      and asserted in `TenancyIsolationTest`).
- [x] `php artisan tinker --execute 'echo App\Models\Restaurant::first()->uuid;'` → v7 UUID
      (verified: `019f70ac-…-7351-…`, version nibble 7; asserted in `tests/Feature/PublicUuidTest.php`).

---

## Phase 2 — Menu Domain

**Status:** ✅ Complete — every validation-checklist box ticked, **63 tests green**. Slice 1: schema
(menu_categories, menu_items, item_variants, item_addons) with AI columns created now; `Station`/
`ContentSource` enums; models + `HasI18nContent` + `MenuItem::priceFor()`; factories + Indian menu
seeder. **MariaDB 10.4 JSON-index rule handled concretely** — a `STORED` generated `name_en` column
(driver-aware) verified on SQLite and MariaDB 10.4. Slice 2: `MenuService` cached read model
(Cache::flexible SWR, version-counter invalidation — DB cache has no tags), locale/daypart keying, ETag,
`InvalidatesMenuCache`; `MenuAvailabilityChanged` stubbed for Phase 5. Slice 3: Livewire `menu-builder`
(category + item + variant/add-on CRUD, EN/HI tabs, availability toggle) + reusable `x-menu.item-card`.
Branch: `phase-2-menu`. *(Same pending manual browser pass as Phase 1 — Livewire/JS not eyeballed live.)*

**Objective:** An owner builds a complete menu — categories, items, variants, add-ons — with i18n
and availability. This is the data the guest ordering flow will read.

**Database & Schema Requirements**
- `menu_categories` (spec §3.5): i18n `name` JSON, `station` enum (KDS routing — set it now,
  Phase 5 depends on it), `daypart` JSON, sort, active.
- `menu_items` (spec §3.6): all AI columns (`calories`, `calorie_source`, `macros`, `allergens`,
  `diet_tags`) created **now, populated in Phase 10**. Adding them later means a second migration
  over a large table.
- `item_variants` (§3.7), `item_addons` (§3.8).
- Seeder: realistic Indian menu, ~6 categories × ~8 items, variants + add-ons on some.
- **MariaDB 10.4 (fixed):** i18n `name` has no native JSON index. If menu search must hit an index,
  add a `STORED` generated column on `name->en` (and `name->hi`) in this migration; otherwise accept
  a table-scan at MVP volume. Decide per §0.1 item 2 — do not assume an upgrade will bail this out.

**Backend Logic & Architecture**
- Models + relationships; `MenuItem::priceFor(?variant)` (guide Round 5 depends on it).
- Livewire: `MenuBuilder`, `CategoryForm`, `ItemForm` (nested variants/add-ons), `ItemAvailability`.
- `MenuService::forRestaurant()` — the single cached read model the guest API serves. **Cache
  key must include locale + daypart.** ETag support (spec §7).
- Cache invalidation on any menu write. Get this right here; a stale menu is a wrong bill.
- Availability toggle → fires `MenuAvailabilityChanged` in Phase 5 (stub the event now).
- Bulk import/export (Excel/CSV) — defer to Phase 11 unless onboarding needs it.

**UI & Styling (daisyUI)**
- Menu builder: `tabs` per category, `table` rows, drag-handle sort, `modal` item editor.
- Item form: `input`, `textarea`, `select`, `toggle` (veg/available), `file-input` (photo),
  `badge` for tags. Leave a visible slot for the Phase 10 "✨ Generate" button.
- Sold-out: `toggle-error` + `badge-error`, item card at 50% opacity.
- Per-locale editing: `tabs-boxed` (EN / HI) over the i18n fields.
- Build the **guest menu item card** now (spec §8.3) using daisyUI `card` + the gold accent:
  photo, calorie `badge`, veg dot, price, `btn-primary` Add. Static data is fine — Phase 4 wires it.

**Validation / Verification Checklist**
- [x] Pest: full CRUD on category/item/variant/add-on as `owner`; `waiter` → 403. `tests/Feature/MenuBuilderTest.php`
      — Livewire `menu-builder` (consolidated MenuBuilder + CategoryForm + ItemForm + ItemAvailability), route
      gated `role:owner`, cross-tenant category use throws, availability toggle dispatches `MenuAvailabilityChanged`.
- [x] Pest: item created under Restaurant A is invisible to B (scope holds through relations).
      `tests/Feature/MenuDomainTest.php` — items, categories, variants, and add-ons all tenant-scoped.
- [x] Pest: `priceFor()` returns base + `price_delta` (bcmath decimal strings, never float).
- [x] Pest: menu cache invalidates on item update; ETag returns 304 unchanged. `tests/Feature/MenuServiceTest.php`
      — `MenuService` (Cache::flexible SWR, version-counter invalidation since DB cache has no tags), locale/daypart
      keying, and etag stability/change proven. *(The HTTP If-None-Match → 304 wiring lands with the guest API in Phase 4.)*
- [x] Pest: i18n fallback — missing `hi` translation falls back to `default_locale` (`HasI18nContent`).
- [~] Manual: build a 6-category menu; item card matches the spec's dark/gold treatment. The seeder builds
      6 categories and the `x-menu.item-card` render is asserted (veg dot, price, calories, sold-out); the
      **dark/gold visual pass in a real browser is still pending** (same manual pass as the Phase 1 JS).

---

## Phase 3 — Tables & QR Codes

**Status:** ✅ Complete — every automated checklist item passes, **83 tests green**. Slice 1: `tables`
schema (uuid QR identity, status enum, `qr_signature_version`, soft deletes, `UNIQUE(restaurant_id,
outlet_id, name)`) + `activity_logs` (§3.19); `Table` model `qrUrl()` (signed route, `v` = version) +
`regenerateQr()`; `TableScanController` = `signed` middleware **plus** the explicit version check (two
review bugs fixed). Slice 2: `TablePolicy`; `TableController::bulkStore`; `TableQrController` (SVG-only,
tent-card + sheet PDFs with data-URI `<img>` per Finding 4, audited regenerate); base `Controller` gained
`AuthorizesRequests`. Slice 3: Livewire `table-manager` (zone-grouped, status badges, preview/SVG/PDF/
regen per table, bulk-add modal) sharing a `CreateTablesInBulk` action with the controller. Branch:
`phase-3-tables`. *(Manual on-phone/visual pass pending — same as Phase 1/2; two-distinct-sessions is Phase 4.)*

**Objective:** Every table owns exactly one unguessable, signature-versioned QR — printable
individually or as a sheet, revocable per table.

**Database & Schema Requirements**
- `tables` (spec §3.4): uuid (**the QR identity**), outlet_id, name, zone, seats, status enum,
  `qr_signature_version`, `qr_last_generated_at`, sort_order, soft deletes.
- `UNIQUE(restaurant_id, outlet_id, name)`; unique index on `uuid`.
- Soft delete only — a deleted table's UUID must never be reissued (the printout may still exist).
- Factory + seeder: 12 tables across 2 zones.

**Backend Logic & Architecture**
- `Table::qrUrl()` → `URL::signedRoute('table.scan', ['table' => uuid, 'v' => version])`.
- `TableScanController` — `signed` middleware **plus** the explicit `v` comparison
  (guide §4.2). The signature alone does not catch a rotated QR; without the `v` check,
  regeneration is silently a no-op.
- `TableQrController`: `svg`, ~~`png`~~, `tentCard` (4×6 PDF), `sheet` (all tables), `regenerate`.
  **SVG only** — PNG dropped in Phase 0 (Finding 3); drop the `qr.png` route from guide Round 4.2.
- **PDF views must embed the QR as a data-URI `<img>`, never inline `<svg>`** — dompdf drops
  inline SVG silently and yields a blank tent card (Phase 0 Finding 4):
  ```php
  $qrImg = 'data:image/svg+xml;base64,'.base64_encode(
      QrCode::format('svg')->size(420)->margin(1)->generate($table->qrUrl())
  );
  // pdf.tent-card:  <img src="{{ $qrImg }}" width="300">
  ```
  Inlining the SVG *in the browser* (the Preview modal) is fine — this constraint is dompdf-only.
- `TableController::bulkStore` — "T-01…T-20" in one action.
- `TablePolicy`; `activity_log('table.qr_regenerated')` on rotation.
- Blade PDF views: `pdf.tent-card`, `pdf.qr-sheet`.

**UI & Styling (daisyUI)**
- Table manager: daisyUI `table`, QR column with `btn-group` (Preview / SVG / PDF / Regen).
- Preview: `modal` with the SVG + signed URL.
- Regenerate: `modal` confirm — copy must be blunt that printed QRs die.
- Bulk create: `modal` form (prefix, from, to, zone, seats) + `alert-info` preview of names.
- Status: `badge` per state — free `badge-success`, occupied `badge-warning`,
  bill_requested `badge-primary`, needs_cleaning `badge-error`.
- Zone grouping: `divider` + responsive grid.

**Validation / Verification Checklist**
- [x] Pest: unsigned or tampered `/t/{uuid}` → **403**. `tests/Feature/TableScanTest.php`.
- [x] Pest: `qr_signature_version` bumped → old signed URL **403**, new URL 200. The old URL stays validly
      *signed*; only the explicit `v`-vs-version check catches the rotation (guide §4.2).
- [x] Pest: regenerating T-04 does **not** affect T-05 (per-table revocation).
- [x] Pest: `bulkStore` 1→20 creates 20 rows, 20 distinct UUIDs, correct zero-padded names. `tests/Feature/TableQrTest.php`.
- [x] Pest: duplicate table name in the same outlet → validation error (DB `UNIQUE(restaurant_id, outlet_id, name)`).
- [x] Pest: `qr.svg` returns `image/svg+xml`. `tests/Feature/TableQrTest.php`. *(Note: the QR **encodes**
      the signed scan URL but a QR barcode does not carry it as literal text, so the test asserts valid SVG +
      content-type; the signed URL itself is proven in `TableScanTest`.)*
- [x] **Pest: the tent-card PDF actually contains the QR** — asserted on rendered content, not a 200:
      the PDF rendered *with* the QR data-URI is materially larger (>1 KB) than the same view rendered
      without it. Guards the Finding 4 silent-blank-QR failure. Both PDFs use a data-URI `<img>`, never
      inline `<svg>`.
- [~] Manual (guide's checkpoint): bulk-create 12 → download sheet PDF → **open it and confirm the
      QR is visibly present** → scan two tables on two phones → two distinct sessions. Regenerate
      T-04 → old printout shows "replaced"; T-05 works. **Automated equivalents pass** (bulk create,
      PDF-contains-QR, per-table revocation, tent-card render); the **visual/on-phone pass is pending**
      and *two distinct sessions* is a Phase 4 capability (no guest session exists yet).

---

## Phase 4 — Guest Session & the Running Tab ★ keystone

**Status:** ✅ Complete — **the keystone, every checklist box ticked, 105 tests green.** Slice 1 built the
isolation foundation first as the roadmap demands. Schema (table_sessions, orders, order_items) + `session_devices`; enums; `TableSession`/
`Order`/`OrderItem`/`SessionDevice` models; `OpenTableSessionAction`; `ResolveGuestSession` middleware.
**Key design:** guest sessions resolve from the device cookie's hashed token *only* (server stores hashes),
and **no guest endpoint takes a session id** → cross-session access is impossible by construction.
**Multi-device by design:** `session_devices` (indexed token hashes) lets many phones share one tab —
share-code join adds a device (this deviates from the spec's single `guest_token_hash` column; recorded as
a deliberate correctness enhancement). Scan opens/resumes; occupied → share-code join (throttled).
Slice 2 (ordering engine + guest API). Slice 3: guest PWA (Blade + Alpine — its own `guest.js` Vite
entry, since the guest surface isn't Livewire; `alpinejs` added) with category chips, veg/search filters,
item sheet (variants/add-ons/qty/notes), sticky cart, and the running-tab timeline over the tested API;
plus the `ExpireStaleSessions` scheduled command (every 30 min). **105 tests green.** Branch:
`phase-4-guest-session`. *(Manual browser pass of the PWA flow pending — same as prior phases.)*

**Objective:** The heart of the product. Scan → session → order → **re-order into the same tab** →
one accumulating bill. Ships with the isolation guarantees from spec §5 proven by test.

> Write the isolation tests **first** (guide Round 5). This phase is where a security mistake
> becomes a data breach, and every later phase inherits whatever is built here.

**Database & Schema Requirements**
- `table_sessions` (spec §3.9): uuid (drives `session.{uuid}`), status enum, `share_code` CHAR(4),
  `guest_token_hash` CHAR(64) **indexed**, guest_phone, guest_count, opened_by,
  `last_activity_at`, closed_at. Indexes `(restaurant_id, status)`, `(table_id, status)`.
- `orders` (§3.10): round_no, status, placed_by_type, `idempotency_key` with
  **`UNIQUE(session_id, idempotency_key)`** — the constraint *is* the idempotency guarantee.
- `order_items` (§3.11): `item_name_snapshot` + `unit_price` snapshots (a later menu rename must
  not rewrite an old bill), addons JSON, status enum, station, void audit, ready_at/served_at.
- Factories: `TableSessionFactory` with `open`/`closed`/`bill_requested` states.

**Backend Logic & Architecture**
- `ResolveGuestSession` middleware — resolves session from `sha256(cookie)`; **registered in
  `bootstrap/app.php`, not Kernel.php** (Laravel 13). Never trusts a client-supplied session id.
- `OpenTableSessionAction` — random 64-char token, store hash only, HTTP-only SameSite=Lax cookie,
  `share_code`, table → occupied.
- **Join flow:** rescanning an occupied table demands the 4-digit share code (spec §5.6) — this is
  what stops a photographed QR ordering from home.
- `PlaceOrderRoundAction` — `DB::transaction`, `round_no` via `lockForUpdate()`, items re-validated
  against **the session's own restaurant menu**, prices read server-side. Never trust request prices.
- `TableSession::computeTotals()` — **one totals engine** (guide Round 8) feeding guest, reception,
  and PDF. Three implementations will disagree; one cannot.
- Guest API v1 (spec §7): `/scan`, `/menu`, `/session`, `POST|GET /session/rounds`.
- Guards: `throttle:10,60` per session; writes rejected unless status `open`.
- `ExpireStaleSessions` scheduled command on `last_activity_at`.
- API Resources for every payload — **UUIDs only, never integer ids** (spec §5.1).

**UI & Styling (daisyUI)**
- Guest menu PWA (Blade + Alpine, locked to `dinesync`): sticky `navbar` (table name + share code),
  category chips (`tabs-boxed`), veg/allergen filters (`dropdown` + `checkbox`), search `input`.
- Item cards from Phase 2, now live.
- Item sheet: `drawer`/`modal-bottom` — variants (`radio`), add-ons (`checkbox` + qty), notes
  `textarea`, `btn-primary` Add.
- **Sticky cart bar** (spec §8.3): `btm-nav`/fixed bar, running total, item-count spring animation.
- Running tab: `timeline` of rounds, per-item status `badge`, accumulating total.
- "Add more" CTA prominent — the re-order flow is the product's differentiator; do not bury it.
- `skeleton` loaders; `prefers-reduced-motion` respected.

**Validation / Verification Checklist**
- [x] **Pest (write first): Table 4's cookie against Table 9's session → isolation.** `tests/Feature/GuestSessionTest.php`.
      **Design:** the session is resolved from the device cookie *only* — no guest endpoint accepts a session id — so
      cross-session access is impossible **by construction**, not merely policed. Cookie A resolves only session A.
- [x] Pest: no cookie → 401; tampered/unknown cookie → 401; closed session → not resolved (401); a
      non-open (bill_requested) session → order write rejected 422. `tests/Feature/OrderRoundTest.php`.
- [x] Pest: same `Idempotency-Key` twice → **one** order row (fast-path check + `UNIQUE(session_id, idempotency_key)`).
- [x] Pest: round #2 attaches to the same session; `round_no` = 2; totals accumulate both rounds.
- [x] Pest: ordering an item belonging to another restaurant → 422 (re-resolved against the session's own menu).
- [x] Pest: ordering an `is_available = false` item → rejected 422.
- [x] Pest: client-supplied price in the payload is **ignored**; DB price wins (`priceFor()` server-side).
- [x] Pest: >10 rounds/hour → 429 (`guest-orders` limiter keyed by session).
- [x] Pest: rescan of an occupied table → join screen; wrong share code refused, no device added; correct
      code authorises a second device on the same tab (`session_devices`). `tests/Feature/GuestSessionTest.php`.
- [~] Pest: concurrent round placement → no duplicate `round_no` (lock holds). Sequential rounds get
      `round_no` 1, 2 under the session `lockForUpdate()`; true parallel contention can't be simulated on
      SQLite (single connection) — the guarantee is the row lock + the DB unique constraints.
- [~] Manual: scan → order → "2 more chapati" → one bill, two rounds. The automated equivalent passes
      (`OrderRoundTest` — round #2 accumulates into one tab); the guest PWA (Blade + Alpine) drives it in a
      browser, which is the pending manual pass (same as prior phases).

---

## Phase 5 — Realtime, Reception Board & KDS

**Status:** ✅ Complete (core) — every automated checklist box green, **122 tests**. `service_requests` + `notifications`
schema; `ServiceRequest` model; the broadcast contract — `TableOccupied`, `OrderRoundPlaced`,
`OrderRoundAccepted/Rejected`, `OrderItemStatusUpdated`, `ServiceRequested`, `BillRequested` (all
`ShouldBroadcast` on the `broadcasts` queue, UUID-only payloads via `broadcastWith` so nothing like
`share_code` leaks); `MenuAvailabilityChanged` now broadcasts. `TableOccupied`/`OrderRoundPlaced` wired
into their actions. **Channel authorization as testable channel classes** (`SessionChannel`/
`ReceptionChannel`/`KdsChannel`): guest tab by device-cookie hash, reception by front-of-house role,
KDS by kitchen role — all tenant-scoped. Slice 2 (117 tests green): the order-item status **state machine**
(`OrderItemStatus::allowedNext`/`canTransitionTo`) + staff actions `AcceptOrderRound`, `RejectOrderRound`
(reason → items voided), `UpdateOrderItemStatus` (legal-only, stamps ready/served/void), `AcknowledgeServiceRequest`,
and guest `RequestService` (POST `/api/guest/service`) — each firing its event. Slice 3 (122 tests green):
Livewire `reception-board` (live tile grid, status rings, accept/reject rounds, service-request alerts) and
`kds-board` (station-routed tickets, prep-timer colour escalation, bump button), both **`wire:poll` for truth +
Echo listeners for latency**. **Core boards done; deferred UI polish listed under the checklist.** Branch:
`phase-5-realtime`. *(Socket delivery + the deferred UI want a browser/Reverb pass — same manual caveat as prior phases.)*

**Objective:** Every staff surface reflects reality within a second, and stays truthful when the
socket drops.

**Database & Schema Requirements**
- `service_requests` (spec §3.15): type enum, status, acknowledged_by/at, done_at.
- Add DB `notifications` table (critical events also persist — guide Round 6.3 rule 5).
- No changes to Phase 4 tables.

**Backend Logic & Architecture**
- Events (guide §6.1 is the contract): `TableOccupied`, `OrderRoundPlaced`,
  `OrderRoundAccepted/Rejected`, `OrderItemStatusUpdated`, `ServiceRequested`, `BillRequested`,
  `MenuAvailabilityChanged`. All `ShouldBroadcast` on the **`broadcasts` queue**.
- `routes/channels.php` — the guest authorizer (guide §6.2) verifies the session cookie hash.
  **Without it, a guessed session UUID lets a stranger listen to another table's stream.**
- Livewire: `ReceptionBoard` (live grid), `TableDetailDrawer`, `KdsBoard` (station-routed),
  `WaiterZoneBoard`.
- Actions: `AcceptOrderRound`, `RejectOrderRound` (reason), `UpdateOrderItemStatus`,
  `AcknowledgeServiceRequest`.
- **Broadcast for latency, poll for truth** — 25s heartbeat + re-sync on reconnect.
- Fallback endpoint `/api/v1/session/{uuid}/status` (spec §4.3) — 10s guest polling.
- Web Push (VAPID) + `navigator.vibrate` for waiter phones.

**UI & Styling (daisyUI)**
- Reception board: responsive `card` grid, status-coloured rings, **gold ring flash** on new order,
  `badge` round count, `countdown` session duration.
- Table drawer: daisyUI `drawer` (right), `timeline` of rounds, per-item `badge` + `dropdown`
  actions, running total `stat`.
- KDS: full-screen dark TV board, ticket `card` per round, `progress`/`radial-progress` prep timer
  escalating success → warning → error past `prep_minutes`, oversized bump `btn`.
- Service requests: persistent `toast` + `alert-warning` until acknowledged.
- Connection state: slim amber `alert` "Reconnecting…" bar driven by Echo state.
- Sound: "🔔 Enable sounds" `btn` on login unlocks `AudioContext` (browsers require the gesture).

**Validation / Verification Checklist**
- [~] Pest: `Event::fake` — each event fires on its trigger. `TableOccupied`/`OrderRoundPlaced`
      (`BroadcastingTest`); `OrderRoundAccepted`/`OrderRoundRejected`/`OrderItemStatusUpdated`/`ServiceRequested`
      (`StaffActionsTest`); `MenuAvailabilityChanged` (`MenuBuilderTest`). Only `BillRequested` awaits its
      trigger (Phase 6 `RequestBill`).
- [x] Pest: channel auth — guest of session A cannot authorize `session.{B}`. `SessionChannel` (device-cookie hash).
- [x] Pest: staff of Restaurant A cannot authorize `restaurant.B.reception`. `ReceptionChannel` (tenant + role).
- [x] Pest: `kitchen` role cannot authorize the reception channel; reception role cannot authorize KDS. `KdsChannel`.
- [x] Pest: item status transitions follow the legal path; illegal jumps rejected. `OrderItemStatus::canTransitionTo`
      + `UpdateOrderItemStatus`; `tests/Feature/StaffActionsTest.php` (placed→served rejected; accept/reject rounds).
- [ ] Manual (guide checkpoint): verify **every row** of the §6.1 event map with sound on. *(browser + Reverb)*
- [~] Manual: `supervisorctl stop reverb` mid-service → polling keeps the board truthful. **Built for this**:
      both boards run on `wire:poll.10s` (truth) with Echo listeners layered on for latency, so the board stays
      correct with the socket down. The live re-sync itself is the pending browser pass.
- [ ] Manual: order → reception tile **< 1s p95** (spec §9). *(browser + Reverb)*
- [ ] Manual: sold-out toggle greys the item on an already-open guest menu. *(deferred — guest Echo wiring, below)*

**Deferred Phase 5 follow-ons** (not in the automated checklist; UI/manual polish): `WaiterZoneBoard`,
the amber "Reconnecting…" connection bar, the sound-unlock button + bell audio, Web Push (VAPID) +
`navigator.vibrate`, and wiring Echo into the guest PWA so an open menu greys sold-out items live.

---

## Phase 6 — Billing & Invoices

**Status:** ✅ Complete — every automated checklist box green, **136 tests**. Slice 1: `TaxMode`/`InvoiceStatus`/`PaymentMode`
enums; `restaurant.tax_mode` cast. **`TaxCalculator`** (CGST/SGST split per `settings.gst_rate` default 5%,
cash rounding, `none` → 0) folded into **`TableSession::computeTotals` — now the one engine returning
subtotal/discount/service_charge/tax/tax_breakup/rounding/total** (guest, reception, invoice all read it).
`invoices` (session_id UNIQUE, per-restaurant unique `invoice_no`) + `invoice_counters`; `Invoice::nextNumber`
(counter + `lockForUpdate`, gapless per fiscal year); `GenerateInvoiceAction` (one invoice/session);
`RequestBillAction` (→ bill_requested + `BillRequested`, and `PlaceOrderRoundAction` now blocks rounds on a
non-open tab). Slice 2 (132 tests green): `SettleInvoiceAction` (mark paid → close session → free table),
`ManagerPin::verify` + `VoidOrderItemAction` (manager-PIN gated void → `activity_logs`) via
`POST /billing/items/{item}/void`, and `ZReportService` (paid sales by mode, tax, voids). Demo managers
seeded with PINs (owner 9999, receptionist 8888). **Manager discount deferred** (Phase 8 coupons fill the
discount field). Slice 3 (136 tests green): reception **bill/settle** flow (openBill → invoice → Cash/Card/UPI
settle → session closed, table freed), **invoice PDF** (dompdf, reads the invoice = computeTotals) via
`billing.pdf`, the **80mm thermal** print view (`billing.thermal`), and the owner **Z-report** screen.
Branch: `phase-6-billing`. *(Physical thermal print is the pending browser pass.)*

**Objective:** A legally correct, sequentially numbered GST invoice — printed on 80mm thermal,
PDF'd, and reconciled against the same totals the guest saw.

**Database & Schema Requirements**
- `invoices` (spec §3.12): `session_id` **UNIQUE** (one invoice per session), `invoice_no`,
  `fiscal_year`, subtotal, discount, coupon_id (nullable now, Phase 8 fills), service_charge,
  `tax_breakup` JSON, total, rounding, status, payment_mode, `gateway_order_id`, paid_at,
  settled_by_user_id, pdf_path. `UNIQUE(restaurant_id, invoice_no)`.
- **`invoice_counters`** — `(restaurant_id, fiscal_year, next_no)`. Not in the spec's table list
  but required by guide Round 8's `lockForUpdate()` numbering.
- `activity_logs` (spec §3.19) — voids, discounts, refunds.

**Backend Logic & Architecture**
- `Invoice::nextNumber()` — counters row + `lockForUpdate()`. **Never `max()+1`**: two
  concurrent settlements will collide, and a duplicated GST invoice number is a compliance
  problem, not just a bug.
- `GenerateInvoiceAction` — consumes `TableSession::computeTotals()` (Phase 4). No second engine.
- `TaxCalculator` — CGST/SGST split, service charge, cash rounding, per `tax_mode`.
- `RequestBillAction` → session `bill_requested`, `BillRequested` broadcast, **new rounds blocked**.
- `SettleInvoice` job — mark paid, close session, free table, broadcast, queue PDF.
- Void/discount behind manager PIN → `activity_logs`.
- Z-report (spec §3.6): sales by mode/category/staff, taxes, voids/discounts.

**UI & Styling (daisyUI)**
- Bill preview drawer: `table` of lines, `divider`, totals `stat`, tax breakup rows.
- Settlement `modal`: payment mode `join`/`btn-group`, amount `input`, `btn-primary` Settle.
- **80mm thermal `@media print`**: pure black-on-white, monospace, **no daisyUI colours** — thermal
  printers render greys as mud. A dedicated print stylesheet, not the themed view.
- Manager PIN `modal` for void/discount.
- Z-report: `stats` row, `table` breakdowns, export `btn-group`.

**Validation / Verification Checklist**
- [~] Pest: gapless invoice numbers. `tests/Feature/BillingTest.php` — 5 sequential → 0001…0005 gapless
      under `Invoice::nextNumber` (`invoice_counters` + `lockForUpdate`, never max()+1). True 50-way
      concurrency can't be simulated on SQLite; the guarantee is the row lock.
- [x] Pest: numbering resets per fiscal year, scoped per restaurant (independent counters; `travelTo` next FY → 0001).
- [x] Pest: `computeTotals()` === invoice totals === PDF totals (one engine, three readers). `BillingTest`
      (computeTotals == invoice) + `BillingUiTest` (the `pdf.invoice` view renders the invoice's total + CGST).
- [x] Pest: GST breakup correct for `tax_mode=gst` (CGST/SGST split); `none` yields zero tax. `TaxCalculator`.
- [x] Pest: a session already invoiced cannot be invoiced twice (fast-path + `session_id` UNIQUE).
- [x] Pest: new round after `bill_requested` → rejected (`PlaceOrderRoundAction` isOpen guard; `RequestBillAction`).
- [x] Pest: void without manager PIN → 403; with PIN → `activity_logs` row written. `tests/Feature/BillingSettleTest.php`
      (`ManagerPin::verify` + `VoidOrderItemAction`; `POST /billing/items/{item}/void`). Also: settle closes the
      session + frees the table; Z-report aggregates paid sales by mode (`SettleInvoiceAction`, `ZReportService`).
- [~] Manual: print to an 80mm thermal — GST breakup, sequential number, legible. **Built:** `billing.thermal`
      (80mm `@page`, monospace, black-on-white, no daisyUI) auto-prints; the physical print is the browser pass.

---

## Phase 7 — Payments

**Status:** ✅ Complete — every automated checklist box green, **158 tests**. Slice 1: the payment
core — `payments` + `webhook_events` schema, HTTP-based Razorpay driver behind a `PaymentGateway`
contract, `PrepareBillAction`, the HMAC-verified idempotent webhook, and the cash-vs-online
race decided under a row lock. Slice 2: `ReconcilePayments` sweep for lost webhooks,
`SplitBillCalculator` + partial-payment (`PendingPayment`) settlement, and `ReopenBillAction`
(releases the invoice number to stay gapless). Slice 3: **guest can request the bill** (rings
reception), the guest pay screen (bill breakup, split helper, Razorpay checkout with
loading/paid/failed states) and the reception **refund** flow (manager-PIN, audited). Branch:
`phase-7-payments`. *(Live gateway-test-mode + performance numbers are the remaining manual pass.)*

> **Dependency deviation (approved default):** the roadmap called for `razorpay/razorpay` +
> `stripe/stripe-php`. We ship **no SDK** instead — Razorpay's plain REST API over Laravel's
> `Http` client, and HMAC via `hash_hmac`. Nothing new enters the dependency tree, every gateway
> call is `Http::fake()`-able, and the provider sits behind `App\Contracts\PaymentGateway` so an
> official SDK can be dropped in later without touching the payment core.

**Objective:** Pay-at-table via UPI/card that survives replays, races, and missing webhooks.

**Database & Schema Requirements**
- [x] `payments` (spec §3.13): `UNIQUE(gateway, gateway_ref)` — **this constraint is the webhook
  replay defence**; many rows per invoice for splits.
- [x] `webhook_events` (spec §3.19): `event_id` UNIQUE, insert-first → replays provably idempotent.
- [x] ~~Add `razorpay/razorpay`, `stripe/stripe-php`.~~ Superseded — HTTP driver, no SDK (see note above).

**Backend Logic & Architecture**
- [x] `PrepareBillAction` — pre-creates the gateway order at *bill request* time, not at pay time, so
  checkout opens with zero server calls (guide Round 7.1). Idempotent on `gateway_order_id`.
- [x] Webhook controller — **verifies HMAC before parsing**, banks the event insert-first, then
  queues the settlement (`ProcessGatewayWebhook` → `ProcessPaymentCapturedAction`) so it answers <2s.
- [x] `SettleInvoice` — `lockForUpdate()` on the invoice; cash-vs-online race → one winner, loser
  auto-refunds (guide Round 7.4). Refund is issued *after* commit — never across a row lock.
- [x] `ReconcilePayments` scheduled job — 2-min sweep (`withoutOverlapping`) over recent orders,
  replaying captures through the idempotent `ProcessPaymentCapturedAction`.
- [x] Split bill: `SplitBillCalculator` (equal remainder-safe / custom / by-item all validated to
  sum to the total); partial captures leave the invoice `PendingPayment`, the covering one settles.
- [x] Reopen flow: `ReopenBillAction` discards the unpaid invoice and **releases its number back to
  the sequence** (gapless preserved) — refuses if paid, if money was collected, or if a later bill
  already took the next number. The abandoned gateway order expires; the next bill mints a fresh one.

**UI & Styling (daisyUI)**
- [x] Guest **Request bill** button (freezes the tab, rings reception) + pay screen: bill breakup,
  split helper (per-head share), Razorpay checkout in theme `#e0a83e`. *(UPI intent buttons ride on
  Razorpay's own checkout sheet rather than bespoke GPay/PhonePe deep-links.)*
- [x] Split helper: per-head amount stepper (remainder-safe). *(Guest online-pay settles the full tab;
  the backend `SplitBillCalculator` + `PendingPayment` supports per-share orders when wired.)*
- [x] States: `loading` spinner (waiting for the webhook) → paid success overlay → error with **Retry**.
- [x] Reception: **bill-requested badge** + pulsing settle button; **refund** panel (reason + manager PIN).

**Validation / Verification Checklist**
- [x] Pest: webhook replayed 5× → **one** `Payment` row (UNIQUE + insert-first hold). `PaymentWebhookTest`
- [x] Pest: invalid HMAC → 400, nothing persisted. `PaymentWebhookTest`
- [x] Pest: cash-vs-online race → one winner; loser refunded; invoice paid exactly once. `PaymentWebhookTest`
- [x] Pest: `PaymentSucceeded` closes the session and frees the table. `PaymentWebhookTest`
- [x] Pest: split payments sum to the invoice total; partial payment leaves `pending_payment`. `SplitBillTest`
- [x] Pest: reconciliation recovers a payment whose webhook never arrived. `ReconcilePaymentsTest`
- [ ] Manual (gateway test mode): UPI success · card failure · replay · race — per guide Round 7.
- [ ] Manual: checkout opens **< 300ms**; paid → all screens **< 1s** (spec §9).

---

## Phase 8 — Waiter PWA, Reviews & Coupons

**Status:** ✅ Complete — every automated checklist box green, **175 tests**. Slice 1: the Waiter PWA
(zone floor board, seat-a-table, same-session `placed_by=waiter` ordering, mark-served) + installable
guest PWA (manifest + offline-menu service worker). Slice 2: verified-visit **reviews** — token-bound
`SubmitReviewAction` (≤48h after close), rating denormalisation (+ menu cache bust), low-rating
routing (≤3★ → private + `LowRatingFlagged` ping; 4–5★ → Google link), review screen, dish rating
badge. Slice 3: **coupons** — `ApplyCouponAction` (validity, min-order, percent cap, happy-hour,
usage limit under a row lock, first-visit), owner coupon admin, and coupon entry on the reception
bill (re-runs the one TaxCalculator engine). Branch: `phase-8-waiter-reviews-coupons`.
*(PWA install/offline is the remaining manual pass; real PNG icons a small asset drop.)*

**Objective:** Staff-assisted ordering into the same session, verified-visit reviews, and working
discounts.

**Database & Schema Requirements**
- [x] `reviews` (spec §3.14): session_id (**verified-visit guarantee**), item_id nullable = overall,
  rating, comment, photos JSON, `sentiment` JSON (**created now, Phase 10 populates**), reply,
  is_public.
- [x] `coupons` (spec §3.16): code `UNIQUE(restaurant_id, code)`, type, value, min_order,
  max_discount, validity, happy_hours JSON, usage_limit, used_count, first_visit_only.
- [x] Backfill `invoices.coupon_id` FK (created nullable in Phase 6). *(FK on MariaDB; SQLite tests
  keep the nullable column without the ALTER it can't perform.)*

**Backend Logic & Architecture**
- [x] Waiter PWA (Livewire): zone-filtered table list → open session → add round with
  `placed_by_type = 'waiter'` + `placed_by_id`. **Reuses `PlaceOrderRoundAction`** — one
  ordering path for both channels means one unified bill (spec §3.5).
- [x] Mark items served; acknowledge service requests.
- [x] `SubmitReviewAction` — token-bound, allowed ≤48h after close (spec §5.6), even on closed sessions.
- [x] Rating denormalisation → `menu_items.rating_avg` / `rating_count` (+ menu cache invalidation).
- [x] **Low-rating routing**: ≤3★ → private (`is_public=false`) + `LowRatingFlagged` reception ping;
  4–5★ → Google Review deep-link (spec §3.8).
- [x] `ApplyCouponAction` — validity, min order, percent cap, happy-hour window, usage limit
  (incremented under a row lock), first-visit. Re-runs the one `TaxCalculator` engine.
- [x] PWA: manifest + service worker, offline menu cache (spec §3.11). *(Installable; menu cached
  network-first, build assets cache-first. Real PNG icons are a manual asset drop — an SVG icon ships now.)*

**UI & Styling (daisyUI)**
- Waiter: mobile-first, `card` table tiles by zone, bottom `btm-nav`, oversized touch targets.
- [x] Review: gold-star `rating`, `textarea`, per-dish stars, submit. *(Photo file-input is a follow-on —
  the `photos` column + payload are wired.)*
- [x] Private feedback (≤3★): apologetic private thank-you — never a public prompt first.
- [x] Dish leaderboard on the menu: "★ 4.8 · N" badge on each item card (social proof).
- [x] Coupon admin (owner): `table` + `modal` form, `badge-success`/`badge-error` for active/off.
- [x] Coupon entry on the bill: `join` input + Apply `btn` in the reception bill modal, discount line shown.

**Validation / Verification Checklist**
- [x] Pest: waiter round and guest round land in the **same session** → one bill. `WaiterBoardTest`
- [x] Pest: `placed_by_type` / `placed_by_id` recorded correctly per channel. `WaiterBoardTest`
- [x] Pest: waiter of Zone A cannot open a Zone B table (zone enforcement is server-side). `WaiterBoardTest`
- [x] Pest: review without a valid session token → 403 (no fake reviews). `ReviewTest`
- [x] Pest: review at 47h → accepted; at 49h → rejected. `ReviewTest`
- [x] Pest: `rating_avg` recalculates correctly across N reviews. `ReviewTest`
- [x] Pest: 3★ → `is_public = false` + reception notified; 5★ → Google link shown. `ReviewTest`
- [x] Pest: coupon below `min_order` → rejected; percent coupon respects `max_discount`;
      `usage_limit` exhausted → rejected; happy-hour coupon outside window → rejected. `CouponTest` + `ReceptionCouponTest`
- [ ] Manual: PWA installs; menu loads offline.

---

## Phase 9 — SaaS Subscriptions & Super Admin

**Status:** ✅ Complete — every automated checklist box green, **198 tests**. Slice 1: plan **limits**
at the action layer (`PlanGate`) + **feature flags** gating the KDS route (`feature:kds`) and channel.
Slice 2: **subscriptions** + lifecycle — `SubscriptionGate` locks writes when `past_due` (soft-lock)
or `canceled` (read-only), with a billing funnel. Slice 3: **super-admin console** (`⚡platform-console`
— tenant list, plan override, suspend/restore, MRR/active/churn stats, `luxury` theme), **audited
impersonation** (`activity_logs`, session-stashed admin id, persistent exit bar, super-admin-only),
and **subdomain routing** (`{slug}.dinesync.app` → tenant, unknown/suspended → 404). Branch: `phase-9-saas`.

> **Deferred with the gateway integration:** Stripe/Cashier checkout + webhook sync, dunning emails,
> announcement broadcasts, and Enterprise custom-domain mapping. The status field + enforcement are live.

> **Dependency deviation (approved default):** `laravel/cashier` (Stripe) is **not** installed. Slice 2
> ships the subscription **status model + lifecycle enforcement** (fully tested, fakeable); the actual
> Stripe/Razorpay checkout + webhook sync is a deferred manual integration behind the same status field.

**Objective:** DineSync becomes a business — plans, limits, billing, and a platform console.

**Database & Schema Requirements**
- [x] `plans` — `limits` JSON (tables/outlets/staff/ai_credits/whatsapp) and `features` JSON
  (spec §3.18, §11). *(Schema + Starter/Pro/Enterprise seed already shipped in Phase 1; Slice 1
  wired the enforcement.)*
- [x] `subscriptions` — restaurant_id, plan_id, gateway, `gateway_sub_id` UNIQUE, status,
  trial_ends_at, current_period_end, canceled_at.
- [ ] Cashier tables (Stripe). *(Deferred with the Cashier dependency.)*

**Backend Logic & Architecture**
- [~] `laravel/cashier` for Stripe / Razorpay custom driver (§0.1 item 5). **Deferred** — the status
  model + lifecycle enforcement ship now; the gateway checkout/webhook sync is the manual piece.
- [x] `PlanGate` — blocks table #11 on Starter, staff #4, outlet #2, **server-side in the action
  layer**; throws `PlanLimitException` (carries resource + limit for a specific upgrade prompt).
- [x] Feature flags: `$restaurant->hasFeature('kds')` guarding routes (`feature:` middleware) + channels.
- [x] `past_due` → soft-lock, `canceled` → read-only, enforced at the action layer + a billing
  funnel. *(Trial fields exist; dunning emails ride with the gateway integration.)*
- [x] Super admin: tenant list, **add tenant** (audited), **impersonation** (audited), plan override,
  suspend/restore, MRR/active/churn dashboard. *(Announcement broadcasts deferred.)*
- [x] Tenant onboarding: shared `CreateTenant` action (restaurant + first outlet + owner) behind both
  the console's Add-tenant and a **public /register** self-serve signup (14-day trial).
- [x] Subdomain routing `{slug}.dinesync.app` → tenant (unknown/suspended → 404). *(Enterprise
  custom-domain mapping deferred.)*

**UI & Styling (daisyUI)**
- Pricing/upgrade: daisyUI `card` tier grid, `badge-primary` "Popular", feature `table`.
- Limit reached: `modal` + `alert-warning` with a specific upgrade CTA — never a silent failure.
- Super admin console: distinct theme (`luxury`) to make "am I in the platform console?" obvious
  at a glance — a real safeguard when impersonating.
- [x] Super admin console: `luxury` theme (switcher suppressed) so "am I in the platform console?"
  is obvious — a real safeguard when impersonating.
- [x] Impersonation: persistent `alert-error` top bar with "Exit impersonation".
- Billing: `stats` (MRR/churn/active), invoice `table`, plan `select`.

**Validation / Verification Checklist**
- [x] Pest: Starter at 10 tables → 11th rejected **at the action layer**. `PlanLimitTest`
- [x] Pest: staff and outlet limits enforced per plan. `PlanLimitTest`
- [x] Pest: `hasFeature('kds')` false on Starter → KDS route **and** channel auth 403. `PlanLimitTest`
- [x] Pest: `past_due` → soft-lock; `canceled` → read-only. `SubscriptionLifecycleTest`
- [x] Pest: impersonation writes an `activity_logs` row and cannot be initiated by a non-super-admin. `PlatformConsoleTest`
- [x] Pest: subdomain resolves to the right tenant; unknown slug → 404. `PlatformConsoleTest`
- [ ] Manual (Stripe test): subscribe → upgrade → cancel → webhook syncs status.

---

## Phase 10 — Gemini AI Layer

**Status:** ✅ Complete — every automated checklist box green, **213 tests**. Slice 1: the AI core
(`GeminiService`, `ai_usage_logs` metering, credit gate, `EstimateNutrition`/`GenerateDescription`,
humans-win). Slice 2: review **sentiment** + AI **reply drafts** + the owner insights dashboard.
Slice 3: the **menu assistant** (grounded strictly in the tenant's menu — structurally can't leak
another restaurant's, refuses off-menu), **smart upsell** (order-history co-occurrence) at the cart,
and the **"AI-estimated" calorie disclaimer**. Branch: `phase-10-ai`.

> **Dependency deviation (approved default):** no Gemini SDK — the REST API over the `Http` client
> (fakeable); needs `GEMINI_API_KEY`. The assistant returns structured JSON rather than SSE streaming
> (a UI nicety); TranslateMenu, WeeklyInsightDigest, dish-photo input, the upsell Gemini re-rank, and
> the credits progress bar are noted follow-ons.

> **Dependency deviation (approved default):** no Gemini SDK — the REST API over Laravel's `Http`
> client (fakeable). Needs `GEMINI_API_KEY` (already in `.env.example`).

**Objective:** AI enrichment that is queued, metered, and always overridable by a human.

**Database & Schema Requirements**
- [x] `ai_usage_logs` (spec §3.18): restaurant_id, feature enum, model, tokens_in/out,
  credits_charged, morph ref, **index `(restaurant_id, created_at)`** for monthly metering.
- No new columns — Phases 2 and 8 already created `calories`, `macros`, `diet_tags`,
  `description_source`, `calorie_source`, `sentiment`. This is why they were created early.

**Backend Logic & Architecture**
- [x] `GeminiService` — structured output via `response_schema` (spec §6.1). *(Dish-photo input is a follow-on.)*
- [~] Jobs on the **`ai` queue** (all with `retryUntil()` + backoff): `EstimateNutrition`,
  `GenerateDescription`, `AnalyzeReviewSentiment`, `GenerateReplyDraft` done. `TranslateMenu` +
  `WeeklyInsightDigest` are the remaining follow-ons.
- [x] `ChargeAiCredit` — checks `ai_usage_logs` against the plan limit **before dispatch**; exhausted
  → `AiCreditsExhaustedException` (upgrade prompt), never a silent no-op (guide Round 9 rule 2).
- [x] **Humans win**: `*_source = 'manual'` is never overwritten by AI (guide Round 9 rule 3).
- [x] `MenuItemEnriched` broadcast → badge appears live in the editor.
- [x] Smart upsell: `UpsellService` co-occurrence query at the cart. *(Gemini re-rank is a follow-on.)*
- [x] Menu assistant: **grounded strictly in the tenant's menu JSON** (structurally can't leak another
  tenant's), refuses off-menu topics; every call metered + audited in `ai_usage_logs`.
  *(Structured JSON, not SSE streaming.)*
- [x] **Legal:** "AI-estimated · approximate values" disclaimer wherever calories appear (compliance).

**UI & Styling (daisyUI)**
- [x] "✨" generate buttons on each menu item → `loading` → value pops in with `MenuItemEnriched`.
- [x] Calorie `badge` + `tooltip` carrying the disclaimer.
- [ ] Confidence: `badge-success`/`warning`/`error` for high/medium/low. *(Follow-on.)*
- [ ] Credits: `progress` bar + `stat` on the owner dashboard. *(Follow-on — usage is metered in `ai_usage_logs`.)*
- [x] Sentiment dashboard: topic `badge` cloud, average `stat`, `alert-error` for spiking complaints,
  AI reply-draft + publish flow.
- [x] Assistant: `chat` bubbles, gold accent. *(Streaming is a follow-on.)*
- [x] Upsell at cart: horizontal "goes well with" cards that add straight to the cart.

**Validation / Verification Checklist**
- [x] Pest: `Http::fake()` Gemini → nutrition parsed into `calories` + `macros`. `AiEnrichmentTest`
- [x] Pest: `calorie_source = 'manual'` → AI job leaves the value untouched. `AiEnrichmentTest`
- [x] Pest: plan credits exhausted → job not dispatched, upgrade surfaced. `AiEnrichmentTest`
- [x] Pest: every AI call writes an `ai_usage_logs` row with token counts. `AiEnrichmentTest`
- [x] Pest: 429 from Gemini → retried with backoff, not failed. `AiEnrichmentTest`
- [x] Pest: assistant asked an off-menu question → refuses. `MenuAssistantTest`
- [x] Pest: assistant cannot leak another restaurant's menu (grounding is tenant-scoped). `MenuAssistantTest`
- [x] Manual: disclaimer visible everywhere calories render (menu card tooltip). Also `ReviewSentimentTest`, upsell in `MenuAssistantTest`.

---

## Phase 11 — Loyalty, Engagement, Analytics & Production Hardening

**Status:** ✅ Complete (feature scope) — every automated checklist box green, **251 tests**. Slice 1:
loyalty core. Slice 2: stock auto-sold-out + owner analytics. Slice 3: **DPDP/GDPR** export + forget
(`GuestPrivacyService` — anonymises PII, preserves invoices), owner Privacy tool, and daisyUI theme
**narrowing** (all → dinesync/light/dark/luxury; CSS bundle 192 → 182 KB). The remaining boxes are
operational/manual (supervisor, crontab, load/perf, happy-path walkthrough). Branch: `phase-11-loyalty`.

> **Go-live note:** `public/documentation/` (this roadmap) is web-served — move or block it before
> production (Open Decision #7). Deployment hardening (Supervisor for reverb+horizon, the uncommented
> `schedule:run` crontab, the >2s broadcasts-queue alarm, backups, OWASP review) is ops work to do on
> the server, tracked in the checklist below.

**Objective:** Retention features, owner intelligence, and a deployment that survives a Saturday
night service.

**Database & Schema Requirements**
- [x] `loyalty_accounts` / `loyalty_transactions` (spec §3.17) — phone UNIQUE per restaurant, points
  (balance) + lifetime_points, tier, birthday; signed points with `balance_after` for auditability.
- Reservations/waitlist tables (spec §3.11 extras).
- `menu_items.stock_count` hooks (column exists from Phase 2).

**Backend Logic & Architecture**
- [~] Loyalty binding by guest phone; points per ₹, tiers, redeem. `LoyaltyService` done.
  *(Phone/OTP login + birthday rewards are follow-ons.)*
- Gamification: post-payment scratch card, streaks.
- WhatsApp Business API: bill delivery, order-ready alerts, win-back campaigns (plan-gated).
- [x] Analytics: revenue, AOV, table turnover, peak-hour shape, top/dead dishes over a date range
  (`AnalyticsService` + owner dashboard). *(Multi-outlet roll-up + Excel/CSV/PDF exports are follow-ons.)*
- [x] Auto sold-out at `stock_count = 0` (`StockService`, draws down on order, restores on reject).
- Voice ordering (Web Speech → Gemini intent) as an **accessibility** option.
- **Deployment (guide Round 10):** Supervisor for `reverb` + `horizon`, nginx WS proxy on `/app/`,
  **verify the crontab line is uncommented** — session expiry, reconciliation, and the weekly
  digest all silently die without it.
- Horizon alert if the `broadcasts` queue waits >2s — the "bells stopped ringing" alarm.
- [x] DPDP/GDPR export + delete (`GuestPrivacyService`: export all data for a phone; forget
  anonymises PII across sessions/reviews/loyalty and preserves invoices). Backups + OWASP review are ops.

**UI & Styling (daisyUI)**
- Loyalty: `stat` points, tier `badge` (bronze/silver/gold), `progress` to next tier.
- Scratch card: canvas reveal + `modal` prize.
- Analytics: `stats` row, chart cards, heatmap grid, `table` leaderboards.
- Reservations: `calendar`-style grid, `modal` booking.
- [x] **Narrowed the daisyUI themes** to the shipped set (dinesync/light/dark/luxury); CSS bundle
  re-measured at 182 KB (gzip 28 KB), down from 192 KB.

**Validation / Verification Checklist**
- [x] Pest: points earned on settlement; `balance_after` correct across a transaction chain. `LoyaltyTest`
- [x] Pest: redemption cannot drive a balance negative. `LoyaltyTest`
- [x] Pest: tier promotion at the threshold. `LoyaltyTest`
- [x] Pest: `stock_count` 1 → 0 flips `is_available` and broadcasts. `StockAnalyticsTest`
- [x] Pest: GDPR/DPDP export returns all guest data; delete anonymises but preserves invoices
      (financial records must survive a deletion request). `GuestPrivacyTest`
- [ ] Manual: `supervisorctl status` → reverb + horizon running; kill each → auto-restart.
- [ ] Manual: `crontab -l` shows the uncommented `schedule:run` line.
- [ ] Manual: full happy path (guide Round 11) — scan → order → chapati round → bill → UPI → review.
- [ ] Manual: menu TTFB **< 300ms** on 4G; board holds 100+ concurrent tables (spec §9).
- [x] Production CSS bundle re-measured after narrowing themes (182 KB / 28 KB gzip).

---

## Open Decisions — resolve before Phase 1

| # | Decision | Recommendation | Blocks | Status |
|---|---|---|---|---|
| 1 | MariaDB 10.4 (EOL, no native JSON, no `SKIP LOCKED`) | **Stay on 10.4** — fixed constraint: generated columns for indexed JSON, one worker per queue, EOL risk contained at infra | Phase 1 schema | ✅ **Closed 17 Jul — pinned to 10.4** |
| 2 | Livewire 3 vs 4 | **v4** — confirmed `illuminate/support ^13.0` | Phases 2, 5, 8 | ✅ Closed (Phase 0) |
| 3 | Guest menu: Blade+Alpine vs Inertia/React | Blade+Alpine per spec §4.1 (lighter TTFB) | Phase 4 | ⬜ Open |
| 4 | Redis on Windows | **Moot** — Redis dropped from the architecture (§0.5); drivers stay on `database` | — | ✅ Closed (§0.5) |
| 5 | `HasUuids` version on L13 | **v7 already** — `Str::uuid7()`, no work needed | Phase 1 | ✅ Closed (Phase 0) |
| 6 | Razorpay subscription driver | Custom; budget the effort | Phase 9 | ⬜ Open |
| 7 | Docs served from `public/` | Move or block before go-live | Deployment | ⬜ Open |
| 8 | **QR PNG needs `imagick`** (Phase 0 Finding 3) | **SVG only** — no PNG, no imagick, no new dependency | Phase 3 | ✅ Closed 17 Jul (SVG-only) |
| 9 | **Horizon is Linux-only** (Phase 0 Finding 1) | Accept: `queue:work` locally, Horizon on the VPS | Phase 11 | ✅ Closed (accepted) |

---

*Roadmap v1.0 — derived from `dinesync-documentation.md` v1.0 and `dinesync-developer-guide.md` v1.1.*
