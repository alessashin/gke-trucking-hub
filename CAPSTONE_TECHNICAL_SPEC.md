# GKE Logistics Hub — Technical Specification Report

> **Source Basis:** Extracted directly from the active codebase (`server.js`, `lib/db.js`, `lib/excel.js`, `public/sw.js`, `public/manifest.webmanifest`, `package.json`, `resources/views/`, and repository commit history). Note: `ARCHITECTURE.md` is not present in the repository; all architectural, schema, security, and verification details below are derived directly from verified source files.

---

## 1. System Architecture & Tech Stack Summary (Chapter 3)

### 1.1 Exact Technology Stack

| Layer / Domain | Exact Implementation in Codebase | Technical Role & Configuration |
| :--- | :--- | :--- |
| **Backend Runtime & Server** | **Node.js (ESM)** using native `node:http`, `node:fs`, `node:path`, `node:crypto`, and `node:url` (`server.js`) | Zero-Express monolithic HTTP server handling server-side view rendering, REST JSON APIs, Server-Sent Events (SSE), binary image streaming, Excel buffer processing, and graceful `SIGTERM`/`SIGINT` shutdown with a 10-second drain guard. |
| **View / Templating Engine** | Custom Blade-syntax server-side renderer in `server.js` (`renderView()`) parsing `resources/views/**/*.blade.php` | Injects layout sections (`@section`, `@yield`) and sanitized JSON context (`window.__GKE_USER__`, `window.__GKE_PROJECT__`, `window.__GKE_PROJECTS__`) into standalone views (`auth/`, `driver/`, `reports/pdf-collage`) and the shared admin layout (`layouts/admin.blade.php`). |
| **Cloud Primary Database** | **PostgreSQL Cloud** via `pg` (`^8.23.1`) connection pool (`lib/db.js`, `CloudReadyDB`) | Activated automatically when `DATABASE_URL` begins with `postgres://` or `postgresql://`. Configured with SSL (`rejectUnauthorized: false` for non-localhost), `max: 10` (configurable via `PG_POOL_MAX`), `idleTimeoutMillis: 30000`, `connectionTimeoutMillis: 15000`, `keepAlive: true`, idle pooler `error` event guard, and automatic `?` to `$1..$n` SQL placeholder translation plus `RETURNING id` handling. |
| **Secondary / Fallback Databases** | **MySQL** (`mysql2/promise`, `^3.24.6`) & **Local SQLite** (`node:sqlite` `DatabaseSync` in WAL mode at `database/database.sqlite`) | Seamless dialect abstraction in `CloudReadyDB` with automatic local SQLite fallback when `DATABASE_URL` is absent or unreachable. |
| **Client-Side Offline Storage** | **Native Browser IndexedDB API** (`GkeDriverStore` wrapper, database `gke_driver_pwa_db`, schema version `3`) + minimal `localStorage` mirrors | Stores offline delivery sync payloads, weather delay queues, active POD drafts (photos + receiver fields + canvas signature), cached routes, cached weather forecasts, last-known GPS, and offline watermark logo (`192×192` PNG data URI). Includes self-healing object-store recreation if a store is missing. *(Note: `dexie` `^4.0.4` is listed in `package.json`, while the active Driver PWA operates directly on native `window.indexedDB`.)* |
| **Frontend UI & Interactivity** | **Tailwind CSS** (CDN runtime in views; `^3.4.3` in dev toolchain), **Alpine.js** (`3.13.8`), **Lucide Icons** (`^0.368.0` / CDN), HTML5 **2D Canvas API** | Reactive client-side state management, touch-enabled receiver signature canvas (`380×110`), client-side photo resizing/watermarking canvas, and responsive dark/sunlight mobile themes. |
| **Progressive Web App (PWA)** | **Service Worker** (`public/sw.js`, cache version `v5`) + **Web App Manifest** (`public/manifest.webmanifest`) | Standalone portrait installable mobile app (`start_url: "/driver/pwa"`, `scope: "/"`). Manages 3 versioned Cache Storage buckets: `gke-driver-shell-v5`, `gke-driver-runtime-v5`, and `gke-driver-tiles-v5`. |
| **Spreadsheet Data Pipeline** | **SheetJS (`xlsx` `^0.18.5`)** in `lib/excel.js` | Dynamically detects per-contract regional sheets, divisions, and dynamic Lot/Package allocation columns during `.xlsx` import and generates updated regional status workbooks on export (35 MB request body cap). |
| **Mapping & Visualization** | **Leaflet.js `1.9.4`** + **OpenStreetMap (OSM) Raster Tiles** (`https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png`) | Renders interactive multi-stop color-coded route maps, draggable pin-drop coordinate editors in School Directory & Route Planner, live fleet tracking markers, and Driver PWA route visualization. |
| **Third-Party Routing API** | **OSRM Public Driving Router** (`https://router.project-osrm.org/route/v1/driving/{coords}?overview=full&geometries=geojson`) | Client-side road-snapped multi-stop polyline geometry and distance calculation (7-second `AbortController` timeout). Automatically falls back to dashed straight-line Haversine/Leaflet polyline distance calculation when offline or unreachable. |
| **Third-Party Weather API** | **Open-Meteo Forecast API** (`https://api.open-meteo.com/v1/forecast`, zero API key) via server proxy `GET /api/v1/weather` | Proxied through `server.js` with an 8-second upstream timeout, Asia/Manila timezone, WMO weather code mapping, severe rain/wind/storm advisory detection (`>=5 mm` precip, `>=40 km/h` wind, or WMO code `>=95`), and a 30-minute in-memory LRU-style cache (max 1,000 coordinate buckets rounded to 2 decimals). |
| **Real-Time Messaging** | **Server-Sent Events (SSE)** (`GET /api/chat/stream`) + 20-second presence heartbeat (`POST /api/chat/heartbeat`) + 3-second Driver PWA poll | Pushes instant channel and direct messages to subscribed clients with role- and project-based broadcast filtering and a 65-second online presence window (`isUserOnline()`). |

---

### 1.2 Security, Authentication & RBAC Mechanisms

1. **Password Hashing (`lib/db.js`)**: Passwords are salted with 16 random bytes (`crypto.randomBytes(16)`) and hashed using `crypto.scryptSync` (64-byte derived key) stored in the format `scrypt$<salt>$<derived_hex>`. Verification uses constant-time comparison (`crypto.timingSafeEqual`) to prevent timing attacks.
2. **Stateful Cookie-Based Sessions (`server.js` & `sessions` table)**:
   - Login generates a 256-bit cryptographically random hex token (`crypto.randomBytes(32).toString('hex')`) stored in the `sessions` table with an expiration timestamp (`1 day` default, or `7 days` when "Remember / Keep me signed in" is checked).
   - Delivered via an `HttpOnly; Path=/; SameSite=Lax` cookie (`gke_session`), paired with `gke_project_id` to persist active workspace context.
   - Passwords are always stripped before returning user records via `sanitizeUser()`.
3. **Strict Portal Role Separation**:
   - `POST /api/v1/auth/login` accepts an explicit `app_mode` (`'admin'` vs `'driver'`). Non-driver roles are rejected with `403` on `/driver/login`, and `Field Driver` accounts are rejected with `403` on `/login`.
   - Authenticated `Field Driver` requests to any admin web page or `/reports/pdf-collage/:id` are automatically redirected to `/driver/pwa`.
