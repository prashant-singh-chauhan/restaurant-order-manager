# DineSync — Restaurant QR Ordering SaaS
### Complete Product & Technical Documentation
**Stack:** Laravel 12 · Tailwind CSS 4 · Laravel Reverb (WebSockets) · MySQL 8 · Redis · Google Gemini API
**Version:** 1.0 · **Last updated:** July 2026
**Build order:** see `dinesync-phases.md` (phased implementation roadmap) — it supersedes §10 below.

---

## 1. Executive Summary

DineSync is a multi-tenant SaaS platform that lets restaurants offer contactless, table-side ordering. A customer sits at a table, scans the table's unique QR code, browses the digital menu, and places an order — no app download, no login. A waiter can place or modify orders for the same table from a staff device. The reception/cashier desk sees every table's orders in real time, and when the guest asks for the bill, reception generates a branded invoice for the whole table session in one click.

The platform is sold on a subscription model (per restaurant / per location), with AI features powered by Google Gemini: automatic calorie estimation, dish descriptions, dietary tagging, smart recommendations, and review sentiment analysis.

### Market research summary (existing systems studied)

| Product | Model | Key takeaways for us |
|---|---|---|
| Restolabs | SaaS, flat monthly fee | QR linked to table number is mandatory — no manual mapping; no per-order commission is a selling point |
| MenuTiger | No-code SaaS | Simple menu builder + QR designer, multi-language menus, website widget |
| UpMenu | SaaS | Four ordering modes: QR at table, tablets, waiter mobile POS, pay-at-table; syncs to POS/KDS |
| Jamezz | SaaS per location | 25+ language guest flows, order-ready SMS, per-location pricing scales by table count |
| QrexOrder (CodeCanyon) | Self-hosted SaaS script | WhatsApp ordering, table reservations, POS, order merge, change-table for dine-in, dark/light theme toggle |
| FoodScan (CodeCanyon) | Self-hosted script | KDS, customer display, order status screen, multiple payment gateways (Cashfree, Midtrans) |
| Petpooja / DotPe (India) | SaaS + hardware | Deep UPI integration, GST billing, aggregator sync — critical for the Indian market |

Feature set below is the union of what these systems offer, plus 2026-era AI/personalization features (AI-driven menu personalization, dynamic upsell, loyalty gamification, predictive analytics) that industry reports flag as the current strategic priority.

---

## 2. User Roles & Personas

| Role | Auth | Description |
|---|---|---|
| **Super Admin** (you, the SaaS owner) | Login + 2FA | Manages tenants, plans, billing, feature flags, platform analytics |
| **Restaurant Owner / Admin** | Login + 2FA | Onboards restaurant, menu, tables, staff, branding, tax settings, reports |
| **Receptionist / Cashier** | Staff login (PIN or password) | Live order board of all tables, bill generation, payments, refunds |
| **Waiter / Captain** | Staff login (PIN) | Takes orders on behalf of a table, marks items served, calls for cleanup |
| **Kitchen (KDS)** | Device login | Kitchen Display System — sees incoming items, marks preparing/ready |
| **Customer / Guest** | **No login** — anonymous session token | Scans QR, orders, re-orders, requests bill, pays, leaves review |

Guest identity is a signed, table-scoped session token (details in §6). Optional phone/OTP login unlocks loyalty points and order history.

---

## 3. Core Feature Set

### 3.1 SaaS / Multi-tenancy layer
- Tenant = one restaurant brand; each brand can have multiple **outlets** (locations).
- Subscription plans (e.g. Starter / Pro / Enterprise) gated by feature flags and limits: number of tables, outlets, staff accounts, AI credits per month, WhatsApp messages.
- Billing via Stripe (international) and Razorpay (India, UPI/cards/netbanking) using Laravel Cashier + custom Razorpay driver. Trial period, grace period, dunning emails.
- Tenant isolation on a shared database using a global `restaurant_id` scope (stancl/tenancy optional if you later want DB-per-tenant).
- Custom subdomain per restaurant: `tandoori-house.dinesync.app`, plus custom domain mapping on higher plans.
- Super Admin panel: tenant list, impersonation, plan overrides, revenue dashboard (MRR, churn), announcement broadcasts.

