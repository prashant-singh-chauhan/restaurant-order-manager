# DineSync — Developer Build Guide (Markdown Edition)

**Stack:** Laravel 12 (PHP 8.4) · Tailwind CSS 4 · Livewire 3 · Laravel Reverb · Redis + Horizon · MySQL 8 · Razorpay/Stripe · Google Gemini
**Version:** 1.1 · July 2026 · Companion to `dinesync-documentation.md`, `dinesync-developer-guide.html`, and `dinesync-phases.md`

Follow the rounds in order — each one ends with a working, testable slice.

> **Rounds vs. phases.** These 11 rounds are the reference for *how* to build each slice — schema
> detail, code shape, gotchas. `dinesync-phases.md` owns *when* and *in what order*, and resequences
> this material into 12 phases against the stack actually installed. Build from the phases; consult
> the rounds for depth. Where the two disagree on ordering or versions, `dinesync-phases.md` wins.

---

## Round 01 — Architecture Map

Everything hangs off one aggregate: the **table session**. A guest scan opens it, every order round belongs to it, the invoice closes it. Four surfaces watch it live through Reverb broadcasts.

```
QR scan ──▶ TableSession (uuid, token) ──▶ Order round #1 ──▶ round #2 ("2 chapati") ──▶ ...
                    │                              │
                    │                              ├─ broadcast ▶ reception board
                    │                              ├─ broadcast ▶ KDS (station-routed)
                    │                              └─ broadcast ▶ waiter zone
                    │
                    └── "Request bill" ──▶ Invoice ──▶ Payment ──▶ session closed
                                                          │
                                                          └─ webhook ▶ broadcast "paid" ▶ all surfaces
```

| Surface | Tech | Listens on | Job |
|---|---|---|---|
| Guest menu (PWA) | Blade + Alpine + Echo | `session.{uuid}` | Order, re-order, live status, pay, review |
| Waiter app | Livewire PWA | `restaurant.{id}.zone.{zone}` | Assisted ordering, serve marks |
| Reception board | Livewire | `restaurant.{id}.reception` | Live grid, accept rounds, bill, settle |
| KDS | Livewire (TV) | `restaurant.{id}.kitchen.{station}` | Ticket queue, prep timers, bump |

---

## Round 02 — Project Setup

```bash
composer create-project laravel/laravel dinesync && cd dinesync

composer require laravel/reverb laravel/horizon laravel/sanctum livewire/livewire
composer require spatie/laravel-permission simplesoftwareio/simple-qrcode
composer require razorpay/razorpay stripe/stripe-php barryvdh/laravel-dompdf laravel/cashier

npm install tailwindcss @tailwindcss/vite laravel-echo pusher-js alpinejs

php artisan reverb:install && php artisan horizon:install
php artisan vendor:publish --provider="Spatie\Permission\PermissionServiceProvider"
```

`.env` essentials:

```env
QUEUE_CONNECTION=redis
CACHE_STORE=redis
SESSION_DRIVER=redis
BROADCAST_CONNECTION=reverb
REVERB_APP_ID=dinesync
REVERB_APP_KEY=local-key
REVERB_APP_SECRET=local-secret
REVERB_HOST=127.0.0.1
REVERB_PORT=8080
REVERB_SCHEME=http           # https behind nginx in prod

RAZORPAY_KEY=rzp_test_xxx
RAZORPAY_SECRET=xxx
RAZORPAY_WEBHOOK_SECRET=xxx
STRIPE_KEY=pk_test_xxx
STRIPE_SECRET=sk_test_xxx

GEMINI_API_KEY=xxx
GEMINI_MODEL=gemini-2.5-flash
```

**Checkpoint:** `artisan serve`, `reverb:start`, `horizon`, `npm run dev` all boot clean. On Windows/XAMPP run Redis via Memurai or WSL2.

---

## Round 03 — Complete Database Schema (all fields)

Conventions used in every table:

- `id` — `BIGINT UNSIGNED AUTO_INCREMENT` primary key (internal joins only).
- `uuid` — `CHAR(36)` unique, indexed. **The only ID ever exposed** in URLs, APIs, broadcasts.
- `restaurant_id` — tenancy FK with global scope (`BelongsToRestaurant` trait).
- `created_at` / `updated_at` — `TIMESTAMP NULL` on every table (not repeated below).
- Soft deletes (`deleted_at`) only where noted.
- JSON columns hold i18n or flexible structures; example shapes given.