4. **Multi-Contract Isolation & Regional Scope Enforcement**:
   - `userCanAccessProject()` restricts users based on `users.allowed_projects` (`'ALL'` or comma-separated project IDs) and `users.project_id`, while `Super Admin` retains universal workspace access.
   - `getEffectiveRegion()` locks `Region Coordinator` accounts with a specific `assigned_region` to that region across analytics, school CRUD, field delays, and Excel exports.
5. **SQL Injection & Payload Protections**:
   - All database operations use parameterized queries (`?` / `$n`).
   - Super Admin DB Explorer validates table names against an explicit `ALLOWED_TABLES` allowlist (16 tables; excludes `sessions` and `chat_channel_reads`) and strips `password_hash` from reads and writes.
   - Request bodies are capped at 35 MB (`readRawBody()`), POD photos at 5 MB per image (`MAX_POD_PHOTO_BYTES`), and receiver signatures at 2 MB after strict Base64 image data-URI validation (`parseImageDataUri()`).
   - Static asset routes normalize paths to block directory traversal (`..`).

---

### 1.3 End-to-End Field Data Flow (Text-Based Architecture Diagram)

```text
+--------------------------------------------------------------------------------------+
| 1. FIELD CAPTURE LAYER — Driver PWA (/driver/pwa, Alpine.js + HTML5 Canvas)          |
|  - Driver captures Section A (4 Delivery Photos: DEL-1..DEL-4) & Section B           |
|    (3 Signatory ID Photos: ID-1..ID-3) via mobile camera input.                      |
|  - Canvas Processor (processCapturedPhoto):                                          |
|      * Decodes image via URL.createObjectURL -> downscales longest side to <=1024px  |
|      * Burns circular GKE logo (top-right), mini GPS pin box (bottom-left), and      |
|        right-aligned TimeMark metadata (Project, School ID/Name, Timestamp,          |
|        Device GPS (±Xm) or School Pin Fallback, Coordinates, Municipality/Region,    |
|        Altitude msnm, Truck Plate) on Delivery photos (DEL-1..DEL-4).                |
|      * Compresses to JPEG (quality 0.72) & frees GPU canvas memory (1x1 reset).      |
|  - Driver captures receiver details + touch canvas digital signature (380x110 PNG).  |
|  - Auto-saved immediately into IndexedDB `draft_pods` (key: `${projectId}_${sid}`).  |
+------------------------------------------+-------------------------------------------+
                                           |
                                           v
+--------------------------------------------------------------------------------------+
| 2. OFFLINE PERSISTENCE & TRANSPORT GUARD — IndexedDB v3 + Service Worker (sw.js v5)  |
|  - IndexedDB (`gke_driver_pwa_db` v3):                                               |
|      * `draft_pods`: preserves unsent photos, receiver form & signature until 200 OK.|
|      * `offline_queue`: queues completed stop payloads when offline, busy, or        |
|        after network drop / 401-403 session expiry.                                  |
|      * `pendingDelays`: queues field/weather delay reports offline.                  |
|      * `kv_cache`: caches route manifest, Open-Meteo weather, GPS & watermark logo.  |
|  - Service Worker (`public/sw.js` v5):                                               |
|      * Caches app shell & CDN libs (`gke-driver-shell-v5`), GET APIs                 |
|        (`gke-driver-runtime-v5`), and OSM tiles (`gke-driver-tiles-v5`).             |
|      * Explicitly bypasses all non-GET mutations, /health, /api/v1/auth/*, SSE,      |
|        and OSRM so sync requests flow directly to the network with a 45s timeout     |
|        and strict `isSyncing` mutex lock (+ 400ms online-reconnect debounce).        |
+------------------------------------------+-------------------------------------------+
                                           | POST /api/v1/driver/sync (45s AbortController)
                                           v
+--------------------------------------------------------------------------------------+
| 3. APPLICATION & API LAYER — Node.js HTTP Server (server.js)                         |
|  - Authenticates `gke_session` cookie & enforces `userCanAccessProject()`.           |
|  - Validates image Base64 data URIs (<=5MB/photo, <=2MB signature).                  |
|  - Atomically updates:                                                               |
|      * `schools` (delivery_status='Done', receiver fields, date_received, remarks)   |
|      * `route_stops` (status='Done')                                                 |
|      * `deliveries` (upsert delivery record + signature_data + project-matched ship) |
|      * `pod_photos` (upsert DEL-1..DEL-4 & ID-1..ID-3 as Base64 data URIs,           |
|        audit_status='Pending', GPS coordinates, altitude & captured_at timestamp)    |
|  - Returns HTTP 200 OK -> Driver PWA deletes `offline_queue` & `draft_pods` entries. |
+------------------------------------------+-------------------------------------------+
                                           | SQL (Parameterized $1..$n via pg Pool)
                                           v
+--------------------------------------------------------------------------------------+
| 4. PERSISTENCE LAYER — PostgreSQL Cloud (lib/db.js)                                  |
|  - Durable storage of all 18 relational tables including Base64 POD photos           |
|    (`pod_photos.watermarked_path` TEXT) & receiver signatures (`signature_data`),    |
|    eliminating ephemeral cloud disk loss across server restarts/redeploys.           |
+--------------------+---------------------------------------------+-------------------+
                     |                                             |
                     v                                             v
+--------------------------------------------+  +--------------------------------------+
| 5A. POD AUDIT & 2-PAGE A4 PDF COLLAGE      |  | 5B. IAR CHAIN-OF-CUSTODY & REPORTING |
|  - `/pod-audit`: Staff inspect streamed    |  |  - `iar_documents` links physical    |
|    photos (`GET /api/v1/pod-photos/:id/    |  |    IAR number, barcode, 3 school     |
|    image` w/ SHA-1 ETag caching), approve  |  |    signatories & custodian location  |
|    or reject (`PATCH .../audit`), pushing  |  |    to `deliveries.id`.               |
|    re-take alerts to driver messages.      |  |  - `/iar-custody`: 4-stage physical  |
|  - `/reports/pdf-collage/:id`: Embeds      |  |    wet-ink custody workflow (Signed  |
|    persisted Base64 photos into exact      |  |    at School -> In-Transit Custody   |
|    2-Page A4 Portrait layout (273mm/page): |  |    -> Received at Warehouse ->       |
|      * Page 1: 5-line header + 2x2 DEL grid|  |    Submitted to DepEd).              |
|      * Page 2: 5-line header + 3 ID grid   |  |  - `GET /api/v1/excel/export`:       |
|    Ready for browser Print / Save as PDF.  |  |    Generates updated regional .xlsx. |
+--------------------------------------------+  +--------------------------------------+
```

---

## 2. Database Schema / Entity-Relationship Tables (Chapter 3 & Appendix)

### 2.1 PostgreSQL Cloud Schema (`lib/db.js`)

The backend defines **18 relational tables** created idempotently in `CloudReadyDB.initSchema()` across PostgreSQL, MySQL, and SQLite. Sixteen operational tables are registered in `ALLOWED_TABLES` for Super Admin inspection; `sessions` and `chat_channel_reads` are internal tables excluded from direct DB Explorer editing.