### 3.2 Restaurant setup & menu management
- Onboarding wizard: restaurant profile (name, logo, GSTIN/tax ID, currency, timezone, service charge %), outlet address, opening hours.
- Menu builder: categories → items → **variants** (Half/Full, sizes) → **add-ons/modifiers** (extra cheese, spice level), item photos, prep time, veg/non-veg/vegan flags, allergens.
- Availability toggles: mark item "sold out" instantly — reflects on all open guest menus in real time (menu updates push over WebSockets).
- Scheduled menus / dayparts: breakfast menu auto-activates 7–11 AM, etc.
- Multi-language menus: store translations per locale; guest picks language on the menu screen (AI-assisted translation via Gemini).
- Bulk import/export via Excel/CSV.

### 3.3 Tables & QR codes
- Table manager: name/number, zone (Ground floor, Rooftop, AC Hall), seat capacity, status (free / occupied / bill-requested / needs-cleaning).
- Each table gets a **permanent UUID** and a QR that encodes a **signed URL**:
  `https://{restaurant}.dinesync.app/t/{table_uuid}?signature=…`
- QR designer: color, logo in center, frame text ("Scan to Order"); export as PDF sheet (all tables) or individual PNG/SVG for printing on tent cards.
- Optional dynamic QR rotation (regenerate signatures periodically) to stop people ordering from home using a photo of the QR.
- Optional geofence / Wi-Fi check on higher plans.

### 3.4 Guest ordering flow (the heart of the product)
1. **Scan** → server validates the signed table URL → creates/joins a **table session** and issues the guest a session token (HTTP-only cookie + localStorage backup).
2. **Menu** → dark, image-rich menu: search, category chips, veg/non-veg filter, allergen filter, calorie badges (AI), "Chef's specials," bestsellers.
3. **Cart** → variants + add-ons + quantity + cooking notes ("less spicy"). Item-level and cart-level totals with tax preview.
4. **Place order** → order goes to reception + KDS instantly. Guest sees live status per item: `Placed → Accepted → Preparing → Ready → Served`.
5. **Re-ordering (running tab)** — the key behaviour you described: the table session stays **open**. The guest can come back any time and add "2 more chapati" — this creates a new **order round** under the *same table session*. The bill accumulates all rounds.
6. **Call waiter / request water / request cutlery** — one-tap service requests that ping staff devices.
7. **Ask for bill** → guest taps "Request Bill" → table flips to *bill-requested* state on the reception board → receptionist finalizes.
8. **Pay** → counter payment (cash/card/UPI at desk) or online pay-at-table (Razorpay/UPI intent/Stripe). Split bill: equally, by items, or custom amounts.
9. **Review** → post-payment screen asks for rating + review (per order and per dish), with optional Google Review deep-link.

### 3.5 Waiter app (staff-assisted ordering)
- Mobile-first PWA. Waiter logs in with PIN, sees their assigned zone/tables.
- Opens any table → sees the same running session the guest sees → can add items, apply "waiter notes," mark items served.
- Both channels (guest QR and waiter) write into the **same table session**, so there is one unified bill regardless of who ordered what. Each order line stores `placed_by` (guest session or staff ID) for accountability.
- Waiter receives service-request notifications (call waiter, water) in real time with table number.

### 3.6 Reception / Cashier live board
- Real-time grid of all tables color-coded by status; updates over WebSockets with zero refresh.
- Table detail drawer: all rounds, all items with per-item status, who placed each item, session duration, running total.
- Actions: accept/reject order rounds (with reason), transfer table, merge tables (groups joining), apply discount/coupon, void item (manager PIN), settle payment.
- **Bill generation**: one click → finalizes the session → produces a numbered invoice with restaurant name, logo, GSTIN, tax breakup (CGST/SGST or VAT), service charge, discounts, and payment mode. Print (80mm thermal via browser print CSS) / PDF / WhatsApp / SMS / email to guest.
- End-of-day (Z-report): sales by payment mode, by category, by staff, taxes collected, voids/discounts log.

