# AURUM Fine Jewellery — WordPress REST API Documentation

**Base URL:** `{SITE_URL}/wp-json/aurum/v1` (Local: `http://localhost:8080/wp-json/aurum/v1`)  
**Namespace:** `aurum/v1`  
**Controller:** `plugins/aurum-core/src/Rest/RestController.php`  
**Response Envelope:** Standardized via `Aurum\Core\Http\ApiResponder` (sensitive fields such as `user_pass`, `password`, `session_token`, `user_activation_key`, `tg_token`, `api_key`, `dedupe_hash`, and `idempotency_key` are unconditionally stripped).

---

## Authentication & Security Conventions

| Auth Mode | Header / Cookie | Usage |
|---|---|---|
| **WordPress Cookie + Nonce (Browser / Admin)** | `Cookie: wordpress_logged_in_*` + `X-WP-Nonce: <wp_rest nonce>` | Frontend AJAX & WP Admin panel |
| **WordPress Application Passwords (Server / API Clients)** | `Authorization: Basic base64(username:app_password)` | External integrations |
| **HMAC-SHA256 Webhook Signature** | `X-Aurum-Signature: sha256=<hex_hmac>` | Payment gateway webhook callbacks |

### Standard Success Envelope
```json
{
  "success": true,
  "ok": true,
  "data": { "...": "..." }
}
```

### Standard Paginated Envelope
```json
{
  "success": true,
  "ok": true,
  "data": [ { "...": "..." } ],
  "items": [ { "...": "..." } ],
  "total": 70,
  "page": 1,
  "per_page": 12,
  "total_pages": 6,
  "meta": { "total": 70, "page": 1, "per_page": 12, "total_pages": 6 }
}
```

### Standard Error Envelope
```json
{
  "success": false,
  "ok": false,
  "code": "validation_failed",
  "message": "Product name must be at least 2 characters.",
  "errors": { "name_en": "Product name must be at least 2 characters." },
  "error": {
    "code": "validation_failed",
    "message": "Product name must be at least 2 characters.",
    "fields": { "name_en": "Product name must be at least 2 characters." }
  }
}
```

| HTTP Status | Meaning |
|---|---|
| `200 OK` | Request succeeded |
| `201 Created` | Resource created |
| `400 Bad Request` | Malformed parameters |
| `401 Unauthorized` | Authentication required (`rest_not_logged_in`) |
| `403 Forbidden` | Insufficient capability (`rest_forbidden`), invalid webhook signature, or forbidden financial deletion |
| `404 Not Found` | Resource not found (`not_found`) |
| `409 Conflict` | Duplicate SKU, slug, transaction reference, idempotency key, or rapid form resubmission |
| `422 Unprocessable Entity` | Validation failure (`validation_failed`, `invalid_mime`, `amount_mismatch`, `invalid_transition`) |

---

## 1. Authentication Endpoints

WordPress native authentication handles login (`/wp-login.php`, `wp_signon()`) and cookie/Application Password verification. `SecurityGuard` automatically enforces deactivated-account login blocking and logs failed logins.

### `GET /wp-json/aurum/v1/me`
- **Description:** Returns the currently authenticated user's sanitized profile and DB-persisted wishlist (zero password hashes or session tokens).
- **Required Permissions:** Authenticated WordPress user (`is_user_logged_in()`).
- **Parameters:** None.
- **Success Response (`200 OK`):**
```json
{
  "success": true,
  "ok": true,
  "data": {
    "id": 1,
    "username": "admin",
    "display_name": "AURUM Admin",
    "email": "admin@aurum.uz",
    "roles": ["administrator"],
    "registered_at": "2026-11-26 07:04:00",
    "wishlist_count": 2,
    "wishlist": []
  }
}
```
- **Error Response (`401 Unauthorized`):**
```json
{
  "code": "rest_not_logged_in",
  "message": "Authentication required.",
  "data": { "status": 401 }
}
```

---

## 2. User Management Endpoints

Uses native WordPress User APIs (`WP_User`, `get_users()`, `wp_insert_user()`, `wp_update_user()`, `get_user_meta()`, `update_user_meta()`).

### `GET /wp-json/aurum/v1/users`
- **Description:** List, search, and filter registered WordPress users with order count and total spend metadata.
- **Required Permissions:** Administrator (`manage_options` / `aurum_manage_users`).
- **Query Parameters:**
  - `search` *(string, optional)* — Filter by username, email, or display name.
  - `role` *(string, optional)* — WordPress role slug (`administrator`, `customer`, `subscriber`, `shop_manager`, etc.).
  - `account_status` *(string, optional)* — `active` or `deactivated`.
  - `page` *(integer, default: `1`)*, `per_page` *(integer, default: `20`, max: `100`)*.