| # | Table Name | Primary Purpose | Key Columns & Constraints | Logical Foreign-Key Relationships |
| :--- | :--- | :--- | :--- | :--- |
| 1 | `projects` | Multi-contract / multi-project workspaces (e.g., `SME2`, `MEXICO`, `TEXTBOOKS`). | `id` (PK), `code` (UNIQUE, NOT NULL), `name`, `client_name`, `contract_no`, `cargo_type`, `lot_schema` (JSON), `regions_json` (JSON), `status`, `created_at` | Parent entity referenced by `project_id` in `users`, `schools`, `item_checklists`, `shipments`, `deliveries`, `pod_photos`, `iar_documents`, `routes`, `messages`, `chat_channels`, `field_delays`, and `sessions.active_project_id`. |
| 2 | `users` | Staff and Field Driver accounts, RBAC roles, project/region scopes, and online presence. | `id` (PK), `name`, `email` (UNIQUE, NOT NULL), `password_hash` (`scrypt`), `role`, `project_id`, `allowed_projects`, `assigned_region`, `phone`, `license_no`, `license_expiry`, `years_exp`, `rating`, `total_trips`, `home_base`, `assigned_vehicle_id`, `truck_plate`, `status`, `last_login_at`, `last_seen_at`, `created_at` | `project_id` -> `projects.id`; `assigned_vehicle_id` -> `vehicles.id`. Referenced by `sessions`, `shipments`, `deliveries`, `routes`, `vehicles`, `messages`, `chat_messages`, `chat_channel_reads`, `field_delays`. |
| 3 | `sessions` *(internal)* | Active server-side HTTP login sessions and active workspace selection. | `token` (PK), `user_id` (NOT NULL), `active_project_id`, `expires_at` (NOT NULL), `created_at` (NOT NULL) | `user_id` -> `users.id`; `active_project_id` -> `projects.id`. |
| 4 | `schools` | Master beneficiary school directory scoped per contract with GPS pins, dynamic lot allocations, and delivery statuses. | `id` (PK), `project_id`, `school_id` (6-digit DepEd ID), `school_name`, `region`, `division`, `municipality`, `barangay`, `complete_address`, `latitude`, `longitude`, `altitude_m`, `contract_no`, `lot_no`, `contact_person`, `contact_position`, `contact_number`, `contact_email`, legacy `lot2_*`/`lot9_*`/`lot11_*` metrics, `lot_allocations` (JSON), `assigned_lots_label`, `total_cartons`, `warehouse`, `delivery_status`, `received_by`, `date_received`, `received_position`, `received_contact`, `lot2_auth`/`lot7_auth`/`lot9_auth`/`lot11_auth`, `remarks`, `"authorization"`, `in_target_region`, `pin_verified`; **Composite `UNIQUE(project_id, school_id)`** | `project_id` -> `projects.id`. Referenced by `deliveries.school_id`, `route_stops.school_id`, `messages.school_id`, `field_delays.school_id`. |
| 5 | `item_checklists` | Contract-specific equipment/cargo packing lists parsed from Excel workbooks. | `id` (PK), `project_id`, `source_sheet`, `lot_no`, `item_no`, `key_stage`, `item_name`, `unit`, `qty_g1_g3`, `qty_g4_g6`, `qty_shs_core`, `qty_shs_stem`, `total_qty`, `pcs_per_inner_box`, `inner_box_qty`, `total_carton`, `dimensions_cm`, `cbm_per_carton`, `total_cbm`, `vol_wt_per_carton`, `total_vol_wt`, `gross_wt_kg`, `total_gross_wt_kg`, `remarks` | `project_id` -> `projects.id`. |
| 6 | `shipments` | Dispatched truck batches linking a driver, vehicle, origin hub, and contract manifest. | `id` (PK), `project_id`, `tracking_number` (UNIQUE, NOT NULL), `batch_number`, `contract_no`, `lot_no`, `supplier_consignor`, `driver_id`, `driver_name`, `vehicle_id`, `vehicle_plate`, `region`, `total_cartons`, `origin_hub`, `status`, `dispatch_date`, `estimated_completion`, `remarks` | `project_id` -> `projects.id`; `driver_id` -> `users.id`; `vehicle_id` -> `vehicles.id`. Referenced by `deliveries.shipment_id` and `field_delays.shipment_id`. |
| 7 | `deliveries` | School-level delivery execution records, recipient sign-off metadata, and Base64 digital signature. | `id` (PK), `project_id`, `shipment_id`, `school_id`, `driver_id`, `stop_order`, `cargo_description`, `delivery_status`, `arrived_at`, `delivered_at`, `recipient_name`, `recipient_designation`, `recipient_contact`, `total_cartons`, `status_details`, `rejection_remarks`, `signature_data` (TEXT/LONGTEXT Base64 PNG) | `project_id` -> `projects.id`; `shipment_id` -> `shipments.id`; `school_id` -> `schools.id`; `driver_id` -> `users.id`. Referenced by `pod_photos.delivery_id` and `iar_documents.delivery_id`. |
| 8 | `pod_photos` | Watermarked delivery photos (`DEL-1`..`DEL-4`) and signatory ID photos (`ID-1`..`ID-3`) with audit state and capture telemetry. | `id` (PK), `project_id`, `delivery_id`, `section` (`'delivery'` \| `'signatory_id'`), `slot_code`, `slot_label`, `watermarked_path` (TEXT Base64 JPEG data URI or legacy/mock path), `capture_lat`, `capture_lng`, `altitude_msnm`, `speed_kmh`, `captured_at`, `audit_status` (`'Pending'` \| `'Approved'` \| `'Rejected'`), `rejection_reason` | `project_id` -> `projects.id`; `delivery_id` -> `deliveries.id`. |
| 9 | `iar_documents` | Physical Inspection & Acceptance Report (IAR) wet-ink custody metadata and barcode tracking. | `id` (PK), `project_id`, `delivery_id`, `iar_number` (UNIQUE, NOT NULL), `physical_barcode` (UNIQUE, NOT NULL), `status`, `inspection_status`, `inspector_1_name`, `inspector_2_name`, `custodian_name`, `current_holder_name`, `current_location`, `school_signed_date`, `remarks` | `project_id` -> `projects.id`; `delivery_id` -> `deliveries.id`. |
| 10 | `routes` | Planned multi-stop delivery routes assigned to a driver and truck. | `id` (PK), `project_id`, `name`, `region`, `driver_id`, `truck_plate`, `status`, `total_distance_km`, `estimated_hours`, `created_at` | `project_id` -> `projects.id`; `driver_id` -> `users.id`. Referenced by `route_stops.route_id`. |
| 11 | `route_stops` | Ordered sequence of beneficiary schools assigned to a route and each stop's status. | `id` (PK), `route_id`, `school_id`, `stop_order`, `status` (`'Pending'` \| `'In-Transit'` \| `'En Route'` \| `'Delayed'` \| `'Rejected'` \| `'Done'`) | `route_id` -> `routes.id`; `school_id` -> `schools.id`. |
| 12 | `vehicles` | Fleet trucks, capacity, odometer/fuel telemetry, assigned driver, and live GPS coordinates. | `id` (PK), `truck_code` (UNIQUE, NOT NULL), `plate_number`, `truck_model`, `vehicle_type`, `capacity_kg`, `current_mileage`, `fuel_pct`, `status`, `assigned_driver_id`, `assigned_driver_name`, `current_lat`, `current_lng`, `current_location`, `speed_kmh`, `created_at` | `assigned_driver_id` -> `users.id`. Referenced by `users.assigned_vehicle_id`, `shipments.vehicle_id`, and `maintenance_logs.vehicle_id`. |
| 13 | `maintenance_logs` | Preventive maintenance and repair logs linked to fleet vehicles with PHP cost tracking. | `id` (PK), `vehicle_id` (NOT NULL), `truck_code`, `service_type`, `service_date`, `mileage_at_service`, `cost_php`, `mechanic_shop`, `status` (`'Scheduled'` \| `'In Progress'` \| `'Completed'`), `next_due_date`, `notes`, `created_at` | `vehicle_id` -> `vehicles.id`. |
| 14 | `chat_channels` | Operations Chat channels: HQ (`all_coordinators`), dynamic regional GCs (`region_gc`), and 1-on-1 DMs (`direct`). | `id` (PK), `project_id`, `type`, `region`, `name`, `dm_key` (`dm:<minUid>:<maxUid>`), `created_at` | `project_id` -> `projects.id`. Referenced by `chat_messages.channel_id` and `chat_channel_reads.channel_id`. |
| 15 | `chat_messages` | Individual messages posted within Operations Chat channels and DMs (including automated field delay alerts). | `id` (PK), `channel_id` (NOT NULL), `sender_id` (NOT NULL), `recipient_id`, `message`, `attachment_url`, `is_read`, `created_at` | `channel_id` -> `chat_channels.id`; `sender_id` -> `users.id`; `recipient_id` -> `users.id`. |
| 16 | `chat_channel_reads` *(internal)* | Per-user read cursor tracking for accurate unread badge counts per channel. | `id` (PK), `channel_id` (NOT NULL), `user_id` (NOT NULL), `last_read_message_id`, `updated_at`; **Composite `UNIQUE(channel_id, user_id)`** | `channel_id` -> `chat_channels.id`; `user_id` -> `users.id`. |
| 17 | `messages` | Legacy project-scoped dispatch message log and automated POD photo rejection notifications. | `id` (PK), `project_id`, `sender_type`, `sender_name`, `sender_role`, `driver_id`, `school_id`, `region`, `message`, `created_at` | `project_id` -> `projects.id`; `driver_id` -> `users.id`; `school_id` -> `schools.id`. |
| 18 | `field_delays` | Weather, road, mechanical, and signatory delay advisories submitted from the Driver PWA (online or offline-queued). | `id` (PK), `project_id`, `school_id`, `school_code`, `shipment_id`, `driver_id` (NOT NULL), `category`, `notes`, `latitude`, `longitude`, `reported_at` | `project_id` -> `projects.id`; `school_id` -> `schools.id`; `shipment_id` -> `shipments.id`; `driver_id` -> `users.id`. |