### 3.7 Kitchen Display System (KDS)
- Full-screen dark board for a kitchen tablet/TV: incoming tickets grouped by table and round, prep timers, color escalation when a ticket ages past target prep time.
- Bump bar actions: Accept → Preparing → Ready. "Ready" fires a notification to the waiter's device and updates the guest's live status.
- Station routing: drinks to bar display, food to kitchen display (category → station mapping).

### 3.8 Reviews & ratings (2026-grade)
- Per-dish star ratings + per-visit review, photo upload optional.
- Verified-visit badge (review is tied to a paid session — no fake reviews).
- Gemini-powered **sentiment analysis**: reviews auto-tagged positive/negative + topic ("service slow," "paneer too salty"); owner dashboard shows trending complaints.
- Auto-reply suggestions drafted by AI for the owner to approve.
- Low ratings (≤3★) trigger a private feedback flow first ("What went wrong?") before any public prompt; 4–5★ users get nudged to Google Reviews.
- Dish leaderboard on the menu ("★ 4.8 · 230 ratings") drives social proof and upsell.

### 3.9 Loyalty, offers & engagement
- Points per ₹ spent (requires phone/OTP), tier levels, birthday rewards.
- Coupons: flat/percent, min order, first-visit, happy-hour windows, per-item combos.
- Gamification: scratch card after payment, streak rewards for repeat visits.
- WhatsApp integration (Business API): bill delivery, order-ready alerts, win-back campaigns for lapsed customers.

### 3.10 Analytics & reports
- Owner dashboard: today's revenue, live tables, average order value, table turnover time, peak-hour heatmap, top dishes, dead dishes.
- AI insights (Gemini): weekly natural-language digest — "Rooftop tables average 22% higher AOV; Friday 8–10 PM is understaffed based on service-request response times."
- Export everything to Excel/CSV/PDF.

### 3.11 Modern 2026 extras (roadmap-ready)
- PWA install prompt + offline menu caching for guests.
- AI upsell at cart ("People who ordered Butter Chicken usually add Garlic Naan — add for ₹79?") driven by co-occurrence data + Gemini re-ranking.
- Dynamic menu personalization: returning (OTP-identified) guests see "Order again" and dietary-filtered menus by default.
- Voice ordering (Web Speech API → Gemini intent parsing) as an accessibility option.
- Table reservation + waitlist with SMS/WhatsApp confirmation.
- Inventory hooks: mark item auto-sold-out when stock hits zero (simple stock counter per item, full inventory in a later phase).
- Multi-currency + tipping flow for international tenants.

---

## 4. Technical Architecture

### 4.1 Stack
| Layer | Choice | Notes |
|---|---|---|
| Backend | **Laravel 12** (PHP 8.4) | Matches your VPS PHP 8.4 |
| Frontend | Blade + **Livewire 3** for staff panels; guest menu as Blade/Alpine PWA (or React/Inertia if preferred) | Livewire keeps real-time staff UIs simple |
| CSS | **Tailwind CSS 4** | Dark theme via CSS variables (§8) |
| Real-time | **Laravel Reverb** + Laravel Echo | First-party WebSocket server; Pusher-protocol compatible |
| DB | MySQL 8 / MariaDB | `restaurant_id` global scopes for tenancy |
| Cache/Queue | Redis + Horizon | Order events, AI jobs, WhatsApp jobs on queues |
| Storage | S3-compatible (or local) | Menu images, invoices, QR PDFs |
| PDF | dompdf / browsershot | Invoices + QR sheets |
| QR | `simplesoftwareio/simple-qrcode` or `bacon/bacon-qr-code` | SVG output for print quality |
| AI | **Google Gemini API** (`gemini-2.x-flash`) | Calories, descriptions, sentiment, insights |
| Payments | Razorpay (India) + Stripe (intl.) | Cashier for SaaS subscriptions too |
| Auth | Laravel Sanctum (staff SPA/PWA), signed URLs + session tokens (guests) | Spatie laravel-permission for roles |

### 4.2 Real-time event flow (Reverb)
```
Guest places round
  → OrderRoundPlaced event (broadcast)
      → private channel: restaurant.{id}.reception   (reception board)
      → private channel: restaurant.{id}.kitchen     (KDS)
      → private channel: restaurant.{id}.zone.{zone} (waiters)
Kitchen marks item Ready
  → OrderItemStatusUpdated
      → presence channel above + public channel: session.{session_uuid} (guest status page)
```
Guest listens on `session.{session_uuid}` only — the channel authorizer verifies the guest's session token, so a guest can never subscribe to another table's channel.