### 3.1 `restaurants` (tenant root)

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| id | BIGINT UNSIGNED PK | no | AI | |
| uuid | CHAR(36) UNIQUE | no | | |
| name | VARCHAR(150) | no | | Brand name shown on bills |
| slug | VARCHAR(100) UNIQUE | no | | Subdomain: `{slug}.dinesync.app` |
| custom_domain | VARCHAR(190) UNIQUE | yes | NULL | Enterprise plan |
| logo_path | VARCHAR(255) | yes | NULL | |
| cuisine | VARCHAR(100) | yes | NULL | Feeds Gemini prompts |
| phone | VARCHAR(20) | yes | NULL | |
| email | VARCHAR(190) | yes | NULL | |
| gstin | VARCHAR(20) | yes | NULL | Printed on invoices (India) |
| tax_mode | ENUM('gst','vat','none') | no | 'gst' | |
| currency | CHAR(3) | no | 'INR' | ISO 4217 |
| timezone | VARCHAR(64) | no | 'Asia/Kolkata' | |
| default_locale | VARCHAR(8) | no | 'en' | |
| enabled_locales | JSON | no | '["en"]' | e.g. `["en","hi"]` |
| service_charge_pct | DECIMAL(5,2) | no | 0.00 | |
| plan_id | FK → plans.id | yes | NULL | |
| trial_ends_at | TIMESTAMP | yes | NULL | |
| is_active | BOOLEAN | no | 1 | Super-admin kill switch |
| settings | JSON | no | '{}' | `{theme, review_google_url, whatsapp_enabled, qr_geofence…}` |
| deleted_at | TIMESTAMP | yes | NULL | Soft delete |

### 3.2 `outlets`

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| id / uuid | — | | | Standard |
| restaurant_id | FK → restaurants.id | no | | CASCADE |
| name | VARCHAR(150) | no | | "Malviya Nagar Branch" |
| address | TEXT | yes | NULL | |
| city | VARCHAR(100) | yes | NULL | |
| lat / lng | DECIMAL(10,7) | yes | NULL | Optional geofence |
| phone | VARCHAR(20) | yes | NULL | |
| hours | JSON | no | '{}' | `{"mon":[["11:00","23:00"]],…}` |
| is_active | BOOLEAN | no | 1 | |

### 3.3 `users` (staff + super admin)

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| id / uuid | — | | | |
| restaurant_id | FK, nullable | yes | NULL | NULL = super admin |
| outlet_id | FK → outlets.id | yes | NULL | Staff pinned to an outlet |
| name | VARCHAR(150) | no | | |
| email | VARCHAR(190) UNIQUE | yes | NULL | Owners/receptionists |
| phone | VARCHAR(20) | yes | NULL | UNIQUE per restaurant |
| password | VARCHAR(255) | yes | NULL | Hashed |
| pin | CHAR(60) | yes | NULL | Hashed 4–6 digit PIN (waiter/KDS) |
| zone | VARCHAR(50) | yes | NULL | Waiter's assigned zone |
| two_factor_secret | TEXT | yes | NULL | Owners |
| last_login_at | TIMESTAMP | yes | NULL | |
| is_active | BOOLEAN | no | 1 | |

Roles/permissions live in Spatie's `roles`, `permissions`, `model_has_roles` tables. Roles: `super-admin`, `owner`, `receptionist`, `waiter`, `kitchen`.

### 3.4 `tables` (dining tables — each with its own unique QR)

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| id | BIGINT UNSIGNED PK | no | AI | |
| uuid | CHAR(36) UNIQUE | no | | **The QR identity — unique per table, generated once at creation, never reused** |
| restaurant_id | FK | no | | |
| outlet_id | FK → outlets.id | no | | |
| name | VARCHAR(50) | no | | "T-04", "Rooftop 2" |
| zone | VARCHAR(50) | no | 'Main' | Routes waiter notifications |
| seats | TINYINT UNSIGNED | no | 4 | |
| status | ENUM('free','occupied','bill_requested','needs_cleaning','inactive') | no | 'free' | Broadcast on change |
| qr_signature_version | INT UNSIGNED | no | 1 | Bump → all printed QRs for THIS table die |
| qr_last_generated_at | TIMESTAMP | yes | NULL | Shown in the QR manager UI |
| sort_order | INT | no | 0 | Board ordering |
| deleted_at | TIMESTAMP | yes | NULL | Keep history if a table is removed |

> Unique constraint: `UNIQUE(restaurant_id, outlet_id, name)` so no two tables share a label; the `uuid` unique index guarantees **one QR ↔ one table**, platform-wide.

### 3.5 `menu_categories`

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| id / uuid / restaurant_id | — | | | |
| name | JSON | no | | i18n: `{"en":"Starters","hi":"स्टार्टर"}` |
| description | JSON | yes | NULL | |
| station | ENUM('kitchen','bar','dessert') | no | 'kitchen' | KDS routing |
| daypart | JSON | yes | NULL | `{"from":"07:00","to":"11:00"}` |
| image_path | VARCHAR(255) | yes | NULL | |
| sort_order | INT | no | 0 | |
| is_active | BOOLEAN | no | 1 | |