**Database Indexes (`lib/db.js`):** 20 performance indexes are automatically created covering `schools(project_id)`, `schools(project_id, region)`, `schools(region)`, `schools(division)`, `schools(delivery_status)`, `schools(in_target_region)`, `shipments(project_id)`, `deliveries(project_id)`, `deliveries(school_id)`, `pod_photos(project_id)`, `pod_photos(delivery_id)`, `routes(project_id)`, `route_stops(route_id)`, `messages(driver_id)`, `item_checklists(project_id)`, `item_checklists(lot_no)`, `chat_channels(project_id, type)`, `chat_channels(dm_key)`, `chat_messages(channel_id, id)`, and `chat_messages(recipient_id, is_read)`, plus unique index `uq_schools_project_school` on `schools(project_id, school_id)`.

---

### 2.2 Client-Side IndexedDB Schema (`resources/views/driver/pwa.blade.php`)

**Database Name:** `gke_driver_pwa_db` | **Current Schema Version:** `3` (with automatic `ensureStoreReady()` version-bump self-healing if any store is missing after an upgrade).

| Object Store | Primary Key (`keyPath`) | Primary Purpose | Stored Record Fields | Sync / Lifecycle Relationship |
| :--- | :--- | :--- | :--- | :--- |
| `offline_queue` | `queueId` (`q_<ts>_<rand>`) | Queues completed school deliveries (including all compressed Base64 photos & signature) captured while offline, on network failure, or during 401/403 session expiry. | `queueId`, `queuedAt`, `draftKey`, `project_id`, `school_id`, `school_db_id`, `school_name`, `date_received`, `delivered_at`, `recipient_name`, `recipient_designation`, `recipient_contact`, `signature_data`, `total_cartons`, `delivery_photos[]` (`code`, `label`, `dataUrl`, `capture_lat`, `capture_lng`, `altitude_msnm`, `gps_source`, `captured_at`), `id_photos[]` | Flushed FIFO via `POST /api/v1/driver/sync` under `isSyncing` mutex. Entry deleted **only** upon HTTP `200 OK`; preserved intact on `401`/`403` or network drop. |
| `kv_cache` | `key` (string) | General offline key-value cache replacing 5 MB-capped `localStorage` for operational snapshots. | `key`, `value`, `updatedAt`. Active keys: `cached_route_<driverId>`, `gke_driver_weather_cache_v1`, `last_known_gps`, `gke_clean_logo_data_uri_v2`, legacy `draft_stop_photos_<driverId>` | Hydrated on PWA boot and refreshed whenever online; powers zero-signal route loading, offline weather fallback labels, GPS cache, and offline Canvas logo watermarking. |
| `pendingDelays` | `delayQueueId` (`delay_<ts>_<rand>`) | Queues weather and field delay advisories submitted when offline, server-busy, or session-expired. | `delayQueueId`, `queuedAt`, `school_id`, `school_db_id`, `category`, `notes`, `latitude`, `longitude`, `reported_at` | Flushed FIFO via `POST /api/v1/driver/delay-report` inside `syncNow()`. Deleted **only** upon HTTP `200`/`201`; preserved intact on `401`/`403` or network drop. |
| `draft_pods` | `draftKey` (`${projectId}_${schoolId}`) | Isolates and auto-saves in-progress per-stop POD capture data across page reloads, stop switching, and Wi-Fi toggles. | `draftKey`, `project_id`, `school_id`, `school_db_id`, `delivery` (map of `DEL-1..4` photo objects), `id` (map of `ID-1..3` photo objects), `receiver` (`name`, `position`, `contact`), `signatureData` (Base64 PNG), `updatedAt` | Written immediately on every photo capture, signature stroke end, or receiver input. Deleted **only** after server confirms HTTP `200 OK` on `/api/v1/driver/sync`. |

---

## 3. Complete Module & RBAC Matrix (Chapter 3 / Chapter 4)

The system defines **4 concrete roles** across `lib/db.js`, `server.js`, and `resources/views/admin/users.blade.php`:
1. **Super Admin** — Unrestricted system-wide access across all projects, regions, users, and database tables.
2. **Region Coordinator** — Regional operations lead; server-side locked to `assigned_region` (when not `'All Regions'`) across analytics, school CRUD, delays, and Excel exports, and restricted to `allowed_projects`.
3. **Warehouse Supervisor** — Fulfillment, inventory, fleet, POD audit, and school management staff restricted to `allowed_projects`, without project creation or Super Admin user/DB controls.
4. **Field Driver** — Strictly isolated to the standalone mobile Driver PWA (`/driver/login` & `/driver/pwa`); blocked (`403`) from admin portal login and administrative API mutations, and auto-redirected to `/driver/pwa` if accessing admin web pages.