Fallback: if the WebSocket drops, front-ends poll `/api/session/{uuid}/status` every 10s.

### 4.3 Database schema (core tables)
```
restaurants        id, uuid, name, slug, logo, gstin, currency, tz, service_charge_pct,
                   plan_id, trial_ends_at, settings(json)
outlets            id, restaurant_id, name, address, geo(lat,lng), hours(json)
users              id, restaurant_id(null=super), name, phone, email, password, pin, role
tables             id, uuid, restaurant_id, outlet_id, name, zone, seats, status,
                   qr_signature_version
menu_categories    id, restaurant_id, name(json i18n), sort, daypart(json), active
menu_items         id, uuid, restaurant_id, category_id, name(json), desc(json), price,
                   veg_flag, image, prep_minutes, calories, calorie_source(ai|manual),
                   macros(json), allergens(json), tags(json), rating_avg, rating_count,
                   is_available, stock_count(nullable)
item_variants      id, item_id, name, price_delta
item_addons        id, item_id, name, price, max_qty
table_sessions     id, uuid, restaurant_id, table_id, status(open|bill_requested|closed),
                   guest_token_hash, guest_phone(null), opened_by, opened_at, closed_at
orders (rounds)    id, uuid, restaurant_id, session_id, round_no, status, placed_by_type
                   (guest|waiter), placed_by_id(null), notes, subtotal, created_at
order_items        id, uuid, order_id, item_id, variant_id, qty, unit_price,
                   addons(json), notes, status(placed|accepted|preparing|ready|served|voided),
                   station(kitchen|bar)
invoices           id, uuid, restaurant_id, session_id, invoice_no(seq per restaurant),
                   subtotal, discount, service_charge, tax_breakup(json), total,
                   payment_mode, paid_at, pdf_path
payments           id, uuid, invoice_id, gateway, gateway_ref, amount, status, split_meta(json)
reviews            id, uuid, restaurant_id, session_id, item_id(null=overall), rating,
                   comment, photos(json), sentiment(json AI), is_public
service_requests   id, restaurant_id, session_id, type(waiter|water|cutlery|cleanup), status
coupons / loyalty_accounts / loyalty_transactions / subscriptions / plans / ai_usage_logs
```
Every externally-visible entity carries a **UUID** alongside the auto-increment primary key: integer PKs internally for join performance, UUIDs in every URL and API payload.

---

## 5. UUID Strategy & Order-Level Security (critical requirement)

**Goal:** a guest at Table 4 must never be able to view, edit, or re-order against Table 9's session — even by guessing URLs or replaying requests.

### 5.1 Layers of defense
1. **UUIDs everywhere, never integer IDs.** Sequential IDs (`/orders/1042`) are enumerable; UUID v4/v7 (`/orders/9f3c…`) are practically unguessable. Use Laravel's `HasUuids` on Table, TableSession, Order, OrderItem, Invoice, Review.

```php
// app/Models/Order.php
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class Order extends Model
{
    use HasUuids;

    public function uniqueIds(): array   { return ['uuid']; }
    public function getRouteKeyName(): string { return 'uuid'; }
}
```

2. **Signed table QR URLs.** The QR encodes a URL signed with `URL::signedRoute('table.scan', ['table' => $table->uuid])`. Tampering with the UUID invalidates the signature. A `qr_signature_version` column lets a restaurant rotate all QRs instantly (bump version → old printed QRs die).

3. **Guest session token binding.** On first scan, the server creates a `table_sessions` row and issues a random 64-char token. Only its **hash** is stored (like passwords). The plaintext token lives in an HTTP-only, SameSite=Lax cookie. Every guest API call must present it; middleware resolves the session from the hash and injects it — the client never sends a session ID it chose itself.