### 3.6 `menu_items`

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| id / uuid / restaurant_id | — | | | |
| category_id | FK → menu_categories.id | no | | |
| name | JSON | no | | i18n |
| description | JSON | yes | NULL | i18n; AI-generated allowed |
| description_source | ENUM('manual','ai') | no | 'manual' | |
| price | DECIMAL(10,2) | no | | Base price |
| veg_flag | ENUM('veg','nonveg','egg','vegan') | no | 'veg' | |
| image_path | VARCHAR(255) | yes | NULL | |
| prep_minutes | SMALLINT UNSIGNED | no | 15 | KDS timer target |
| calories | SMALLINT UNSIGNED | yes | NULL | Per serving |
| calorie_source | ENUM('ai','manual') | yes | NULL | AI never overwrites manual |
| macros | JSON | yes | NULL | `{protein_g, carbs_g, fat_g, confidence}` |
| allergens | JSON | yes | NULL | `["nuts","dairy"]` |
| diet_tags | JSON | yes | NULL | `["gluten-free","jain"]` |
| tags | JSON | yes | NULL | `["chef-special","bestseller","spicy"]` |
| rating_avg | DECIMAL(3,2) | no | 0.00 | Denormalized from reviews |
| rating_count | INT UNSIGNED | no | 0 | |
| is_available | BOOLEAN | no | 1 | Sold-out toggle (broadcasts) |
| stock_count | INT | yes | NULL | NULL = untracked; 0 → auto sold-out |
| sort_order | INT | no | 0 | |
| deleted_at | TIMESTAMP | yes | NULL | |

### 3.7 `item_variants`

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| id / uuid | — | | | |
| item_id | FK → menu_items.id | no | | CASCADE |
| name | JSON | no | | `{"en":"Full"}` |
| price_delta | DECIMAL(10,2) | no | 0.00 | Added to base price |
| is_default | BOOLEAN | no | 0 | |
| sort_order | INT | no | 0 | |

### 3.8 `item_addons`

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| id / uuid | — | | | |
| item_id | FK → menu_items.id | no | | |
| name | JSON | no | | `{"en":"Extra Cheese"}` |
| price | DECIMAL(10,2) | no | 0.00 | |
| max_qty | TINYINT UNSIGNED | no | 1 | |
| is_available | BOOLEAN | no | 1 | |

### 3.9 `table_sessions` (the running tab)

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| id / uuid / restaurant_id | — | | | uuid drives `session.{uuid}` channel |
| table_id | FK → tables.id | no | | |
| status | ENUM('open','bill_requested','closed','abandoned') | no | 'open' | |
| share_code | CHAR(4) | no | | 4-digit join code for co-diners |
| guest_token_hash | CHAR(64) INDEX | no | | sha256 of cookie token; plaintext never stored |
| guest_phone | VARCHAR(20) | yes | NULL | Set after optional OTP (loyalty) |
| guest_count | TINYINT UNSIGNED | yes | NULL | Covers, for analytics |
| opened_by | ENUM('guest','staff') | no | 'guest' | |
| opened_by_user_id | FK → users.id | yes | NULL | If staff opened |
| opened_at | TIMESTAMP | no | now() | |
| last_activity_at | TIMESTAMP | no | now() | Auto-expiry sweeps use this |
| closed_at | TIMESTAMP | yes | NULL | |

Indexes: `(restaurant_id, status)`, `(table_id, status)`.

### 3.10 `orders` (rounds)

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| id / uuid / restaurant_id | — | | | |
| session_id | FK → table_sessions.id | no | | |
| round_no | SMALLINT UNSIGNED | no | | 1, 2, 3… per session |
| status | ENUM('placed','accepted','rejected','completed') | no | 'placed' | Round-level |
| placed_by_type | ENUM('guest','waiter','reception') | no | 'guest' | Accountability |
| placed_by_user_id | FK → users.id | yes | NULL | |
| reject_reason | VARCHAR(255) | yes | NULL | |
| notes | VARCHAR(255) | yes | NULL | Round-level note |
| subtotal | DECIMAL(10,2) | no | 0.00 | Denormalized sum of lines |
| idempotency_key | VARCHAR(64) | yes | NULL | UNIQUE(session_id, idempotency_key) |
| placed_at | TIMESTAMP | no | now() | |