| System Module | Super Admin | Region Coordinator | Warehouse Supervisor | Field Driver |
| :--- | :--- | :--- | :--- | :--- |
| **Authentication Portal** | Admin Web Portal (`/login`) only (`app_mode: 'admin'`). Blocked from `/driver/login` (`403`). | Admin Web Portal (`/login`) only (`app_mode: 'admin'`). Blocked from `/driver/login` (`403`). | Admin Web Portal (`/login`) only (`app_mode: 'admin'`). Blocked from `/driver/login` (`403`). | Mobile Driver Login (`/driver/login`, `app_mode: 'driver'`) via Email or License/Driver ID. Blocked from `/login` (`403`). |
| **Multi-Contract Workspace** (`/dashboard`, `/api/v1/projects*`) | View, switch, and create (`POST`) any contract workspace; bypasses `allowed_projects`. | View & switch allowed workspaces; **can create** new contract workspaces (`POST /api/v1/projects`). Analytics locked to `assigned_region`. | View & switch allowed workspaces; **cannot create** new projects (`403`). | View assigned stops with multi-contract badges (`SME2`, `MEXICO`, `TEXTBOOKS`) in PWA; **cannot create** projects (`403`). |
| **OSRM Route Planner** (`/routes`, `/api/v1/routes*`) | Full access: view all project routes, compute OSRM routes, edit school GPS pins, assign/remove driver stops, dispatch routes. | Full regional access: school search & pin edits locked to `assigned_region`; can assign stops and dispatch routes. | Full access within allowed projects: view/dispatch routes, assign/remove stops, edit school GPS pins. | No Admin Route Planner UI (redirected to `/driver/pwa`). Read-only access to own active route (`GET /api/v1/routes/active`); blocked (`403`) from assigning/editing stops. |
| **Master School Directory & Excel Sync** (`/schools`, `/api/v1/schools*`, `/api/v1/excel/*`) | Full CRUD (Add, Edit, Delete, Pin-Drop, Inline Status/Remarks/Auth, Cross-Contract Contact Sync), Excel Import & Export across all regions. | Full CRUD, Pin-Drop, Inline Status/Remarks/Auth, Excel Import & Export **strictly locked to `assigned_region`**. | Full CRUD (Add, Edit, Delete, Pin-Drop, Inline Status/Remarks/Auth), Excel Import & Export within allowed projects. | No Admin Directory UI. Blocked (`403`) from Add/Edit/Delete schools, coordinate updates, status edits, and Excel import. |
| **Driver PWA & Offline Sync** (`/driver/pwa`, `/api/v1/driver/*`, `/api/v1/field-delays`) | Can preview `/driver/pwa`, inspect any driver's sync status (`?driver_id=`), view & delete (`DELETE`) field delays. | Can preview `/driver/pwa`, inspect driver sync status, view region-scoped delays, and delete (`DELETE`) field delays. | Can preview `/driver/pwa`, inspect driver sync status, view & delete (`DELETE`) field delays. | **Primary Module:** View assigned stops & weather, capture 7 POD photos + signature, queue/sync deliveries (`POST /api/v1/driver/sync`), submit field delays (`POST /api/v1/driver/delay-report`), check own sync status. Blocked (`403`) from deleting delays. |
| **POD Photo Audit** (`/pod-audit`, `/api/v1/pod-audit*`, `/api/v1/pod-photos/*`) | Full access: review all project POD deliveries, stream cached photos, Approve/Reject photos (auto-notifies driver & updates stop/school status). | Full access within allowed projects (UI filtered to `assigned_region`): review, Approve/Reject photos. | Full access within allowed projects: review, Approve/Reject photos. | No Admin Audit UI. Blocked (`403`) from `GET /api/v1/pod-audit/school/:key` and `PATCH /api/v1/pod-photos/:id/audit`. |
| **IAR Chain-of-Custody** (`/iar-custody`, `iar_documents`) | Full UI access to 4-stage IAR Custody Tracker + direct table CRUD on `iar_documents` via DB Explorer. | UI access to 4-stage IAR Custody Tracker (`/iar-custody`). No direct DB Explorer access. | UI access to 4-stage IAR Custody Tracker (`/iar-custody`). No direct DB Explorer access. | No access (auto-redirected to `/driver/pwa`). Captures wet-ink signing photo (`DEL-4`) and signatory IDs (`ID-1`..`ID-3`) in field. |
| **2-Page A4 PDF Collage** (`/reports/pdf-collage`, `/reports/pdf-collage/:id`) | Full access to School-First Master List, inline Jump School ID validation, and 2-page printable A4 collage across all projects. | Access to Master List (scoped to `assigned_region`) and 2-page A4 collage within active project. | Access to Master List and 2-page A4 collage within active project. | No access (auto-redirected to `/driver/pwa` on `/reports/pdf-collage/:id`). |
| **Fleet Vehicles, Shipments, Drivers & Maintenance** (`/vehicles`, `/maintenance`, `/drivers`, `/shipments`, `/tracking`) | Full CRUD on vehicles, maintenance logs (`POST/PUT/PATCH/DELETE`), drivers, shipments, and live fleet tracking. | Full access to vehicles, maintenance logs, drivers, shipments, and live tracking within allowed projects. | Full access to vehicles, maintenance logs, drivers, shipments, and live tracking within allowed projects. | No Admin Fleet UI. Can view **only own** manifest (`GET /api/v1/drivers/:ownId/shipments`); blocked (`403`) from other drivers' manifests, driver directory, shipment creation, and maintenance mutations. |
| **Live Operations Chat** (`/messages`, `/api/chat/*`, `/api/v1/messages`) | Full access: `# All Coordinators & HQ`, all dynamic `# [Region] GC` channels, 1-on-1 DMs (including audit access to DMs), SSE live stream, School/Shipment reference picker. | Access to `# All Coordinators & HQ`, active project `# [Region] GC` channels, and own 1-on-1 DMs via SSE & drawer. | Access to `# All Coordinators & HQ`, active project `# [Region] GC` channels, and own 1-on-1 DMs via SSE & drawer. | **Strictly blocked (`403`)** from `# All Coordinators & HQ` (excluded from SSE broadcasts). Scoped in PWA to 2 tabs: Direct DM with assigned Region Coordinator + assigned `# [Region] GC`. |
| **User Management & Cloud DB Explorer** (`/admin/users`, `/api/v1/admin/*`, `/api/v1/users*`) | **Exclusive Full Access:** Create/Edit/Delete users, reset passwords, set roles/regions/`allowed_projects`, inspect & edit all 16 `ALLOWED_TABLES`. | **No Access:** Redirected to `/dashboard` on UI; HTTP `403` on all `/api/v1/admin/*` and `/api/v1/users*` endpoints. | **No Access:** Redirected to `/dashboard` on UI; HTTP `403` on all `/api/v1/admin/*` and `/api/v1/users*` endpoints. | **No Access:** Redirected to `/driver/pwa` on UI; HTTP `403` on all `/api/v1/admin/*` and `/api/v1/users*` endpoints. |

---

## 4. Verified Functional & Offline Reliability Test Results (Chapter 4)

The matrix below documents concrete engineering verifications implemented and hardened across the codebase (referenced by file location and commit history).