```php
// app/Http/Middleware/ResolveGuestSession.php
public function handle(Request $request, Closure $next)
{
    $token = $request->cookie('dinesync_guest');
    abort_unless($token, 401);

    $session = TableSession::query()
        ->where('status', '!=', 'closed')
        ->where('guest_token_hash', hash('sha256', $token))
        ->first();

    abort_unless($session, 401, 'Session expired — please rescan the table QR.');
    $request->attributes->set('guestSession', $session);
    return $next($request);
}
```

4. **Ownership enforced server-side on every write.** Never trust a UUID from the request body. Scope every query through the resolved session:

```php
// Re-adding chapati to the running tab
public function addRound(Request $request)
{
    $session = $request->attributes->get('guestSession');   // from middleware, not from client

    $order = $session->orders()->create([                    // ownership guaranteed by relation
        'round_no' => $session->orders()->count() + 1,
        'placed_by_type' => 'guest',
        'status' => 'placed',
    ]);
    // ... items validated against $session->restaurant_id menu only
}
```

```php
// app/Policies/OrderPolicy.php — staff side
public function update(User $user, Order $order): bool
{
    return $user->restaurant_id === $order->restaurant_id
        && $user->hasAnyRole(['owner','receptionist','waiter']);
}
```

5. **Tenancy scope.** A global `BelongsToRestaurant` scope on all tenant models guarantees staff of Restaurant A can never touch Restaurant B's rows, even with a valid UUID.