### 3.11 `order_items` (lines)

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| id / uuid | — | | | |
| order_id | FK → orders.id | no | | CASCADE |
| item_id | FK → menu_items.id | no | | |
| variant_id | FK → item_variants.id | yes | NULL | |
| item_name_snapshot | VARCHAR(190) | no | | Bill stays correct if menu renamed later |
| qty | TINYINT UNSIGNED | no | 1 | |
| unit_price | DECIMAL(10,2) | no | | Price at order time (snapshot) |
| addons | JSON | yes | NULL | `[{"name":"Extra Cheese","price":30,"qty":1}]` |
| notes | VARCHAR(190) | yes | NULL | "less spicy" |
| status | ENUM('placed','accepted','preparing','ready','served','voided') | no | 'placed' | Broadcast per change |
| station | ENUM('kitchen','bar','dessert') | no | 'kitchen' | KDS routing |
| voided_by_user_id | FK → users.id | yes | NULL | Manager PIN audit |
| void_reason | VARCHAR(190) | yes | NULL | |
| ready_at / served_at | TIMESTAMP | yes | NULL | SLA analytics |

### 3.12 `invoices`

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| id / uuid / restaurant_id | — | | | |
| session_id | FK → table_sessions.id UNIQUE | no | | One invoice per session |
| invoice_no | VARCHAR(30) | no | | Sequential per restaurant per FY; UNIQUE(restaurant_id, invoice_no) |
| fiscal_year | VARCHAR(9) | no | | '2026-27' |
| subtotal | DECIMAL(10,2) | no | | |
| discount_amount | DECIMAL(10,2) | no | 0.00 | |
| coupon_id | FK → coupons.id | yes | NULL | |
| service_charge | DECIMAL(10,2) | no | 0.00 | |
| tax_breakup | JSON | no | '{}' | `{"CGST@2.5":12.50,"SGST@2.5":12.50}` |
| total | DECIMAL(10,2) | no | | Grand total |
| rounding | DECIMAL(4,2) | no | 0.00 | Cash rounding |
| status | ENUM('pending_payment','paid','void') | no | 'pending_payment' | |
| payment_mode | ENUM('cash','card','upi','online','split') | yes | NULL | |
| gateway_order_id | VARCHAR(64) INDEX | yes | NULL | Razorpay order / Stripe PI (pre-created) |
| paid_at | TIMESTAMP | yes | NULL | |
| settled_by_user_id | FK → users.id | yes | NULL | |
| pdf_path | VARCHAR(255) | yes | NULL | Queued generation |

### 3.13 `payments`

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| id / uuid | — | | | |
| invoice_id | FK → invoices.id | no | | |
| gateway | ENUM('razorpay','stripe','cash','card_offline','upi_offline') | no | | |
| gateway_ref | VARCHAR(64) | yes | NULL | UNIQUE(gateway, gateway_ref) — webhook idempotency |
| amount | DECIMAL(10,2) | no | | Supports split payments (many rows per invoice) |
| status | ENUM('captured','failed','refunded','pending') | no | 'pending' | |
| method_detail | VARCHAR(50) | yes | NULL | 'upi/gpay', 'card/visa-4242' |
| split_meta | JSON | yes | NULL | `{"type":"equal","share":2}` |
| refunded_amount | DECIMAL(10,2) | no | 0.00 | |
| captured_at | TIMESTAMP | yes | NULL | |

### 3.14 `reviews`

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| id / uuid / restaurant_id | — | | | |
| session_id | FK → table_sessions.id | no | | Verified-visit guarantee |
| item_id | FK → menu_items.id | yes | NULL | NULL = overall visit review |
| rating | TINYINT UNSIGNED | no | | 1–5 |
| comment | TEXT | yes | NULL | |
| photos | JSON | yes | NULL | Array of paths |
| sentiment | JSON | yes | NULL | AI: `{"label":"negative","topics":["service-slow"],"severity":2}` |
| reply | TEXT | yes | NULL | Owner reply (AI-drafted, human-approved) |
| is_public | BOOLEAN | no | 1 | ≤3★ default private |
| created_by_phone | VARCHAR(20) | yes | NULL | |

### 3.15 `service_requests`

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| id / uuid / restaurant_id | — | | | |
| session_id | FK → table_sessions.id | no | | |
| type | ENUM('waiter','water','cutlery','cleanup','custom') | no | | |
| message | VARCHAR(190) | yes | NULL | For 'custom' |
| status | ENUM('open','acknowledged','done') | no | 'open' | |
| acknowledged_by_user_id | FK → users.id | yes | NULL | |
| acknowledged_at / done_at | TIMESTAMP | yes | NULL | Response-time analytics |