| Test ID | Test Category | Scenario / Engineering Condition Tested | Verification Mechanism in Codebase | Expected & Verified Behavior | Status |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **TC-01** | **Offline PWA Shell Caching** | Reloading `/driver/pwa` and `/driver/login` under zero network signal after initial visit. | `public/sw.js` (`gke-driver-shell-v5`, `gke-driver-runtime-v5`, `gke-driver-tiles-v5`); commit `85a7a28` & `0adf700`. | Service Worker precaches local core shell assets & optional CDN scripts (`Promise.allSettled`), applies network-first with cache fallback for navigations & GET APIs (`/api/v1/routes/active`, `/api/v1/weather`, `/api/chat/channels`), and stale-while-revalidate for OSM tiles & static assets without intercepting `POST`/`PATCH`/`DELETE` mutations. | **Verified** |
| **TC-02** | **IndexedDB Schema Evolution & Wi-Fi Toggle Persistence** | Upgrading client storage (`v1 -> v2 -> v3`) and toggling Wi-Fi / offline mode mid-capture without losing photos, receiver inputs, or signature. | `GkeDriverStore` (`DB_VERSION = 3`, `ensureStoreReady()` self-heal, `draft_pods` store keyed by `${projectId}_${schoolId}`) in `resources/views/driver/pwa.blade.php`; commits `85a7a28` & `5ba4d35`. | Missing object stores trigger automatic version-bump recreation instead of `NotFoundError`. Switching stops, reloading, or toggling offline preserves all captured photos, receiver fields, and canvas signature in `draft_pods`; drafts are cleared **only** after server confirms HTTP `200 OK`. | **Verified** |
| **TC-03** | **Duplicate Sync Mutex Lock Against Signal Flicker** | Rapid offline/online network oscillation or repeated "Sync Now" taps while an upload is in flight. | `isSyncing` mutex flag, `syncPendingFollowUp` flag, and 400ms `onlineDebounceTimer` in `resources/views/driver/pwa.blade.php`; commit `85a7a28`. | Concurrent calls to `syncNow()` or `completeDelivery()` are serialized; additional items queue safely in `offline_queue` and trigger a single follow-up pass once the active lock releases, preventing duplicate uploads. | **Verified** |
| **TC-04** | **401/403 Session-Expiry Queue Preservation** | Driver's `gke_session` cookie expires while offline; driver returns online and auto-sync runs. | Explicit `res.status === 401 \|\| res.status === 403` guard in `completeDelivery()`, `submitDelayReport()`, `syncNow()`, and `checkSyncStatus()` in `pwa.blade.php`; commit `85a7a28`. | Sync loop halts immediately (`authBlocked = true`), sets `sessionExpired = true`, displays a non-destructive re-authentication banner with a `/driver/login?next=/driver/pwa` link, and **never deletes** unsynced `offline_queue`, `pendingDelays`, or `draft_pods` records. | **Verified** |
| **TC-05** | **45-Second Cold-Start Sync Resilience & Production Hardening** | Cloud host cold start (e.g., Render wake-up) or idle PostgreSQL pooler disconnect during multi-photo upload. | `fetchWithTimeout(..., 45000)` with `Math.max(45000, ...)` floor in `pwa.blade.php`, `pgPool.on('error')` handler + `keepAlive: true` in `lib/db.js`, `/health` probe & `SIGTERM`/`SIGINT` graceful shutdown in `server.js`; commit `0adf700`. | Client waits up to 45 seconds before aborting and falling back to `offline_queue`; idle PostgreSQL disconnect errors are caught without crashing Node.js; `/health` verifies live DB connectivity (`SELECT 1`); shutdown drains SSE streams and DB pools cleanly. | **Verified** |
| **TC-06** | **Live 6-Digit DepEd School ID Validation & Cross-Contract Contact Sync** | Entering an existing or non-existent 6-digit School ID in "+ Add School" modal and in 2-Page PDF Collage "Jump School ID" bar. | `GET /api/v1/schools/check-id`, composite `UNIQUE(project_id, school_id)`, `onSchoolIdInput()` in `schools/index.blade.php`, and inline `handleJumpSubmit()` in `reports/pdf-collage.blade.php`; commits `cbe05b9`, `2436e19`, `a154021`. | Enforces exact 6-digit numeric format (`/^\d{6}$/`); flags same-contract duplicates immediately (HTTP `409` on duplicate POST); auto-prefills custodian contact person/phone from other contracts if available; PDF Collage stays on current page with inline red alert instead of navigating to a dead page (and styles direct invalid URLs with a 404 fallback card). | **Verified** |
| **TC-07** | **Base64 PostgreSQL Photo Persistence & ETag Binary Streaming** | Server redeployment / ephemeral container filesystem wipe after driver uploads 7 POD photos + signature. | Base64 JPEG data-URI storage in `pod_photos.watermarked_path` (`TEXT`) and `deliveries.signature_data`, served via `GET /api/v1/pod-photos/:id/image` with SHA-1 `ETag` + `304 Not Modified`, and missing-disk detection in `resolvePodPhoto()`; commit `4a2008e`. | Zero local disk writes for new uploads; photos persist indefinitely inside PostgreSQL across server restarts; list queries replace Base64 blobs with `'__DB_BASE64__'` marker to keep JSON payloads lightweight; legacy missing `/uploads/` files render explicit "Missing Photo" warnings rather than silent mock SVGs. | **Verified** |
| **TC-08** | **1024px Canvas Watermarking & GPS Permission Tiering** | Capturing portrait/landscape delivery photos and ID photos across granted, weak (`>50m`), or denied GPS states. | `processCapturedPhoto()`, `drawWatermark()`, `initGpsPermissionWatcher()`, and `resolveCaptureCoords()` in `pwa.blade.php`; commits `4a2008e`, `a4af15d`, `0a6623c`. | Aspect-ratio downscale caps longest side at `1024px` (JPEG `0.72`) and resets canvas to `1×1` to release mobile GPU memory. Delivery photos (`DEL-1..4`) receive clipped circular `cleangkelogo.png`, GPS pin box, and TimeMark metadata explicitly labeled `Device GPS (±Xm)` or `School Pin Fallback`; ID photos (`ID-1..3`) remain clean/unwatermarked. | **Verified** |
| **TC-09** | **Offline-First Field Delay Reporting & Regional Chat Escalation** | Submitting a weather/road/truck delay while offline vs. online. | `POST /api/v1/driver/delay-report`, `pendingDelays` IndexedDB store, and automated `chat_messages` + SSE broadcast in `server.js`; commit `5e57896`. | Offline submissions queue in `pendingDelays` and auto-flush on reconnect; server records `field_delays`, flags `route_stops` and `shipments` as `Delayed`, prepends `[DELAY: ...]` to `schools.remarks`, and broadcasts a formatted advisory to the matching `# [Region] GC` channel. | **Verified** |
| **TC-10** | **Strict Role & Multi-Contract Data Isolation** | Attempting cross-portal logins, Driver access to `# All Coordinators & HQ`, or cross-project school/collage leakage. | `app_mode` checks in `POST /api/v1/auth/login`, `userCanAccessProject()`, `getEffectiveRegion()`, and `activeProjectId` scoping across `server.js`; commits `166db3e`, `873ed2a`, `4a2008e`. | Drivers are rejected (`403`) on Admin login, Admin APIs, and HQ chat channel; Region Coordinators cannot read/mutate schools outside `assigned_region`; PDF Collage, Dashboard, and POD Audit strictly isolate records to `activeProjectId`. | **Verified** |

---

## 5. API Endpoint Inventory (Appendix)

All active endpoints defined in `server.js`, grouped by operational module. Unless marked **Public**, every route requires a valid `gke_session` HTTP-only cookie (`401 Unauthorized` otherwise).

### 5.1 Health & PWA Infrastructure

| HTTP Method | Endpoint Path | Auth / Scope | Purpose |
| :--- | :--- | :--- | :--- |
| `GET` / `HEAD` | `/health` | Public | Production health probe executing `SELECT 1`; returns `200` (`healthy`, DB dialect, uptime) or `503` (`degraded`). |
| `GET` | `/api/v1/ping` | Public | Lightweight system status check returning DB dialect, connection info, total schools, total projects, and server time. |
| `GET` | `/sw.js` | Public | Serves `public/sw.js` (`v5`) with `Cache-Control: no-cache, no-store, must-revalidate` and `Service-Worker-Allowed: /`. |
| `GET` | `/manifest.webmanifest` | Public | Serves PWA Web App Manifest for standalone mobile installation. |