- **Success Response (`200 OK`):** Paginated list of user summaries (`id`, `username`, `display_name`, `email`, `phone`, `city`, `primary_role`, `roles`, `account_status`, `orders_count`, `total_spent_uzs`, `registered_at`).
- **Error Response (`403 Forbidden`):** Returned for non-admin authenticated users.

### `POST /wp-json/aurum/v1/users`
- **Description:** Create a new WordPress user with securely hashed password and billing/account metadata.
- **Required Permissions:** Administrator (`manage_options` + `create_users`).
- **Request Body:**
```json
{
  "username": "malika_k",
  "email": "malika@example.com",
  "password": "StrongPassword#2026",
  "first_name": "Malika",
  "last_name": "Karimova",
  "phone": "+998 90 123 45 67",
  "city": "Tashkent",
  "role": "customer"
}
```
- **Success Response (`201 Created`):** Created user summary DTO (without password hash).
- **Error Responses:** `422 Unprocessable Entity` (missing/weak fields), `409 Conflict` (duplicate username/email).

### `GET /wp-json/aurum/v1/users/{id}`
- **Description:** Fetch full customer profile including WooCommerce order history, payment history, DB wishlist, inquiries, and audit activity log.
- **Required Permissions:** Administrator (`manage_options` / `aurum_manage_users`).
- **Path Parameters:** `id` *(integer, required)*.
- **Success Response (`200 OK`):**
```json
{
  "success": true,
  "ok": true,
  "data": {
    "user": { "id": 12, "username": "malika_k", "email": "malika@example.com", "account_status": "active" },
    "orders": [],
    "payments": [],
    "wishlist": [],
    "inquiries": [],
    "activity": []
  }
}
```
- **Error Response (`404 Not Found`):** User does not exist.

### `PUT` / `PATCH /wp-json/aurum/v1/users/{id}`
- **Description:** Update user profile fields, change role (enforcing `promote_users` & self-demotion guard), or activate/deactivate account (blocking self-lockout and revoking active sessions on deactivation).
- **Required Permissions:** Administrator (`manage_options` / `aurum_manage_users`).
- **Request Body:**
```json
{
  "first_name": "Malika",
  "phone": "+998 90 999 88 77",
  "city": "Samarkand",
  "role": "customer",
  "account_status": "deactivated"
}
```
- **Success Response (`200 OK`):** Updated user summary DTO.
- **Error Responses:** `404 Not Found`, `422 Unprocessable Entity` (`self_deactivate_blocked`, `self_demote_blocked`, `validation_failed`).

---

## 3. Product Endpoints

Backed by WooCommerce `WC_Product_Simple` + indexed `wp_jl_product_meta` table.

### `GET /wp-json/aurum/v1/products`
- **Description:** Paginated product catalog with multi-facet DB filtering, full-text search, price range, and sorting.
- **Required Permissions:** Public.
- **Query Parameters:**
  - `category` *(string)* — Category slug (e.g. `uzuklar`, `ziraklar`, `bilaguzuklar`).
  - `proba` *(CSV string)* — Hallmarks (`585,750,999.9`).
  - `metal`, `stone`, `paving`, `gender`, `stock` *(CSV strings)*.
  - `style` *(string)* — `elegant`, `minimalist`, `vintage`, `statement`.
  - `min_price`, `max_price` *(number, UZS)*.
  - `search` *(string)* — Search SKU, EN/UZ/RU title, stone, or material.
  - `sort` *(enum)* — `recommended`, `price-asc`, `price-desc`, `newest`.
  - `page` *(int, default `1`)*, `per_page` *(int, default `12`, max `100`)*.
- **Success Response (`200 OK`):** Paginated array of product DTOs.

### `GET /wp-json/aurum/v1/products/{id}`
- **Description:** Retrieve a single product with WooCommerce stock, pricing (UZS + USD), attributes, and gallery URLs.
- **Required Permissions:** Public.
- **Error Response (`404 Not Found`):** Product not found.