### 3.16 `coupons`

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| id / uuid / restaurant_id | — | | | |
| code | VARCHAR(30) | no | | UNIQUE(restaurant_id, code) |
| type | ENUM('flat','percent') | no | | |
| value | DECIMAL(10,2) | no | | |
| min_order | DECIMAL(10,2) | no | 0.00 | |
| max_discount | DECIMAL(10,2) | yes | NULL | Cap for percent |
| valid_from / valid_to | TIMESTAMP | yes | NULL | |
| happy_hours | JSON | yes | NULL | `{"days":[5,6],"from":"16:00","to":"19:00"}` |
| usage_limit | INT UNSIGNED | yes | NULL | |
| used_count | INT UNSIGNED | no | 0 | |
| first_visit_only | BOOLEAN | no | 0 | |
| is_active | BOOLEAN | no | 1 | |

### 3.17 `loyalty_accounts` & `loyalty_transactions`

`loyalty_accounts`: id, uuid, restaurant_id, phone VARCHAR(20) [UNIQUE per restaurant], name, points_balance INT DEFAULT 0, tier ENUM('bronze','silver','gold') DEFAULT 'bronze', birthday DATE NULL, last_visit_at TIMESTAMP NULL.

`loyalty_transactions`: id, account_id FK, session_id FK NULL, type ENUM('earn','redeem','expire','bonus'), points INT (signed), balance_after INT, meta JSON, created_at.

### 3.18 SaaS tables

`plans`: id, uuid, name, slug, price_monthly DECIMAL, price_yearly DECIMAL, currency, limits JSON (`{"tables":10,"outlets":1,"staff":3,"ai_credits":100,"whatsapp":0}`), features JSON (`["kds","pay_at_table"]`), is_active.

`subscriptions`: id, uuid, restaurant_id FK, plan_id FK, gateway ENUM('stripe','razorpay'), gateway_sub_id VARCHAR UNIQUE, status ENUM('trialing','active','past_due','canceled'), current_period_end TIMESTAMP, canceled_at NULL.

`ai_usage_logs`: id, restaurant_id FK, feature ENUM('nutrition','description','translation','sentiment','upsell','digest','assistant'), model VARCHAR(50), tokens_in INT, tokens_out INT, credits_charged INT, ref_type/ref_id (morph), created_at. Index `(restaurant_id, created_at)` for monthly metering.

### 3.19 Ops tables

`activity_logs` (audit): id, restaurant_id, user_id NULL, action VARCHAR(60), subject_type/subject_id (morph), before JSON NULL, after JSON NULL, ip VARCHAR(45), created_at — written for voids, discounts, refunds, QR regenerations, staff changes.

`webhook_events`: id, gateway, event_id VARCHAR UNIQUE, type, payload JSON, processed_at NULL — insert-first pattern makes webhook replays provably idempotent.

Plus Laravel's own: `jobs`, `failed_jobs`, `notifications`, `cache`, `sessions`, Spatie permission tables, Cashier tables.

---

## Round 04 — Tables & QR Codes (unique QR per table + table-wise generation)

### 4.1 The guarantee: one table ↔ one QR

- Every `tables` row gets a **UUID at creation** (`HasPublicUuid` trait) — globally unique, never reused, never recycled even after soft delete.
- The QR encodes a **signed URL** containing that UUID + the table's `qr_signature_version`. Two tables can never share a QR, and a QR can never be forged or edited to point at another table (signature breaks).

```php
// app/Models/Table.php
class Table extends Model
{
    use HasPublicUuid, BelongsToRestaurant, SoftDeletes;

    public function qrUrl(): string
    {
        return URL::signedRoute('table.scan', [
            'table' => $this->uuid,
            'v'     => $this->qr_signature_version,
        ]);
    }
}
```

```php
// routes/web.php
Route::get('/t/{table:uuid}', TableScanController::class)
    ->name('table.scan')->middleware('signed');
```

### 4.2 Table-wise QR generation (the owner-facing feature)

The Tables screen in the admin panel lists every table with a **QR column**. Per row the owner can: **Preview** (modal), **Download PNG**, **Download SVG**, **Download tent-card PDF**, and **Regenerate** (kills the old printed QR for that one table). A toolbar action exports **all tables as one printable PDF sheet**, and a **bulk-create** form ("T-01 … T-20, zone: AC Hall") spins up 20 tables each with its own fresh UUID + QR in one click.