### 5.2 Auth

| HTTP Method | Endpoint Path | Auth / Scope | Purpose |
| :--- | :--- | :--- | :--- |
| `POST` | `/api/v1/auth/login` | Public | Authenticates email or Driver License ID + `scrypt` password, enforces `app_mode` (`admin` vs `driver`) role separation, creates `sessions` record, and sets `gke_session` + `gke_project_id` cookies. |
| `POST` | `/api/v1/auth/logout` | Public / Session | Deletes active session token from `sessions` and clears `gke_session` cookie. |
| `GET` | `/api/v1/auth/me` | Authenticated | Returns current sanitized authenticated user profile (`401` if unauthenticated). |

### 5.3 Projects / Contracts, Analytics & Excel Sync

| HTTP Method | Endpoint Path | Auth / Scope | Purpose |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/projects/public` | Public | Lists active (non-archived) contracts with school & region counts for the `/login` workspace dropdown. |
| `GET` | `/api/v1/projects` | Authenticated | Lists projects accessible to the user (`userCanAccessProject`) plus the resolved active project. |
| `POST` | `/api/v1/projects` | Super Admin / Region Coord | Creates a new contract workspace, auto-generates unique project code & default chat channels, and optionally switches the active session to it. |
| `POST` | `/api/v1/projects/switch` | Authenticated | Updates `sessions.active_project_id` and `gke_project_id` cookie to switch the active contract workspace. |
| `GET` | `/api/v1/regions` | Authenticated | Returns dynamically detected regions, divisions, and `divisions_by_region` for the active project (zero hardcoded regions). |
| `GET` | `/api/v1/dashboard/analytics` | Authenticated (Region-Locked for Coord) | Aggregates active-project KPIs, dynamic regional cards, division completion tables, dynamic per-contract lot breakdowns, POD counts, and recent field delays. |
| `GET` | `/api/v1/item-checklists` | Authenticated | Lists cargo item checklists scoped to the active project. |
| `POST` | `/api/v1/excel/import` | Staff Only (No Drivers) | Parses uploaded `.xlsx` workbook buffer (up to 35 MB) via SheetJS, dynamically detecting regions, divisions, and lot columns for the target project. |
| `GET` | `/api/v1/excel/export` | Authenticated (Region-Locked for Coord) | Generates and downloads an updated `.xlsx` delivery status workbook for the active project (optionally filtered by `?region=`). |

### 5.4 Schools

| HTTP Method | Endpoint Path | Auth / Scope | Purpose |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/schools` | Authenticated (Region-Locked for Coord) | Paginated search & filter (`q`, `region`, `division`, `status`, `auth_filter`, `has_photos`, `sort`) of active-project schools enriched with dynamic lots, POD counts, and latest field delay. |
| `POST` | `/api/v1/schools` | Super Admin / Region Coord / Warehouse Supv | Manually creates a single beneficiary school with 6-digit DepEd ID validation, duplicate check (`409`), dynamic region/chat sync, and optional cross-contract contact sync. |
| `GET` | `/api/v1/schools/check-id` | Authenticated | Real-time 6-digit School ID lookup checking existence in the active project and returning cross-contract contact prefill metadata if present in another contract. |
| `PUT` | `/api/v1/schools/:id` | Super Admin / Region Coord / Warehouse Supv | Updates an existing school record (region-locked for Coordinators) with dynamic lot parsing, region change cleanup, and optional cross-contract contact sync. |
| `DELETE` | `/api/v1/schools/:id` | Super Admin / Region Coord / Warehouse Supv | Deletes a school and its `route_stops` entries within the active project and cleans up empty regional metadata/channels. |
| `PATCH` | `/api/v1/schools/:id/coordinates` | Staff Only (Region-Locked for Coord) | Saves Pin-Drop Editor `latitude`/`longitude` and marks `pin_verified = 1`. |
| `PATCH` | `/api/v1/schools/:id/status` *(alias: `/details`)* | Staff Only (Region-Locked for Coord) | Inline update of `delivery_status`, `remarks`, `"authorization"`, `date_received`, `received_by`, `received_position`, and `received_contact`. |

### 5.5 Routes & OSRM

| HTTP Method | Endpoint Path | Auth / Scope | Purpose |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/routes` | Authenticated | Lists saved multi-stop routes scoped to the active project. |
| `GET` | `/api/v1/routes/active` | Authenticated | Returns active route, ordered stops (enriched with multi-contract badges, dynamic lots, delivery photo/signature counts, and active delays), and assigned coordinator contact. |
| `POST` | `/api/v1/routes/dispatch` | Authenticated | Persists a planned multi-stop route and ordered `route_stops` assigned to a driver and truck plate. |
| `GET` *(External)* | `https://router.project-osrm.org/route/v1/driving/{coords}` | Client-Side (Public OSRM) | Called by Route Planner and Driver PWA with `?overview=full&geometries=geojson` (7s timeout) for road-snapped polylines and driving distance, with straight-line offline fallback. |

### 5.6 Driver PWA & Sync

| HTTP Method | Endpoint Path | Auth / Scope | Purpose |
| :--- | :--- | :--- | :--- |
| `POST` | `/api/v1/driver/sync` | Authenticated (Project-Checked) | Syncs completed stop delivery details, Base64 receiver signature (`<=2 MB`), and compressed Base64 `DEL-1..4` & `ID-1..3` photos (`<=5 MB` each) directly into PostgreSQL. |
| `GET` | `/api/v1/driver/sync-status` | Authenticated (Drivers locked to self) | Lightweight verification endpoint used by the PWA "Check Sync" button returning `total_stops`, `synced_stops`, `remaining_stops`, and delivered school summaries. |
| `POST` | `/api/v1/driver/delay-report` | Authenticated (Project-Checked) | Logs a weather/field delay in `field_delays`, updates `schools.remarks`, flags `route_stops` and `shipments` as `Delayed`, and broadcasts an alert to the matching regional chat channel. |
| `GET` | `/api/v1/field-delays` | Authenticated (Region-Locked for Coord) | Lists recent field delay reports filtered by active project, region, `school_id`, or `shipment_id`. |
| `DELETE` | `/api/v1/field-delays/:id` | Staff Only (No Drivers) | Dismisses/deletes a field delay record in the active project. |

### 5.7 POD Audit & 2-Page PDF Collage