### `POST /wp-json/aurum/v1/products`
- **Description:** Create a new WooCommerce product and synchronized `wp_jl_product_meta` row.
- **Required Permissions:** Administrator (`manage_options`).
- **Request Body:**
```json
{
  "sku": "AUR-RNG-7501",
  "name_en": "Imperial Emerald Gold Ring 750",
  "name_uz": "Imperial Zumrad Tillo Uzuk 750",
  "name_ru": "Кольцо с изумрудом 750",
  "category_slug": "uzuklar",
  "price_uzs": 14500000,
  "weight_grams": 4.8,
  "proba": "750",
  "material_label": "Oq oltin",
  "stone_label": "Tabiiy zumrad",
  "gender_key": "her",
  "style_tag": "vintage",
  "manage_stock": 1,
  "stock_quantity": 5,
  "stock_status": "instock"
}
```
- **Success Response (`201 Created`):** Created product DTO.
- **Error Responses:** `409 Conflict` (`duplicate_sku`), `422 Unprocessable Entity` (`validation_failed`).

### `PUT` / `PATCH /wp-json/aurum/v1/products/{id}`
- **Description:** Full (`PUT`) or partial (`PATCH`) product update. `PATCH` merges provided fields into existing DB values automatically.
- **Required Permissions:** Administrator (`manage_options`).
- **Request Body (`PATCH` example):** `{ "price_uzs": 15200000, "stock_quantity": 8 }`
- **Success Response (`200 OK`):** Updated product DTO.

### `DELETE /wp-json/aurum/v1/products/{id}`
- **Description:** Delete product from WooCommerce and `wp_jl_product_meta`.
- **Required Permissions:** Administrator (`manage_options`).
- **Success Response (`200 OK`):** `{ "success": true, "ok": true, "data": { "deleted": true, "id": 142 } }`

---

## 4. Category & Section Endpoints

### `GET /wp-json/aurum/v1/categories`
- **Description:** List all WooCommerce product categories with hero metadata, thumbnail URL, visibility flag, and product counts.
- **Required Permissions:** Public.

### `POST /wp-json/aurum/v1/categories`
- **Description:** Create a new product category (`product_cat` taxonomy) and paired hero banner section.
- **Required Permissions:** Administrator (`manage_options`).
- **Request Body:** `{ "name": "Brooches", "slug": "brooches", "description": "Certified 750 gold brooches", "is_visible": 1 }`
- **Success Response (`201 Created`)** | **Error (`409 Conflict`):** `duplicate_slug`.

### `PUT` / `PATCH /wp-json/aurum/v1/categories/{id}`
- **Description:** Update category name, description, image, hero metadata, or visibility (`is_visible`).
- **Required Permissions:** Administrator (`manage_options`).

### `DELETE /wp-json/aurum/v1/categories/{id}`
- **Description:** Delete product category and its hero record.
- **Required Permissions:** Administrator (`manage_options`).

### `PUT` / `PATCH /wp-json/aurum/v1/categories/{id}/products`
- **Description:** Assign products to a category in bulk.
- **Required Permissions:** Administrator (`manage_options`).
- **Request Body:** `{ "product_ids": [101, 102, 105] }`

### `GET / POST /wp-json/aurum/v1/sections` & `PUT / PATCH / DELETE /wp-json/aurum/v1/sections/{id}`
- **Description:** Manage homepage editorial story cards, featured collections, category heroes, and category rotator slides stored in `wp_jl_sections`.
- **Required Permissions:** `GET` Public; `POST`/`PUT`/`PATCH`/`DELETE` Administrator.

### `GET / PUT / PATCH /wp-json/aurum/v1/sections/visibility`
- **Description:** Read or toggle global storefront visibility switches (`story_section`, `collections_section`, `inspired_section`, `stores_section`, `trust_section`, `category_heroes`, `category_rotators`).
- **Required Permissions:** `GET` Public; `PUT`/`PATCH` Administrator.

---

## 5. Image / Media Management Endpoints

Backed by WordPress Media Library (`media_handle_upload()`, `wp_handle_upload()`, `wp_get_attachment_url()`, `wp_delete_attachment()`) + `wp_jl_media_assets` metadata table with triple validation (extension + MIME + `getimagesize()` + 8 MB max size).

### `GET /wp-json/aurum/v1/media`
- **Description:** Paginated list of managed media assets filterable by `usage_type` (`product`, `gallery`, `banner`, `category`, `site_slot`) and `search`.
- **Required Permissions:** Administrator (`manage_options`).