```php
// routes/staff.php  (auth:sanctum + role:owner|receptionist)
Route::prefix('staff/tables')->group(function () {
    Route::post   ('/',                    [TableController::class, 'store']);        // single
    Route::post   ('/bulk',                [TableController::class, 'bulkStore']);    // T-01..T-20
    Route::get    ('/{table:uuid}/qr.svg', [TableQrController::class, 'svg']);
    Route::get    ('/{table:uuid}/qr.png', [TableQrController::class, 'png']);
    Route::get    ('/{table:uuid}/qr.pdf', [TableQrController::class, 'tentCard']);   // single tent card
    Route::get    ('/qr-sheet.pdf',        [TableQrController::class, 'sheet']);      // all tables
    Route::post   ('/{table:uuid}/qr/regenerate', [TableQrController::class, 'regenerate']);
});
```

```php
// app/Http/Controllers/Staff/TableQrController.php
class TableQrController extends Controller
{
    public function svg(Table $table)                      // policy: same restaurant
    {
        $this->authorize('view', $table);

        return response(
            QrCode::format('svg')->size(600)->margin(1)
                ->color(5, 5, 5)->generate($table->qrUrl()),
            200, ['Content-Type' => 'image/svg+xml',
                  'Content-Disposition' => "attachment; filename=qr-{$table->name}.svg"]
        );
    }

    public function png(Table $table)
    {
        $this->authorize('view', $table);

        return response(
            QrCode::format('png')->size(1200)->margin(1)->generate($table->qrUrl()),
            200, ['Content-Type' => 'image/png',
                  'Content-Disposition' => "attachment; filename=qr-{$table->name}.png"]
        );
    }

    public function tentCard(Table $table)                 // branded printable card
    {
        $this->authorize('view', $table);
        $table->update(['qr_last_generated_at' => now()]);

        return Pdf::loadView('pdf.tent-card', [
            'table'      => $table,
            'restaurant' => $table->restaurant,
            'qrSvg'      => QrCode::format('svg')->size(420)->generate($table->qrUrl()),
        ])->setPaper([0, 0, 288, 432])->download("tent-{$table->name}.pdf"); // 4x6 in
    }

    public function sheet(Request $request)                // ALL tables, one PDF
    {
        $tables = Table::where('outlet_id', $request->integer('outlet_id'))
            ->orderBy('sort_order')->get()
            ->map(fn ($t) => [
                'table' => $t,
                'qrSvg' => QrCode::format('svg')->size(300)->generate($t->qrUrl()),
            ]);

        return Pdf::loadView('pdf.qr-sheet', compact('tables'))
            ->download('all-table-qrs.pdf');
    }

    public function regenerate(Table $table)               // kill old QR for ONE table
    {
        $this->authorize('update', $table);

        $table->increment('qr_signature_version');         // old signed URLs now 403
        $table->update(['qr_last_generated_at' => now()]);

        activity_log('table.qr_regenerated', $table);      // audit row
        return response()->json(['url' => $table->qrUrl()]);
    }
}
```

```php
// app/Http/Controllers/Staff/TableController.php — bulk create
public function bulkStore(BulkTableRequest $request)
{
    $tables = collect(range($request->from, $request->to))
        ->map(fn ($n) => Table::create([
            'outlet_id' => $request->outlet_id,
            'name'      => sprintf('%s-%02d', $request->prefix, $n),   // T-01 … T-20
            'zone'      => $request->zone,
            'seats'     => $request->seats,
        ]));   // each gets its own UUID automatically via HasPublicUuid

    return TableResource::collection($tables);
}
```

**Regeneration semantics:** bumping `qr_signature_version` invalidates only that table's printed QRs (lost/photographed tent card). To rotate the whole restaurant, run a bulk action that increments every table's version and prints a fresh sheet. `TableScanController` must compare the `v` query param against the row:

```php
abort_unless((int) $request->query('v') === $table->qr_signature_version, 403,
    'This QR has been replaced. Please use the new code on the table.');
```

**Checkpoint:** create 12 tables via bulk form → download sheet PDF → scan two different tables with two phones → each opens its own session. Regenerate T-04's QR → the old T-04 printout now shows the "replaced" message; T-05's still works.

---

## Round 05 — Guest Sessions & the Running Tab

Scan flow (`TableScanController`): validate `v` → join screen with 4-digit `share_code` if session exists → else create session with `guest_token_hash = sha256(random 64)`, set HTTP-only cookie, mark table occupied, broadcast `TableOccupied`.

Placing a round — always through the relation, never a client-supplied ID:

```php
public function store(PlaceRoundRequest $request)
{
    $session = $request->attributes->get('guestSession');   // ResolveGuestSession middleware

    $order = DB::transaction(function () use ($session, $request) {
        $order = $session->orders()->create([
            'restaurant_id'  => $session->restaurant_id,
            'round_no'       => $session->orders()->lockForUpdate()->count() + 1,
            'placed_by_type' => 'guest',
            'status'         => 'placed',
            'idempotency_key'=> $request->header('Idempotency-Key'),
        ]);

        foreach ($request->validated('items') as $line) {
            $item = MenuItem::where('uuid', $line['uuid'])
                ->where('is_available', true)->firstOrFail();
            $order->items()->create([
                'item_id'            => $item->id,
                'item_name_snapshot' => $item->name['en'],
                'variant_id'         => $line['variant_id'] ?? null,
                'qty'                => $line['qty'],
                'unit_price'         => $item->priceFor($line['variant_id'] ?? null),
                'addons'             => $line['addons'] ?? [],
                'notes'              => $line['notes'] ?? null,
                'station'            => $item->category->station,
            ]);
        }
        return $order;
    });

    OrderRoundPlaced::dispatch($order);
    return new OrderRoundResource($order);
}
```

"2 more chapati" = same endpoint, round #2, same session, one accumulated bill. Guards: `Idempotency-Key` unique per session, `throttle:10,60` per session, session status must be `open`.

**Checkpoint:** two phones, two tables — cookie/UUID swap must 401/403 everywhere. Write this Pest test first.

---

## Round 06 — Notification System (every section, wired)

### 6.1 Event map (the contract)

| Event | Fired when | Channels | Reaction |
|---|---|---|---|
| `TableOccupied` | First scan | reception | Tile flips, soft chime |
| `OrderRoundPlaced` | Round placed | reception · kitchen.{station} · zone.{zone} | Bell + gold flash / KDS ticket / waiter badge |
| `OrderRoundAccepted/Rejected` | Reception decides | session.{uuid} · kitchen.{station} | Guest timeline; KDS confirm/remove |
| `OrderItemStatusUpdated` | KDS bump | session.{uuid} · zone.{zone} · reception | Guest "Ready 🎉"; waiter pickup alert |
| `ServiceRequested` | Call waiter/water | zone.{zone} · reception | Vibrate + persistent toast until ack |
| `BillRequested` | Guest asks bill | reception · zone.{zone} | Tile → amber, jumps to top |
| `PaymentSucceeded` | Webhook verified | session.{uuid} · reception | Receipt view; tile → mint |
| `MenuAvailabilityChanged` | Sold-out toggle | restaurant.{id}.menu | Open menus grey item live |
| `ReviewSubmitted` (≤3★) | Review posted | reception | Manager service-recovery ping |
| `MenuItemEnriched` | Gemini job done | admin channel | Calorie badge pops into editor |

### 6.2 Channel authorization

```php
// routes/channels.php
Broadcast::channel('restaurant.{rid}.reception', fn (User $u, int $rid) =>
    $u->restaurant_id === $rid && $u->hasAnyRole(['owner','receptionist']));

Broadcast::channel('restaurant.{rid}.kitchen.{station}', fn (User $u, int $rid) =>
    $u->restaurant_id === $rid && $u->hasAnyRole(['owner','kitchen']));

Broadcast::channel('restaurant.{rid}.zone.{zone}', fn (User $u, int $rid, string $zone) =>
    $u->restaurant_id === $rid && $u->hasAnyRole(['owner','waiter','receptionist']));

Broadcast::channel('session.{uuid}', function ($user, string $uuid) {
    $token = request()->cookie('dinesync_guest');
    return $token && TableSession::where('uuid', $uuid)
        ->where('guest_token_hash', hash('sha256', $token))->exists();
});
```

Without the guest authorizer, anyone guessing a session UUID could *listen* to another table's stream — channel auth is part of the UUID security story.

### 6.3 Delivery rules

1. **Broadcast for latency, poll for truth.** Each surface re-fetches its cheap state endpoint on reconnect + every 25s heartbeat. Board is never stale.
2. **Dedicated `broadcasts` Redis queue** with its own Horizon supervisor — an AI job can never delay a bell.
3. **Sound needs one gesture:** "🔔 Enable sounds" button on staff login unlocks `AudioContext`; preload `new-order` and `service-call` clips.
4. **Waiter phones:** `navigator.vibrate([120,60,120])` + Web Push (VAPID) so alerts land with the screen off.
5. **Critical events also write database notifications** (bell icon history) — a toast missed during disconnect is never lost.
6. Echo connection states drive a slim "Reconnecting…" amber bar; on reconnect, re-sync once.

**Checkpoint:** verify every row of the event map by hand; kill Reverb mid-service and confirm polling keeps the board truthful, then clean reconnect.

---

## Round 07 — Payments (fast path)

**Flow:** Request bill → gateway order pre-created (queued) → guest taps Pay → UPI/card sheet opens instantly → webhook verifies → `SettleInvoice` → broadcast Paid.