6. **Session lifecycle rules.** Session auto-expires N hours after last activity or when the invoice is settled; closed sessions reject all guest writes (only the review endpoint stays open for 48h, still token-bound). Rescanning a QR on an *occupied* table joins the existing session only if the "shared table code" (4-digit, shown on the first guest's screen) is entered — prevents drive-by joining from a photographed QR. Rate-limit order placement per session (e.g. 10 rounds/hour) to stop abuse.

7. **Idempotency keys** on order placement (`Idempotency-Key` header) so double-taps or retries never duplicate a chapati round.

---

## 6. Google Gemini AI Features

All AI calls run as **queued jobs** (never inline in a request), results cached on the model, usage metered per tenant into `ai_usage_logs` against plan limits.

### 6.1 Calorie & nutrition estimation
When an owner saves a menu item (or uploads a dish photo), a job asks Gemini for structured nutrition:

```php
// app/Services/GeminiService.php (Gemini REST API, structured output)
public function estimateNutrition(MenuItem $item): array
{
    $payload = [
        'contents' => [[
            'parts' => array_values(array_filter([
                ['text' => "Estimate nutrition for one standard restaurant serving of:
                    Dish: {$item->name}
                    Description: {$item->description}
                    Cuisine: {$item->restaurant->cuisine}
                    Return realistic values for an Indian restaurant portion."],
                $item->image ? ['inline_data' => [
                    'mime_type' => 'image/jpeg',
                    'data' => base64_encode(Storage::get($item->image)),
                ]] : null,
            ])),
        ]],
        'generationConfig' => [
            'response_mime_type' => 'application/json',
            'response_schema' => [
                'type' => 'OBJECT',
                'properties' => [
                    'calories'    => ['type' => 'INTEGER'],
                    'protein_g'   => ['type' => 'NUMBER'],
                    'carbs_g'     => ['type' => 'NUMBER'],
                    'fat_g'       => ['type' => 'NUMBER'],
                    'confidence'  => ['type' => 'STRING', 'enum' => ['high','medium','low']],
                    'diet_tags'   => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                    'allergens'   => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                ],
                'required' => ['calories','confidence'],
            ],
        ],
    ];

    $res = Http::withHeader('x-goog-api-key', config('services.gemini.key'))
        ->post('https://generativelanguage.googleapis.com/v1beta/models/'
             . config('services.gemini.model').':generateContent', $payload)
        ->throw()->json();

    return json_decode($res['candidates'][0]['content']['parts'][0]['text'], true);
}
```

UI treatment: calorie badge on each menu card ("~ 540 kcal"), cart shows **total meal calories**, and a subtle "AI-estimated · approximate values" disclaimer (important legally — estimates, not lab-tested facts). Owner can override any value manually (`calorie_source = manual`).

### 6.2 Other Gemini features
| Feature | Trigger | Output |
|---|---|---|
| Dish description writer | Owner clicks "✨ Generate" on item form | Appetizing 1–2 line description, per language |
| Menu translation | Owner enables a new language | Full menu i18n JSON, human-editable |
| Dietary/allergen tagging | On item save | veg/vegan/gluten-free/nut-warning tags |
| Smart upsell | Cart screen | Re-ranks co-occurrence suggestions with context (time of day, cart contents) |
| Review sentiment | On review submit | `{sentiment, topics[], severity}` → owner dashboard trends |
| Review reply drafts | Owner opens a review | Polite reply draft in restaurant's tone |
| Weekly insight digest | Scheduled Sunday job | Natural-language summary of the week's analytics |
| Guest food assistant (optional) | Chat bubble on menu | "What's spicy but under 400 kcal?" → answers grounded ONLY in this restaurant's menu JSON |

Guardrails: assistant prompts are grounded with the tenant's menu data and instructed to refuse off-menu topics; per-tenant monthly AI credit limits by plan; all prompts/outputs logged for audit.

---

## 7. API Surface (guest endpoints, v1)

```
POST  /t/{table_uuid}/scan            validate signature → open/join session → set cookie
GET   /api/v1/menu                    menu for session's restaurant (cached, ETag)
GET   /api/v1/session                 current session summary + running total
POST  /api/v1/session/rounds          place a new order round        [idempotent]
GET   /api/v1/session/rounds          all rounds + live item statuses
POST  /api/v1/session/service-request {type: waiter|water|cutlery}
POST  /api/v1/session/request-bill    flips session to bill_requested
POST  /api/v1/session/pay             create Razorpay/Stripe intent (pay-at-table)
POST  /api/v1/session/review          rating + comment (open ≤48h after close)
GET   /api/v1/ai/assistant            SSE chat, menu-grounded            [plan-gated]
```
Staff endpoints mirror these under `/api/v1/staff/...` with Sanctum auth + policies. All broadcast channels documented in §4.2.

---

## 8. UI / UX — Ultra-Modern Dark Theme (Tailwind 4)

### 8.1 Design language
Rich "premium hospitality" dark: true-black base, warm amber/gold accent (appetite + luxury), soft glass surfaces, generous radius, subtle glow on interactive elements. Food photography pops hardest on near-black backgrounds — that's why premium menu apps go dark.

### 8.2 Design tokens (Tailwind 4 `@theme`)
```css
/* resources/css/app.css */
@import "tailwindcss";

@theme {
  /* Surfaces */
  --color-ink-950: #050505;   /* app background (true black feel) */
  --color-ink-900: #0b0b0d;   /* page sections */
  --color-ink-800: #121216;   /* cards */
  --color-ink-700: #1a1a20;   /* elevated cards / modals */
  --color-ink-600: #26262e;   /* borders, dividers */

  /* Text */
  --color-cream-50:  #f7f5f0;  /* headings */
  --color-cream-200: #d8d4cb;  /* body */
  --color-cream-400: #9b978d;  /* muted */

  /* Brand accent — warm gold */
  --color-gold-300: #f5d489;
  --color-gold-400: #ecbf62;
  --color-gold-500: #e0a83e;   /* primary CTA */
  --color-gold-600: #b9862b;

  /* Status */
  --color-mint-400:  #4ade9e;  /* ready / success */
  --color-flame-400: #fb7185;  /* rejected / danger */
  --color-sky-400:   #60a5fa;  /* preparing / info */
  --color-amber-400: #fbbf24;  /* pending */

  --font-display: "Clash Display", "Space Grotesk", sans-serif;
  --font-sans: "Inter", ui-sans-serif, system-ui;

  --radius-card: 1.25rem;
  --shadow-glow: 0 0 24px 0 rgb(224 168 62 / 0.18);
}
```

### 8.3 Component patterns
```html
<!-- Menu item card -->
<article class="group rounded-card bg-ink-800/80 ring-1 ring-ink-600/60
                backdrop-blur-sm overflow-hidden transition
                hover:ring-gold-500/40 hover:shadow-glow">
  <div class="relative aspect-[4/3]">
    <img src="…" class="h-full w-full object-cover
                        transition duration-500 group-hover:scale-105" />
    <span class="absolute left-3 top-3 rounded-full bg-ink-950/70 px-2.5 py-1
                 text-[11px] font-medium text-gold-300 backdrop-blur">
      ~ 540 kcal · AI
    </span>
    <span class="absolute right-3 top-3 grid h-5 w-5 place-items-center
                 rounded-[4px] ring-1 ring-mint-400">
      <span class="h-2.5 w-2.5 rounded-full bg-mint-400"></span> <!-- veg dot -->
    </span>
  </div>
  <div class="space-y-2 p-4">
    <div class="flex items-start justify-between gap-2">
      <h3 class="font-display text-[15px] text-cream-50">Paneer Butter Masala</h3>
      <p class="shrink-0 font-semibold text-gold-400">₹289</p>
    </div>
    <p class="line-clamp-2 text-[13px] leading-relaxed text-cream-400">
      Cottage cheese simmered in silky tomato-cashew gravy…
    </p>
    <div class="flex items-center justify-between pt-1">
      <span class="text-xs text-cream-400">★ 4.8 · 230</span>
      <button class="rounded-full bg-gold-500 px-4 py-1.5 text-[13px]
                     font-semibold text-ink-950 transition
                     active:scale-95 hover:bg-gold-400">
        Add +
      </button>
    </div>
  </div>
</article>
```
Other patterns: sticky bottom cart bar with running total + item-count spring animation; status timeline with pulsing dot for the active state; reception board tiles that flash a gold ring on new-order broadcast; skeleton shimmer loaders; toast notifications sliding from top on staff screens; 80mm print stylesheet (`@media print`) for thermal bills (pure black/white, monospace).

Accessibility: WCAG AA contrast (cream-on-ink passes), 44px touch targets, `prefers-reduced-motion` respected, veg/non-veg conveyed by shape + color (not color alone).

---

## 9. Non-Functional Requirements

| Area | Requirement |
|---|---|
| Performance | Menu TTFB < 300ms (cached JSON + CDN images); reception board handles 100+ concurrent tables |
| Realtime | Order → reception board < 1s p95 via Reverb; polling fallback |
| Security | UUID + signed URLs + hashed session tokens (§5); rate limiting; CSRF; encrypted PII at rest; OWASP top-10 review |
| Compliance | GST invoice format (India), sequential invoice numbering per restaurant/FY, data export & delete (DPDP/GDPR) |
| Availability | Queue workers under Supervisor (same pattern as your existing Contabo setup), Horizon monitoring, daily DB backups |
| Scale path | Redis for cache/queues from day one; images on S3+CDN; DB read replica when needed |

---

## 10. Suggested Build Phases

> **⚠️ Superseded — do not plan from this section.**
> The authoritative build order is `dinesync-phases.md`, which expands this 4-phase sketch into
> 12 sequenced phases with schema, architecture, UI, and verification steps for each. The outline
> below is retained only as the original scoping intent. Where the two disagree, `dinesync-phases.md`
> wins.

**Phase 1 (MVP, ~4–6 weeks):** tenancy + auth + roles, menu builder, tables + signed QR, guest session + ordering + running tab, reception live board (Reverb), bill generation + print, basic KDS.
**Phase 2:** payments at table (Razorpay/Stripe), reviews + ratings, waiter PWA, coupons, WhatsApp bill delivery, SaaS subscription billing.
**Phase 3 (AI):** Gemini calories + descriptions + tagging, review sentiment, upsell, weekly insights, menu assistant.
**Phase 4:** loyalty + gamification, reservations/waitlist, inventory hooks, multi-outlet analytics, custom domains, voice ordering.

---

## 11. Suggested SaaS Plans

| | Starter ₹999/mo | Pro ₹2,499/mo | Enterprise (custom) |
|---|---|---|---|
| Tables | 10 | 40 | Unlimited |
| Outlets | 1 | 3 | Unlimited |
| Staff accounts | 3 | 15 | Unlimited |
| KDS | — | ✓ | ✓ |
| AI credits/mo | 100 | 2,000 | Custom |
| WhatsApp msgs | — | 1,000 | Custom |
| Custom domain | — | — | ✓ |
| Pay-at-table | ✓ | ✓ | ✓ (custom MDR) |

---

*End of documentation v1.0 — DineSync (working title; rename as you like).*