### `POST /wp-json/aurum/v1/media`
- **Description:** Upload a new image (`multipart/form-data` with file field `image`), store on filesystem via WP Media Library, record URL/metadata in DB, and optionally bind to an entity (`entity_type`, `entity_id`, `slot_key`).
- **Required Permissions:** Administrator (`manage_options`).
- **Success Response (`201 Created`):** Media asset DTO (`id`, `attachment_id`, `file_url`, `mime_type`, `file_size`, `width`, `height`, `usage_type`).
- **Error Responses:** `422 Unprocessable Entity` (`no_file`, `invalid_mime`, `file_too_large`).

### `PUT` / `PATCH /wp-json/aurum/v1/media/{id}`
- **Description:** Replace the underlying image file (when `image` file field is uploaded, propagating the new URL across linked products/banners) or update metadata (`title`, `alt_text`, `usage_type`, `slot_key`).
- **Required Permissions:** Administrator (`manage_options`).

### `DELETE /wp-json/aurum/v1/media/{id}`
- **Description:** Delete media asset from disk and DB while safely restoring fallback URLs on any referencing sections/products so storefront pages never break.
- **Required Permissions:** Administrator (`manage_options`).

---

## 6. Order Management Endpoints (WooCommerce HPOS-Compatible)

Backed directly by WooCommerce CRUD (`wc_get_orders()`, `wc_get_order()`, `wc_create_refund()`). Financial history is **never permanently deleted**.

### `GET /wp-json/aurum/v1/orders`
- **Description:** Paginated list of WooCommerce orders with search (Order ID, customer name, transaction ID), status, gateway/provider, and date range (`date_from`, `date_to`) filters.
- **Required Permissions:** Administrator (`manage_options` / `aurum_manage_orders`).

### `GET /wp-json/aurum/v1/orders/{id}`
- **Description:** Full order details including line items, billing/shipping metadata, payment method, refunded total, net total, and audit events.
- **Required Permissions:** Administrator (`manage_options` / `aurum_manage_orders`).

### `PUT` / `PATCH /wp-json/aurum/v1/orders/{id}`
- **Description:** Update WooCommerce order status (`pending`, `on-hold`, `processing`, `completed`, `cancelled`, `refunded`, `failed`) with an audit note. Automatically processes remaining WooCommerce refund when transitioning to `refunded`.
- **Required Permissions:** Administrator (`manage_options` / `aurum_manage_orders`).
- **Request Body:** `{ "status": "completed", "note": "Dispatched via insured Tashkent courier" }`

### `DELETE /wp-json/aurum/v1/orders/{id}`
- **Description:** **Soft-archives** an order (`_jl_archived = 1`) with audit logging. Never permanently deletes order or financial history.
- **Required Permissions:** Administrator (`manage_options` / `aurum_manage_orders`).
- **Success Response (`200 OK`):**
```json
{
  "success": true,
  "ok": true,
  "data": { "archived": true, "permanently_deleted": false, "order_id": 215 }
}
```

---

## 7. Payment Management & Webhook Endpoints

### `GET /wp-json/aurum/v1/wc/payments`
- **Description:** Unified WooCommerce HPOS-compatible payment transaction ledger supporting `search`, `status`, `provider`, `date_from`, `date_to`, `page`, and `per_page`.
- **Required Permissions:** Administrator (`manage_options` / `aurum_manage_payments`).

### `GET / PUT / PATCH /wp-json/aurum/v1/wc/payments/{id}`
- **Description:** Inspect full payment details & audit trail (`GET`) or update payment status securely via state machine (`PUT`/`PATCH`).
- **Required Permissions:** Administrator (`manage_options` / `aurum_manage_payments`).

### `POST /wp-json/aurum/v1/wc/payments/{id}/verify`
- **Description:** Server-side verification of a payment transaction; stamps verifier user ID, timestamp, and appends an immutable audit event.
- **Required Permissions:** Administrator (`manage_options`).

### `GET / POST /wp-json/aurum/v1/payments`, `GET / PUT / PATCH / DELETE /wp-json/aurum/v1/payments/{id}`, `POST /wp-json/aurum/v1/payments/{id}/verify`
- **Description:** Custom ledger (`wp_jl_payments`) payment endpoints with idempotency key (`idempotency_key`) and unique transaction reference (`transaction_ref`) duplicate prevention.
- **Important:** `DELETE /wp-json/aurum/v1/payments/{id}` intentionally returns **`403 Forbidden`** (`financial_deletion_forbidden`) to protect financial audit integrity.