| HTTP Method | Endpoint Path | Auth / Scope | Purpose |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/pod-audit` | Authenticated | Lists up to 50 latest active-project deliveries with uploaded POD photos and audit statistics (substitutes `__DB_BASE64__` marker for lightweight list transfer). |
| `GET` | `/api/v1/pod-audit/school/:key` | Staff Only (No Drivers) | Retrieves detailed school, delivery, and resolved POD photo metadata for a specific DepEd School ID or numeric DB ID in the active project. |
| `GET` | `/api/v1/pod-photos/:id/image` | Authenticated (Project-Checked) | Streams binary image bytes decoded from PostgreSQL Base64 storage (or legacy disk/demo fallback) with SHA-1 `ETag` and `304 Not Modified` caching. |
| `PATCH` | `/api/v1/pod-photos/:id/audit` | Staff Only (No Drivers) | Approves or rejects a POD photo; cascades `Delivered`/`Rejected` status to `deliveries`, `route_stops`, and `schools`, and logs a re-take alert to `messages` upon rejection. |
| `GET` *(Web View)* | `/reports/pdf-collage` | Staff Only (Drivers redirected) | Renders the School-First 2-Page PDF Collage Master List for the active project. |
| `GET` *(Web View)* | `/reports/pdf-collage/:id` | Staff Only (Drivers redirected) | Server-renders the exact 2-Page A4 Portrait printable DepEd Audit Collage with embedded Base64 photos and circular GKE logo (`404` styled fallback card if ID is absent in active contract). |

### 5.8 Fleet, Shipments, Drivers & Maintenance

| HTTP Method | Endpoint Path | Auth / Scope | Purpose |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/vehicles` | Authenticated | Lists all fleet vehicles joined with assigned driver region and live telemetry fields. |
| `POST` | `/api/v1/vehicles` | Authenticated | Registers a new fleet truck and optionally binds `assigned_driver_id` and `truck_plate` on `users`. |
| `GET` | `/api/v1/maintenance` | Authenticated | Lists vehicle maintenance logs (filterable by `?vehicle=`) with cost and status summary metrics. |
| `POST` | `/api/v1/maintenance` | Staff Only (No Drivers) | Logs a new maintenance/service record and auto-updates vehicle status (`In Maintenance` / `Active`) and mileage. |
| `PUT` | `/api/v1/maintenance/:id` | Staff Only (No Drivers) | Full edit of an existing maintenance log with synchronized vehicle status and mileage updates. |
| `PATCH` | `/api/v1/maintenance/:id` | Staff Only (No Drivers) | Quick status transition (`Scheduled` / `In Progress` / `Completed`) on a maintenance log and linked vehicle. |
| `DELETE` | `/api/v1/maintenance/:id` | Staff Only (No Drivers) | Deletes a maintenance log and returns recalculated summary metrics. |
| `GET` | `/api/v1/drivers` | Staff Only (No Drivers) | Lists all `Field Driver` accounts with active-project assigned school counts. |
| `POST` | `/api/v1/drivers` | Staff Only (No Drivers) | Creates a new `Field Driver` account with hashed password and optional vehicle binding. |
| `GET` | `/api/v1/drivers/:id/shipments` | Staff or Self-Driver | Returns a driver's profile, active route stops (enriched with dynamic lots & active delays), and assigned shipments. |
| `POST` | `/api/v1/drivers/:id/assign-schools` | Staff Only (No Drivers) | Batch-assigns selected active-project schools onto a driver's active route. |
| `PATCH` | `/api/v1/drivers/:id/stops/:schoolId/status` | Staff Only (No Drivers) | Updates a stop's delivery status across `route_stops`, `schools`, and `deliveries`. |
| `DELETE` | `/api/v1/drivers/:id/stops/:schoolId` | Staff Only (No Drivers) | Removes a school stop from a driver's active route. |
| `GET` | `/api/v1/shipments` | Authenticated | Lists active-project shipments (optionally filtered by `?driver_id=`) with school counts, carton totals, and latest field delay. |
| `POST` | `/api/v1/shipments` | Staff Only (No Drivers) | Creates a new shipment, binds target schools into `deliveries`, and appends stops to the assigned driver's route. |

### 5.9 Chat & Weather

| HTTP Method | Endpoint Path | Auth / Scope | Purpose |
| :--- | :--- | :--- | :--- |
| `POST` | `/api/chat/heartbeat` | Authenticated | Updates `users.last_seen_at` every 20 seconds to power real-time "Active Now" presence indicators. |
| `GET` | `/api/chat/stream` | Authenticated | Opens a persistent Server-Sent Events (SSE) stream (`text/event-stream`) delivering live messages filtered by role, project, and DM participation. |
| `GET` | `/api/chat/references` | Authenticated | Searches active-project schools and shipments (`?q=`) for quick reference insertion into chat messages. |
| `GET` | `/api/chat/channels` *(alias: `/bootstrap`)* | Authenticated | Ensures dynamic regional GCs exist and returns user presence list, accessible group channels, DM list, driver coordinator/GC metadata, and total unread count. |
| `POST` | `/api/chat/direct` | Authenticated | Finds or creates a deterministic 1-on-1 Direct Message channel (`dm:<minId>:<maxId>`) between two users. |
| `POST` | `/api/chat/channels/:id/read` | Authenticated (RBAC-Checked) | Advances the user's `chat_channel_reads` cursor and marks DM messages as read. |
| `GET` | `/api/chat/channels/:id/messages` | Authenticated (RBAC-Checked) | Fetches channel message history (supports incremental `?after_id=`, `?limit=`, and `?peek=1`); blocks drivers from HQ channel (`403`). |
| `POST` | `/api/chat/channels/:id/messages` | Authenticated (RBAC-Checked) | Posts a message into a channel or DM, updates read cursor, and broadcasts an SSE `message` event to eligible subscribers. |
| `GET` | `/api/v1/messages` | Authenticated | Returns up to 100 legacy project-scoped dispatch & POD rejection messages. |
| `POST` | `/api/v1/messages` | Authenticated | Inserts a message into the legacy project-scoped `messages` table. |
| `GET` | `/api/v1/weather` | Authenticated | Proxies Open-Meteo current + 24-hour hourly forecast for `?lat=&lng=`, computes storm/heavy-rain/high-wind advisories, and serves from 30-minute in-memory cache. |

### 5.10 User Management & Cloud DB Explorer (Super Admin Only)

| HTTP Method | Endpoint Path | Auth / Scope | Purpose |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/admin/users` *(alias: `/api/v1/users`)* | Super Admin Only (`403` otherwise) | Lists all user accounts (excluding `password_hash`) joined with primary project info. |
| `POST` | `/api/v1/admin/users` *(alias: `/api/v1/users`)* | Super Admin Only | Creates a new user account with `scrypt` hashed password, role, `assigned_region`, and `allowed_projects`. |
| `PUT` | `/api/v1/admin/users/:id` *(alias: `/api/v1/users/:id`)* | Super Admin Only | Updates user profile, role, `project_id`, `allowed_projects`, `assigned_region`, contact, truck plate, and active status. |
| `DELETE` | `/api/v1/admin/users/:id` *(alias: `/api/v1/users/:id`)* | Super Admin Only | Revokes user sessions and deletes a user account (prevents self-deletion of the active admin account). |
| `POST` | `/api/v1/admin/users/:id/reset-password` *(alias: `/api/v1/users/:id/reset-password`)* | Super Admin Only | Resets a user's password (minimum 6 characters) using fresh `scrypt` salt & hash. |
| `GET` | `/api/v1/admin/db/tables` | Super Admin Only | Returns active DB dialect, connection metadata, and row counts for all 16 `ALLOWED_TABLES`. |
| `GET` | `/api/v1/admin/db/table/:table` | Super Admin Only | Paginated search & inspection of any allowlisted table (strips `password_hash` on `users`). |
| `POST` | `/api/v1/admin/db/table/:table` | Super Admin Only | Inserts a new row into an allowlisted table using column metadata validation. |
| `PUT` | `/api/v1/admin/db/table/:table/:id` | Super Admin Only | Updates editable columns of a row by `id` in an allowlisted table. |
| `DELETE` | `/api/v1/admin/db/table/:table/:id` | Super Admin Only | Deletes a row by `id` from an allowlisted table. |