1. **Pre-warm at bill time.** `PrepareBill` job finalizes totals (`firstOrCreate` on invoice = idempotent) and creates the Razorpay Order / Stripe PaymentIntent *before* the guest reaches the pay screen — checkout opens with zero server calls.
2. **UPI-first checkout** on mobile: GPay/PhonePe/Paytm intent buttons above the card sheet; Razorpay theme color `#e0a83e`.
3. **Webhook = source of truth.** Verify HMAC signature before parsing; `Payment::firstOrCreate` on `(gateway, gateway_ref)` makes replays no-ops; respond <2s, queue everything else (`SettleInvoice`: mark paid → close session → free table → broadcast `PaymentSucceeded` → queue PDF + WhatsApp).
4. **Races handled:** double-tap (one gateway order per invoice); cash-vs-online (invoice `lockForUpdate()` in `SettleInvoice`, loser auto-refunds); round-after-bill (session `bill_requested` blocks new rounds; Reopen voids gateway order and re-runs `PrepareBill`); missing webhook (2-min reconciliation job against gateway fetch API).
5. **Speed budget:** checkout open <300ms · webhook handler <100ms · paid broadcast to all screens <1s · PDF/WhatsApp always queued.

**Checkpoint (test mode):** UPI success, card failure, webhook replay → one Payment row, cash-vs-online race → one winner.

---

## Round 08 — Billing & Invoices

- `Invoice::nextNumber()` via counters table + `lockForUpdate()` — never `max()+1`. Sequential per restaurant per fiscal year.
- One totals engine: `TableSession::computeTotals()` feeds reception preview, guest bill, and PDF — they can never disagree.
- 80mm thermal `@media print` Blade view; dompdf PDF generated in the queued `SettleInvoice` job.
- Voids/discounts behind manager PIN, every action → `activity_logs`, surfaced on the Z-report.

---

## Round 09 — Gemini AI Jobs

Use `GeminiService::estimateNutrition()` (product doc §6.1 — structured JSON schema, optional dish photo). Three rules for every AI feature:

1. **Queue it** — `ai` queue, `retryUntil()` + backoff for 429s. Jobs: `EstimateNutrition`, `TranslateMenu`, `AnalyzeReviewSentiment`, `GenerateReplyDraft`, `WeeklyInsightDigest`.
2. **Meter it** — `ChargeAiCredit` checks `ai_usage_logs` vs plan limits before dispatch; exhausted credits show an upgrade prompt, never a silent failure.
3. **Humans override** — `*_source` columns; manual edits flip to `manual` and are never overwritten.

Broadcast `MenuItemEnriched` on completion so the calorie badge appears live in the editor (same notification machinery as Round 06).

---

## Round 10 — Deployment (Contabo-style VPS)

```ini
# /etc/supervisor/conf.d/dinesync.conf
[program:dinesync-reverb]
command=php /var/www/dinesync/current/artisan reverb:start --host=127.0.0.1 --port=8080
autostart=true
autorestart=true
stopwaitsecs=10
user=www-data

[program:dinesync-horizon]
command=php /var/www/dinesync/current/artisan horizon
autostart=true
autorestart=true
stopwaitsecs=3600
user=www-data
```

```nginx
location /app/ {
    proxy_pass http://127.0.0.1:8080;
    proxy_http_version 1.1;
    proxy_set_header Upgrade $http_upgrade;
    proxy_set_header Connection "Upgrade";
    proxy_read_timeout 86400;
}
```

- Crontab (verify it's **uncommented**): `* * * * * php /var/www/dinesync/current/artisan schedule:run` — drives payment reconciliation, session expiry sweeps, weekly AI digest.
- Deploy: `migrate --force` → `horizon:terminate` → `supervisorctl restart dinesync-reverb` → cache config/routes/views.
- Horizon alert if `broadcasts` queue wait >2s — the "bells stopped ringing" alarm.

---

## Round 11 — QA Checklists

**Isolation:** cookie/UUID swap between tables → rejected everywhere · cross-restaurant staff access → 403 · closed session rejects rounds (review open 48h).
**QR:** each table scans to its own session · regenerated QR kills only that table's old printout · sheet PDF covers every table.
**Notifications:** full event map verified with sound · Reverb kill → polling truth + clean reconnect · Web Push lands on locked waiter phone.
**Payments:** webhook replay → one row · cash-vs-online race → one winner · round-after-bill blocked · reconciliation recovers missing webhook in 2 min.
**Front of house:** thermal bill with GST breakup + sequential number · menu <300ms on 4G · sold-out reaches open menus instantly · full happy path: scan → order → chapati round → bill → UPI → review.

---

*DineSync Developer Build Guide v1.1 (Markdown) — July 2026.*