### `POST /wp-json/aurum/v1/webhooks/payment`
- **Description:** Cryptographically verified payment gateway callback endpoint. Validates `X-Aurum-Signature: sha256=<hmac>` against `AURUM_PAYMENT_WEBHOOK_SECRET`, verifies order amount matches payload `amount_uzs`, settles order via `$order->payment_complete()`, and handles duplicate replays idempotently.
- **Required Permissions:** Public transport + mandatory **HMAC-SHA256 signature verification**.
- **Request Body:**
```json
{
  "order_id": 215,
  "transaction_id": "GW-TX-900123",
  "event": "payment.succeeded",
  "amount_uzs": 14500000,
  "provider": "payme"
}
```
- **Error Responses:** `403 Forbidden` (`invalid_signature`), `422 Unprocessable Entity` (`amount_mismatch`, `invalid_event`), `404 Not Found`.

---

## 8. Admin Dashboard, Financial Analytics & Statistics Endpoints

All financial KPIs are computed directly from actual WordPress / WooCommerce database records (excluding failed, cancelled, pending, and refunded amounts; subtracting partial refunds from gross sales).

### `GET /wp-json/aurum/v1/dashboard/executive`
- **Description:** Complete executive dashboard payload: total users, products, categories, orders, payments, net revenue (total/daily/weekly/monthly/yearly), pending orders, recent orders, recent payments, best-selling products, low-stock alerts, 12-month revenue trend, 14-day sales chart, and payment status distribution.
- **Required Permissions:** Administrator (`manage_options`).

### `GET /wp-json/aurum/v1/dashboard/stats`
- **Description:** Core platform entity counts (products, categories, sections, boutiques, inquiries, payments, migrations).
- **Required Permissions:** Administrator (`manage_options`).

### `GET /wp-json/aurum/v1/wc/analytics` & `GET /wp-json/aurum/v1/analytics/financial`
- **Description:** Financial KPI breakdown with optional `date_from` and `date_to` (`YYYY-MM-DD`) filtering.
- **Required Permissions:** Administrator (`manage_options`).
- **Success Response (`200 OK`):**
```json
{
  "success": true,
  "ok": true,
  "data": {
    "total_payments": 14,
    "successful_payments": 9,
    "pending_payments": 2,
    "failed_payments": 1,
    "cancelled_and_refunded": 2,
    "total_revenue_uzs": 124500000,
    "daily_revenue_uzs": 14500000,
    "weekly_revenue_uzs": 42000000,
    "monthly_revenue_uzs": 98000000,
    "yearly_revenue_uzs": 124500000,
    "monthly_trend_12m": [],
    "daily_trend_14d": [],
    "status_distribution": { "paid": 9, "pending": 2, "failed": 1, "cancelled": 1, "refunded": 1 }
  }
}
```

### `GET /wp-json/aurum/v1/logs`
- **Description:** Paginated operational & security audit logs (`wp_jl_audit_logs`) with secret redaction. Filterable by `level`, `action`, `entity_type`, `search`.
- **Required Permissions:** Administrator (`manage_options`).

---

## 9. Storefront Utility Endpoints (Wishlist, Inquiries, Boutiques & Buyback Rates)

| Method | Endpoint | Permissions | Description |
|---|---|---|---|
| `GET` | `/wishlist` | Public (User or Guest Cookie) | Get DB-persisted wishlist items |
| `POST` | `/wishlist` | Public | Add `{ "product_id": 123 }` or bulk `{ "product_ids": [...] }` |
| `DELETE` | `/wishlist/{product_id}` | Public | Remove single product from wishlist |
| `DELETE` | `/wishlist` | Public | Clear current user/guest wishlist |
| `POST` | `/inquiries` | Public | Submit contact/concierge/buyback form (validated + duplicate cooldown) |
| `GET` | `/inquiries` | Admin | Paginated customer inquiries list |
| `PUT` / `PATCH` / `DELETE` | `/inquiries/{id}` | Admin | Update inquiry status/notes or delete |
| `GET` | `/boutiques` | Public | Active showroom boutiques |
| `POST` / `PUT` / `PATCH` / `DELETE` | `/boutiques` & `/boutiques/{id}` | Admin | Manage boutique records |
| `GET` | `/buyback-rates` | Public | Active gold buyback rates (`999.9`, `750`, `585`) + USD exchange rate |
| `POST` | `/buyback-rates` | Admin | Create or update hallmark buyback rate |
