# 🏗️ ARCHITECTURE — NOTTE Coffee ERP

> **Versi Dokumen:** 1.0.0  
> **Terakhir Diperbarui:** 14 Oktober 2026  
> **Versi Aplikasi:** 2.1.0  

Dokumen ini menjelaskan arsitektur lengkap proyek NOTTE Coffee secara komprehensif. Ditujukan agar **manusia** (developer, stakeholder, contributor baru) maupun **AI agent** (code assistant, automated reviewer) dapat langsung memahami *apa proyek ini, bagaimana cara kerjanya, dan di mana letak setiap komponen*.

---

## Daftar Isi

1. [Ringkasan Proyek](#1-ringkasan-proyek)
2. [Tech Stack](#2-tech-stack)
3. [Struktur Direktori](#3-struktur-direktori)
4. [Arsitektur Aplikasi](#4-arsitektur-aplikasi)
5. [Skema Database (ERD)](#5-skema-database-erd)
6. [Sistem Autentikasi & Otorisasi](#6-sistem-autentikasi--otorisasi)
7. [Routing & URL Map](#7-routing--url-map)
8. [Modul Bisnis](#8-modul-bisnis)
9. [Data Flow & Business Logic](#9-data-flow--business-logic)
10. [Frontend Architecture](#10-frontend-architecture)
11. [Build, Dev & Deployment](#11-build-dev--deployment)
12. [Konvensi & Design Principles](#12-konvensi--design-principles)
13. [Known Limitations & Future Roadmap](#13-known-limitations--future-roadmap)

---

## 1. Ringkasan Proyek

| Aspek | Detail |
|---|---|
| **Nama** | NOTTE Coffee ERP |
| **Tipe** | Monolithic Web Application (Full-Stack) |
| **Tujuan** | Sistem ERP (Enterprise Resource Planning) terintegrasi untuk kedai kopi NOTTE Coffee, yang menggabungkan **e-commerce publik** (toko online pelanggan), **POS kasir toko** (Point of Sale), **manajemen inventaris & resep**, **keuangan (P&L)**, dan **CRM** dalam satu platform. |
| **Target Pengguna** | 3 peran: **Admin** (pemilik/manajer), **Cashier** (kasir toko), **Customer** (pelanggan online) |
| **Lokasi Bisnis** | Kedai kopi NOTTE Coffee, Jatimurni, Bekasi (koordinat: `-6.31971, 106.92484`) |
| **Status** | Produksi lokal (Laragon) — versi `2.1.0` |

### Fitur Utama

- **E-Commerce Pelanggan** — Katalog menu, keranjang, kustomisasi pesanan (ice/sugar level), checkout QRIS, tracking pesanan real-time.
- **POS Kasir Toko** — Kasir walk-in dengan dukungan multi-channel (POS, ShopeeFood, GoFood, GrabFood), Kitchen Display System (KDS), closing shift kasir.
- **Mode Offline POS** — Penyimpanan pesanan ke IndexedDB saat internet mati, auto-sync saat koneksi pulih.
- **Inventaris & Resep (BOM)** — Manajemen bahan baku, resep per menu (Bill of Materials), kalkulasi HPP otomatis, weighted average cost saat restock.
- **Keuangan & P&L** — Arus kas (inflow/outflow), kalkulasi laba kotor, biaya operasional, laba bersih, grafik interaktif Chart.js.
- **CRM** — Daftar pelanggan, histori pesanan, lifetime value (LTV).
- **Deteksi Radius Pengiriman** — GPS browser + Leaflet.js, batasan radius 3 KM gratis ongkir.
- **Anti-Tumbang (Throttle Dapur)** — Pembatasan antrean dapur max `N` pesanan bersamaan (konfigurasi via `.env`).

---

## 2. Tech Stack

### Backend

| Teknologi | Versi | Fungsi |
|---|---|---|
| **PHP** | `^8.2` | Bahasa server-side utama |
| **Laravel** | `12.x` | Framework MVC full-stack |
| **SQLite** | — | Database utama (file-based, `database/database.sqlite`) |
| **Doctrine DBAL** | `^4.4` | Abstraksi database untuk migrasi alter-column |
| **Eloquent ORM** | (built-in Laravel) | Object-Relational Mapping |
| **Blade** | (built-in Laravel) | Template engine server-side |

### Frontend

| Teknologi | Versi | Fungsi |
|---|---|---|
| **Tailwind CSS** | `4.x` | Utility-first CSS framework |
| **Vite** | `7.x` | Build tool & HMR dev server |
| **Alpine.js** | CDN | Reactive UI components ringan (tabs, modals, dropdowns) |
| **Chart.js** | CDN | Visualisasi grafik keuangan (line chart, doughnut chart) |
| **Leaflet.js** | CDN | Peta interaktif & deteksi radius pengiriman |
| **Axios** | `^1.11` | HTTP client untuk AJAX requests |
| **IndexedDB** | (Browser API) | Offline storage untuk POS mode offline |

### Dev Tools

| Tool | Fungsi |
|---|---|
| **Laragon** | Local development server (Windows) |
| **Composer** | PHP dependency manager |
| **NPM** | Node.js dependency manager |
| **Laravel Pail** | Real-time log tail di terminal |
| **Laravel Pint** | PHP code style fixer |
| **PHPUnit** | Testing framework |
| **Concurrently** | Menjalankan multiple processes (server + queue + logs + vite) |

---

## 3. Struktur Direktori

```
notte-coffee/
├── app/
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Admin/                    # Controller panel ERP admin
│   │   │   │   ├── AdminController.php   # Dashboard utama + analitik P&L
│   │   │   │   ├── CashFlowController.php # Arus kas & laporan keuangan
│   │   │   │   ├── CrmController.php     # Customer Relationship Management
│   │   │   │   ├── MaterialController.php # CRUD bahan baku + weighted avg cost
│   │   │   │   ├── MenuController.php    # CRUD menu + resep BOM + upload foto
│   │   │   │   ├── OrderController.php   # Manajemen pesanan online + stok
│   │   │   │   └── PosController.php     # Kasir POS + KDS + Shift Closing + Offline Sync
│   │   │   ├── AuthController.php        # Login/register (dual-guard web + admin)
│   │   │   ├── Controller.php            # Base controller
│   │   │   ├── CustomerController.php    # E-commerce: katalog, checkout, tracking
│   │   │   └── PageController.php        # Halaman statis (about, faq, terms)
│   │   └── Middleware/
│   │       └── RoleMiddleware.php        # Cek role (admin, cashier) per request
│   ├── Models/
│   │   ├── CashFlow.php                  # Model arus kas (income/expense)
│   │   ├── CashierClosing.php            # Model closing shift kasir
│   │   ├── Ingredient.php                # Model bahan baku (alias untuk Recipe FK)
│   │   ├── Material.php                  # Model bahan baku utama (stok, harga)
│   │   ├── Menu.php                      # Model menu + computed HPP attribute
│   │   ├── Order.php                     # Model pesanan utama
│   │   ├── OrderItem.php                 # Model detail item pesanan
│   │   ├── Recipe.php                    # Model resep / BOM (menu ↔ bahan baku)
│   │   └── User.php                      # Model user multi-role
│   ├── Providers/                        # Service providers Laravel
│   └── Traits/
│       └── FilterableByDate.php          # Trait filter tanggal multi-granulitas
├── bootstrap/                            # Laravel bootstrap files
├── config/
│   ├── app.php                           # Config app (timezone: Asia/Jakarta)
│   ├── auth.php                          # Dual-guard: web + admin
│   ├── notte.php                         # Config custom: max_kitchen_queue
│   └── ...                               # Config standar Laravel lainnya
├── database/
│   ├── database.sqlite                   # File database SQLite utama
│   ├── factories/                        # Model factories (testing)
│   ├── migrations/                       # 10 file migrasi skema database
│   └── seeders/
│       ├── DatabaseSeeder.php            # Entry point seeder
│       ├── AdminUserSeeder.php           # Seed akun admin default
│       ├── MasterDataERPSeeder.php       # Seed data master ERP lengkap
│       ├── NotteSeeder.php               # Seed data transaksi sample
│       └── OfficialMenuSeeder.php        # Seed katalog menu resmi NOTTE
├── public/
│   ├── images/                           # Asset gambar statis (logo, dll)
│   ├── js/
│   │   └── pos-offline-sync.js           # Engine IndexedDB + offline queue POS
│   ├── uploads/
│   │   └── payment_proofs/               # Legacy: bukti bayar (sebelum migrasi ke storage privat)
│   └── storage -> storage/app/public     # Symlink Laravel storage
├── resources/
│   ├── css/
│   │   └── app.css                       # Entry point Tailwind CSS
│   ├── js/
│   │   └── app.js                        # Entry point JavaScript (Vite)
│   └── views/
│       ├── admin/
│       │   ├── dashboard.blade.php       # Dashboard ERP utama
│       │   ├── cash_flows/               # Views laporan keuangan
│       │   ├── materials/                # Views CRUD bahan baku
│       │   ├── menus/                    # Views CRUD menu & resep
│       │   ├── orders/                   # Views manajemen pesanan
│       │   ├── partials/                 # Partial views (sidebar, dll)
│       │   └── pos/                      # Views POS kasir + KDS
│       ├── auth/
│       │   └── login.blade.php           # Halaman login admin/staff
│       ├── customer/
│       │   ├── account.blade.php         # Profil akun pelanggan
│       │   ├── auth.blade.php            # Login/register pelanggan
│       │   ├── menu.blade.php            # Katalog menu + keranjang + checkout
│       │   ├── store.blade.php           # Landing toko / e-commerce
│       │   └── track.blade.php           # Tracking pesanan + upload bukti bayar
│       ├── layouts/
│       │   ├── admin.blade.php           # Layout master admin ERP
│       │   └── app.blade.php             # Layout master customer
│       ├── pages/
│       │   ├── about.blade.php           # Halaman tentang kami
│       │   ├── faq.blade.php             # Halaman FAQ
│       │   └── terms.blade.php           # Halaman syarat & ketentuan
│       ├── landing.blade.php             # Landing page utama (homepage)
│       └── welcome.blade.php             # Default Laravel welcome (unused)
├── routes/
│   ├── web.php                           # Seluruh definisi route HTTP
│   └── console.php                       # Artisan console commands
├── storage/                              # Laravel storage (logs, cache, uploads)
├── tests/                                # PHPUnit test suites
├── .env                                  # Environment variables (local)
├── .env.example                          # Template environment
├── .cursorrules                          # UI design guardrails untuk AI
├── composer.json                         # PHP dependencies + custom scripts
├── package.json                          # NPM dependencies
├── vite.config.js                        # Vite build configuration
└── CHANGELOG.md                          # Riwayat versi & perubahan
```

---

## 4. Arsitektur Aplikasi

### 4.1 Pola Arsitektur

Aplikasi ini menggunakan pola **MVC (Model–View–Controller)** standar Laravel dengan tambahan **Traits** untuk logic reusable.

```
┌──────────────────────────────────────────────────────────────────┐
│                        BROWSER CLIENT                            │
│  ┌─────────────┐  ┌──────────────┐  ┌────────────────────────┐  │
│  │ Customer UI  │  │  Admin ERP   │  │    POS Kasir + KDS     │  │
│  │ (Blade+TW)  │  │ (Blade+TW)   │  │  (Blade+Alpine+IdxDB) │  │
│  └──────┬──────┘  └──────┬───────┘  └───────────┬────────────┘  │
└─────────┼────────────────┼──────────────────────┼────────────────┘
          │                │                      │
          ▼                ▼                      ▼
┌──────────────────────────────────────────────────────────────────┐
│                      LARAVEL APPLICATION                         │
│                                                                  │
│  ┌─────────────────────────────────────────────────────────────┐ │
│  │                      ROUTING (web.php)                      │ │
│  │  Public │ Auth (guest) │ Customer (auth:web) │ Admin (auth) │ │
│  └────────────────────────┬────────────────────────────────────┘ │
│                           │                                      │
│  ┌────────────────────────▼────────────────────────────────────┐ │
│  │                     MIDDLEWARE STACK                         │ │
│  │  guest:web │ guest:admin │ auth:web │ auth:admin │ role:*   │ │
│  └────────────────────────┬────────────────────────────────────┘ │
│                           │                                      │
│  ┌────────────────────────▼────────────────────────────────────┐ │
│  │                      CONTROLLERS                            │ │
│  │  ┌────────────────┐  ┌──────────────────────────────────┐   │ │
│  │  │ Public          │  │ Admin Namespace                   │   │ │
│  │  │ AuthController  │  │ AdminController (Dashboard/P&L)  │   │ │
│  │  │ CustomerCtrl    │  │ PosController (Kasir/KDS/Sync)   │   │ │
│  │  │ PageController  │  │ OrderController (Pesanan Web)    │   │ │
│  │  └────────────────┘  │ MaterialController (Bahan Baku)  │   │ │
│  │                      │ MenuController (Menu/Resep)      │   │ │
│  │                      │ CashFlowController (Keuangan)    │   │ │
│  │                      │ CrmController (CRM Pelanggan)    │   │ │
│  │                      └──────────────────────────────────┘   │ │
│  └─────────────────────────────┬───────────────────────────────┘ │
│                                │                                  │
│  ┌─────────────────────────────▼───────────────────────────────┐ │
│  │              TRAITS (Reusable Logic)                         │ │
│  │  FilterableByDate — filter tanggal multi-granulitas         │ │
│  └─────────────────────────────┬───────────────────────────────┘ │
│                                │                                  │
│  ┌─────────────────────────────▼───────────────────────────────┐ │
│  │              ELOQUENT MODELS + BUSINESS LOGIC                │ │
│  │  User │ Menu │ Material │ Recipe │ Order │ OrderItem         │ │
│  │  CashFlow │ CashierClosing │ Ingredient                     │ │
│  └─────────────────────────────┬───────────────────────────────┘ │
│                                │                                  │
│  ┌─────────────────────────────▼───────────────────────────────┐ │
│  │                    SQLite DATABASE                            │ │
│  │                 database/database.sqlite                     │ │
│  └─────────────────────────────────────────────────────────────┘ │
└──────────────────────────────────────────────────────────────────┘
```

### 4.2 Request Lifecycle

```
HTTP Request
  → web.php (Route matching)
    → Middleware stack (auth guard, role check)
      → Controller method
        → Model queries (Eloquent + DB transactions)
          → SQLite database
        ← Data collection
      ← Blade view rendering
    ← HTML Response
  → Browser renders page
```

---

## 5. Skema Database (ERD)

### 5.1 Entity Relationship Diagram

```mermaid
erDiagram
    users {
        int id PK
        string name
        string email UK
        string password
        enum role "admin | cashier | customer"
        string phone
        string address
        boolean has_claimed_welcome_discount
        timestamp created_at
    }

    materials {
        int id PK
        string name
        string unit "gram, ml, pcs"
        decimal unit_price "harga beli per unit"
        decimal stock_quantity "sisa stok saat ini"
        decimal min_stock_alert "batas minimal alert"
        timestamp created_at
    }

    menus {
        int id PK
        string name
        string category "Kopi, Non-Kopi, Snack"
        text description
        decimal selling_price
        string image
        boolean is_active
        timestamp created_at
    }

    ingredients {
        int id PK
        string name
        string unit
        decimal cost_per_unit
        decimal stock
        timestamp created_at
    }

    recipes {
        int id PK
        int menu_id FK
        int ingredient_id FK
        decimal quantity "takaran per 1 porsi"
        timestamp created_at
    }

    orders {
        int id PK
        int user_id FK "nullable"
        string invoice_number UK
        string customer_name
        string customer_phone
        text shipping_address
        enum order_type "delivery, pickup, dine_in, takeaway"
        enum payment_method "qris, transfer, cash"
        string payment_proof
        enum status "pending_payment, waiting_verification, processing, completed, cancelled"
        decimal total_amount
        decimal total_cogs
        decimal total_hpp
        decimal discount_amount
        decimal gross_profit
        string order_source "online, pos"
        timestamp created_at
    }

    order_items {
        int id PK
        int order_id FK
        int menu_id FK
        int quantity
        decimal price_at_purchase "snapshot harga jual"
        decimal cogs_at_purchase "snapshot HPP per unit"
        string note "kustomisasi: ice/sugar level"
        timestamp created_at
    }

    cash_flows {
        int id PK
        enum type "income/inflow, expense/outflow"
        string category "POS Sales, Penjualan, Selisih Kas, dll"
        decimal amount
        text description
        timestamp created_at
    }

    cashier_closings {
        int id PK
        int user_id FK
        datetime closing_time
        decimal opening_cash
        decimal system_cash_sales
        decimal system_qris_sales
        decimal physical_cash_count
        decimal cash_difference
        text notes
        timestamp created_at
    }

    sessions {
        string id PK
        int user_id FK "nullable"
        string ip_address
        text user_agent
        longtext payload
        int last_activity
    }

    users ||--o{ orders : "places"
    users ||--o{ cashier_closings : "closes shift"
    menus ||--o{ recipes : "has recipe"
    ingredients ||--o{ recipes : "used in"
    menus ||--o{ order_items : "ordered as"
    orders ||--o{ order_items : "contains"
    users ||--o{ sessions : "owns"
```

### 5.2 Catatan Penting tentang Skema

- **Dual Material System**: Ada dua tabel (`materials` dan `ingredients`) yang mewakili bahan baku. Tabel `ingredients` adalah refaktor dari `materials` yang dipakai oleh `recipes` via foreign key `ingredient_id`. Model `Recipe` punya **dua alias relasi** (`material()` dan `ingredient()`) yang keduanya merujuk ke `Material` model via kolom `ingredient_id`.
- **Snapshot Pricing**: Harga jual (`price_at_purchase`) dan HPP (`cogs_at_purchase`) di-*snapshot* ke `order_items` saat transaksi dibuat, sehingga perubahan harga menu/bahan baku di masa depan tidak mengubah data historis.
- **Invoice Prefix Convention**:
  - `INV-ONLINE-{timestamp}` — Pesanan dari e-commerce web pelanggan
  - `NOTTE-POS-{datetime}-{rand}` — Pesanan dari kasir POS toko
  - `OFFLINE-POS-{datetime}-{rand}` — Pesanan offline (sebelum sync)
  - `NOTTE-SYNC-{datetime}-{rand}` — Fallback jika invoice offline duplikat

---

## 6. Sistem Autentikasi & Otorisasi

### 6.1 Dual-Guard Architecture

Aplikasi menggunakan **dua authentication guard** yang terisolasi total:

```
┌─────────────────────────────────────────────────┐
│              Laravel Auth Guards                 │
│                                                  │
│  ┌───────────────────┐  ┌─────────────────────┐ │
│  │   Guard: "web"    │  │   Guard: "admin"    │ │
│  │   (Pelanggan)     │  │   (Staff ERP)       │ │
│  │                   │  │                     │ │
│  │  Role: customer   │  │  Role: admin        │ │
│  │                   │  │  Role: cashier      │ │
│  │  Routes:          │  │                     │ │
│  │  /login           │  │  Routes:            │ │
│  │  /account/*       │  │  /admin/login       │ │
│  │  /checkout        │  │  /admin/*           │ │
│  └───────────────────┘  └─────────────────────┘ │
│                                                  │
│  Provider: users (Eloquent → User::class)        │
│  Session:  database driver                       │
└─────────────────────────────────────────────────┘
```

### 6.2 Role & Permission Matrix

| Fitur | Customer | Cashier | Admin |
|---|:---:|:---:|:---:|
| Lihat katalog menu | ✅ | ✅ | ✅ |
| Checkout pesanan online | ✅ | ❌ | ❌ |
| Tracking pesanan | ✅ | ❌ | ❌ |
| Upload bukti bayar | ✅ | ❌ | ❌ |
| Kelola akun pribadi | ✅ | ❌ | ❌ |
| Akses POS kasir | ❌ | ✅ | ✅ |
| Lihat KDS (Kitchen Display) | ❌ | ✅ | ✅ |
| Closing shift kasir | ❌ | ✅ | ✅ |
| Dashboard analitik ERP | ❌ | ✅ | ✅ |
| CRUD bahan baku | ❌ | ✅ | ✅ |
| CRUD menu & resep | ❌ | ✅ | ✅ |
| Kelola pesanan online | ❌ | ✅ | ✅ |
| Arus kas & keuangan | ❌ | ✅ | ✅ |
| CRM pelanggan | ❌ | ✅ | ✅ |

### 6.3 Middleware Stack

```php
// Middleware terdaftar:
'auth'  → Laravel built-in (guards: web, admin)
'guest' → Laravel built-in (guards: web, admin)  
'role'  → App\Http\Middleware\RoleMiddleware  // Cek role: admin, cashier
```

Alur proteksi admin routes:

```
Request → auth:admin → role:admin,cashier → Controller
           │              │
           │              └─ Cek user->role in ['admin','cashier']
           └─ Cek session guard 'admin' sudah login
```

---

## 7. Routing & URL Map

### 7.1 Public Routes (Tanpa Login)

| Method | URI | Controller | Fungsi |
|---|---|---|---|
| `GET` | `/` | `CustomerController@index` | Landing page + preview menu |
| `GET` | `/menu` | `CustomerController@menu` | Katalog menu lengkap + keranjang |
| `POST` | `/checkout` | `CustomerController@checkout` | Proses checkout pesanan |
| `GET` | `/order/{invoice}` | `CustomerController@trackOrder` | Tracking status pesanan |
| `POST` | `/order/{invoice}/upload-proof` | `CustomerController@uploadProof` | Upload bukti pembayaran |
| `GET` | `/about` | `PageController@about` | Halaman tentang kami |
| `GET` | `/faq` | `PageController@faq` | Halaman FAQ |
| `GET` | `/terms` | `PageController@terms` | Halaman syarat & ketentuan |

### 7.2 Auth Routes (Guest Only)

| Method | URI | Controller | Fungsi |
|---|---|---|---|
| `GET` | `/login` | `AuthController@showCustomerLogin` | Form login/register pelanggan |
| `POST` | `/customer/login` | `AuthController@customerLogin` | Proses login pelanggan |
| `POST` | `/customer/register` | `AuthController@customerRegister` | Proses registrasi pelanggan |
| `GET` | `/admin/login` | `AuthController@showLogin` | Form login staff ERP |
| `POST` | `/admin/login` | `AuthController@login` | Proses login staff |
| `POST` | `/logout` | `AuthController@logout` | Logout (semua guard) |

### 7.3 Customer Protected Routes (`auth:web`)

| Method | URI | Controller | Fungsi |
|---|---|---|---|
| `GET` | `/account` | `CustomerController@account` | Profil akun + histori pesanan |
| `POST` | `/account/update` | `CustomerController@updateAccount` | Update data profil |

### 7.4 Admin Protected Routes (`auth:admin` + `role:admin,cashier`)

| Method | URI | Controller | Fungsi |
|---|---|---|---|
| `GET` | `/admin/dashboard` | `AdminController@index` | Dashboard ERP + P&L analytics |
| `GET/POST/...` | `/admin/materials/*` | `MaterialController` | CRUD bahan baku (resource) |
| `GET/POST/...` | `/admin/menus/*` | `MenuController` | CRUD menu & resep (resource) |
| `GET` | `/admin/pos` | `PosController@index` | Layar kasir POS |
| `POST` | `/admin/pos` | `PosController@store` | Proses transaksi POS |
| `GET` | `/admin/pos/active-queue` | `PosController@activeQueue` | API: antrean dapur aktif (JSON) |
| `POST` | `/admin/pos/mark-completed/{id}` | `PosController@markCompleted` | API: tandai pesanan selesai |
| `GET` | `/admin/pos/shift-summary` | `PosController@getShiftSummary` | API: ringkasan shift kasir (JSON) |
| `POST` | `/admin/pos/close-shift` | `PosController@closeShift` | API: closing shift kasir |
| `POST` | `/admin/pos/sync-offline` | `PosController@syncOffline` | API: batch sync pesanan offline |
| `GET` | `/admin/orders` | `OrderController@index` | Daftar pesanan online |
| `GET` | `/admin/orders/{order}` | `OrderController@show` | Detail pesanan |
| `GET` | `/admin/orders/{order}/payment-proof` | `OrderController@servePaymentProof` | Serve bukti bayar (private) |
| `PATCH` | `/admin/orders/{order}/status` | `OrderController@updateStatus` | Ubah status pesanan |
| `GET` | `/admin/cash-flows` | `CashFlowController@index` | Laporan arus kas + P&L |
| `POST` | `/admin/cash-flows` | `CashFlowController@store` | Catat transaksi kas manual |
| `GET` | `/admin/customers` | `CrmController@index` | Daftar pelanggan + LTV |
| `GET` | `/admin/customers/{customer}` | `CrmController@show` | Detail pelanggan + histori |

---

## 8. Modul Bisnis

### 8.1 Modul Inventaris & Resep (BOM)

**File terkait:**
- `MaterialController.php` — CRUD bahan baku
- `MenuController.php` — CRUD menu + resep
- `Material.php`, `Menu.php`, `Recipe.php`, `Ingredient.php` — Models

**Konsep Utama:**

```
Menu (Butterscotch Sea Salt)
  └── Recipe (Bill of Materials)
        ├── Ingredient: Espresso Shot   → 18g per porsi
        ├── Ingredient: Susu UHT        → 200ml per porsi
        ├── Ingredient: Butterscotch     → 30ml per porsi
        └── Ingredient: Sea Salt Cream  → 20ml per porsi
                                           ──────────────
                                  Total HPP = Σ(qty × unit_price)
```

**Weighted Average Cost (Restock):**

Saat bahan baku di-restock dengan harga baru, unit price dihitung ulang menggunakan rumus Moving Average Cost:

```
New Unit Price = (Old Qty × Old Price) + (Added Qty × New Price)
                 ─────────────────────────────────────────────────
                              Old Qty + Added Qty
```

**Computed HPP (`Menu::getCalculatedHppAttribute`):**

```php
// Kalkulasi HPP otomatis dari resep
foreach ($this->recipes as $recipe) {
    $totalHpp += ($recipe->quantity * $recipe->material->unit_price);
}
// Fallback 40% dari harga jual jika tidak ada resep
return $totalHpp > 0 ? $totalHpp : ($this->selling_price * 0.4);
```

### 8.2 Modul POS Kasir

**File terkait:**
- `PosController.php` — Semua logika kasir
- `pos-offline-sync.js` — Engine IndexedDB browser
- `admin/pos/index.blade.php` — UI kasir + KDS

**Alur Transaksi POS:**

```
Kasir → Pilih menu → Isi nama pelanggan → Pilih metode bayar
  │
  ▼
[DB::beginTransaction()]
  ├── 1. Cek kitchen throttle (active < MAX_KITCHEN_QUEUE)
  ├── 2. Loop setiap item:
  │     ├── lockForUpdate() pada menu
  │     ├── Hitung unit COGS dari resep
  │     ├── lockForUpdate() pada material
  │     ├── Cek stok cukup → throw Exception jika kurang
  │     └── Decrement stock_quantity material
  ├── 3. Create Order (status: processing)
  ├── 4. Create OrderItems
  ├── 5. Create CashFlow (inflow: POS Sales)
  └── 6. DB::commit()
```

**Kitchen Display System (KDS):**

```
POS UI ──[AJAX GET /pos/active-queue setiap 5 detik]──→ Server
                                                          │
                                                          ▼
                                          Query: Order WHERE status=processing
                                          ORDER BY created_at ASC
                                                          │
                                                          ▼
                                               JSON response → render cards
```

**Shift Closing & Reconciliation:**

```
Kasir → Isi modal closing:
  ├── Kas Awal (opening_cash)
  └── Uang Fisik (physical_cash_count)
        │
        ▼
Server:
  ├── Hitung system_cash_sales dari POS orders sejak last closing
  ├── expected_total = opening_cash + system_cash_sales
  ├── difference = physical_cash_count - expected_total
  ├── Simpan ke cashier_closings
  └── Jika difference ≠ 0 → Auto-journal ke cash_flows:
        ├── difference < 0 → outflow (Tekor Kas)
        └── difference > 0 → inflow (Surplus Kas)
```

**Offline POS Sync Engine (`pos-offline-sync.js`):**

```
Browser (Internet Mati)
  │
  ├── NottePosDB (IndexedDB)
  │     ├── Store: menu_cache (katalog menu offline)
  │     └── Store: offline_orders (antrean pesanan)
  │
  ├── Transaksi → Generate OFFLINE-POS-{timestamp} invoice
  │                Simpan ke IndexedDB offline_orders
  │
  └── [Internet Pulih]
        │
        ▼
      POST /admin/pos/sync-offline
        ├── Batch process tiap order dalam DB::beginTransaction()
        ├── lockForUpdate() material
        ├── Decrement stok, hitung HPP
        ├── Create Order (status: completed)
        └── Create CashFlow (inflow)
```

### 8.3 Modul E-Commerce Pelanggan

**File terkait:**
- `CustomerController.php` — Checkout, tracking, akun
- `customer/menu.blade.php` — Katalog + keranjang (Alpine.js)
- `customer/track.blade.php` — Tracking + upload bukti bayar

**Alur Pesanan Online:**

```
Pelanggan                          Server                         Admin
    │                                │                               │
    ├─ Pilih menu & kustomisasi ─────┤                               │
    ├─ Checkout ─────────────────────┤                               │
    │                          ┌─────┴─────┐                         │
    │                          │ Cek queue  │                         │
    │                          │ Hitung HPP │                         │
    │                          │ Create     │                         │
    │                          │ Order      │                         │
    │                          │ (pending_  │                         │
    │                          │ payment)   │                         │
    │                          └─────┬─────┘                         │
    │◄── Redirect ke track page ─────┤                               │
    │                                │                               │
    ├─ Upload bukti QRIS ────────────┤                               │
    │                          ┌─────┴─────┐                         │
    │                          │ Status →   │                         │
    │                          │ waiting_   │                         │
    │                          │ verification│                        │
    │                          └─────┬─────┘                         │
    │                                │──── Notif di admin panel ────→│
    │                                │                               │
    │                                │◄── Approve (potong stok) ─────┤
    │                          ┌─────┴─────┐                         │
    │                          │ Status →   │                         │
    │                          │ processing │                         │
    │                          │ (stok      │                         │
    │                          │ terpotong) │                         │
    │                          └─────┬─────┘                         │
    │                                │                               │
    │◄── AJAX polling 5 detik ───────┤                               │
    │     deteksi status berubah     │                               │
    │                                │◄── Mark completed ────────────┤
    │                          ┌─────┴─────┐                         │
    │                          │ Status →   │                         │
    │                          │ completed  │                         │
    │                          │ + CashFlow │                         │
    │                          │ (inflow)   │                         │
    │                          └─────┬─────┘                         │
    │◄── Layar hijau + getar/chime ──┤                               │
    │     Web Audio API (A5→C6→E6)   │                               │
```

**Diskon Pengguna Baru:**

```php
// 50% diskon pada pesanan pertama, hanya untuk customer terdaftar
if ($isCustomer && !$user->has_claimed_welcome_discount) {
    $discountAmount = $totalAmount * 0.5;
    $totalAmount -= $discountAmount;
    User::where('id', $user->id)->update(['has_claimed_welcome_discount' => true]);
}
```

**Deteksi Radius Pengiriman (Leaflet.js):**

```
Titik Toko: Lat -6.31971, Lng 106.92484
  │
  ├── Jarak ≤ 3 KM → Ongkir Rp0, tombol checkout aktif
  └── Jarak > 3 KM → Tombol checkout terkunci
                       └── Redirect ke ShopeeFood (mobile)
                       └── Modal pop-up ShopeeFood (desktop)
```

### 8.4 Modul Keuangan & P&L

**File terkait:**
- `AdminController.php` — Dashboard P&L
- `CashFlowController.php` — Laporan keuangan
- `FilterableByDate.php` — Trait filter tanggal

**Formula Keuangan:**

```
Gross Revenue  = SUM(orders.total_amount) WHERE status IN (completed, processing)
Total HPP      = SUM(CASE WHEN total_hpp > 0 THEN total_hpp ELSE total_cogs END)
Gross Profit   = Gross Revenue − Total HPP
Opex           = SUM(cash_flows.amount) WHERE type IN (expense, outflow)
                   AND category NOT IN ('Material Restock', 'Belanja Bahan Baku')
Net Profit     = Gross Profit − Opex
```

**Filter Tanggal Multi-Granulitas:**

| Range | Granulitas Chart X-Axis |
|---|---|
| `today` | Per jam (00:00 – 23:00) |
| `this_week` | Per hari (Senin – Minggu) |
| `this_month` | Per tanggal (1 – 28/29/30/31) |
| `this_year` | Per bulan (Jan – Des) |
| `custom` | Per hari (jika ≤ 31 hari) atau per bulan |
| `all_time` | 6 bulan terakhir per bulan |

**Omnichannel Split:**

Data penjualan di-breakdown berdasarkan `order_source`:
- `online` — Pesanan e-commerce web
- `pos` — Pesanan POS kasir (termasuk ShopeeFood, GoFood, GrabFood)

### 8.5 Modul CRM

**File terkait:**
- `CrmController.php` — Daftar & detail pelanggan

**Fitur:**
- Daftar semua user role `customer` dengan:
  - Total pesanan (`orders_count`)
  - Total belanja / LTV (`total_spent` = `SUM(orders.total_amount)`)
- Urutan: berdasarkan LTV terbesar (high-value customers di atas)
- Detail: histori semua pesanan pelanggan

---

## 9. Data Flow & Business Logic

### 9.1 Concurrency & Data Integrity

Aplikasi menggunakan **Pessimistic Locking** untuk mencegah race condition pada stok bahan baku:

```php
// Kunci baris material saat transaksi
$lockedMaterial = Material::lockForUpdate()->find($material->id);
if ($lockedMaterial->stock_quantity < $totalRequired) {
    throw new Exception("Stok tidak mencukupi");
}
$lockedMaterial->decrement('stock_quantity', $totalRequired);
```

Semua transaksi kritis dibungkus `DB::beginTransaction()` / `DB::commit()` / `DB::rollBack()`.

### 9.2 Status Machine (Order Lifecycle)

```
                     ┌──────────────┐
                     │   (created)  │
                     └──────┬───────┘
                            │
              ┌─────────────┼─────────────┐
              ▼             ▼             ▼
     ┌────────────┐  ┌──────────┐  ┌────────────┐
     │  pending_   │  │processing│  │  processing│
     │  payment    │  │ (POS)    │  │  (Offline  │
     │  (Online)   │  │          │  │   Sync→    │
     └──────┬──────┘  └────┬─────┘  │  completed)│
            │              │        └────────────┘
            ▼              │
     ┌──────────────┐      │
     │  waiting_    │      │
     │  verification│      │
     └──────┬───────┘      │
            │              │
            ▼              ▼
     ┌──────────────┐  ┌──────────┐
     │  processing  │  │completed │
     │  (stok cut)  │  │          │
     └──────┬───────┘  └──────────┘
            │              ▲
            └──────────────┘
                            
     * Setiap status bisa → cancelled (stok di-restock otomatis)
```

### 9.3 Auto-Journal Arus Kas

Pencatatan otomatis ke `cash_flows` terjadi di beberapa titik:

| Trigger | Type | Category | Controller |
|---|---|---|---|
| Transaksi POS selesai | `inflow` | POS Sales | `PosController@store` |
| Pesanan online completed | `inflow` | Penjualan | `OrderController@updateStatus` |
| Pesanan online cancelled (refund) | `outflow` | Refund | `OrderController@updateStatus` |
| Selisih kas shift closing (tekor) | `outflow` | Selisih Kas Kasir | `PosController@closeShift` |
| Selisih kas shift closing (surplus) | `inflow` | Selisih Kas Kasir | `PosController@closeShift` |
| Offline POS sync | `inflow` | POS Sales | `PosController@syncOffline` |
| Input manual admin | varies | varies | `CashFlowController@store` |

### 9.4 Kitchen Throttle (Anti-Tumbang)

```php
$maxQueue = config('notte.max_kitchen_queue', 5);  // dari .env: MAX_KITCHEN_QUEUE
$activeOrders = Order::where('status', 'processing')->count();
if ($activeOrders >= $maxQueue) {
    // Tolak pesanan baru
}
```

Berlaku di **kedua jalur**: POS (`PosController@store`) dan Online (`CustomerController@checkout`).

---

## 10. Frontend Architecture

### 10.1 Layout Hierarchy

```
layouts/admin.blade.php          layouts/app.blade.php
  │                                │
  ├── Sidebar navigasi ERP         ├── Navbar customer
  ├── Top bar (user info)          ├── Content area
  └── @yield('content')            └── @yield('content')
        │                                │
        ├── dashboard.blade.php          ├── landing.blade.php
        ├── pos/index.blade.php          ├── customer/menu.blade.php
        ├── orders/index.blade.php       ├── customer/track.blade.php
        ├── materials/index.blade.php    ├── customer/account.blade.php
        ├── menus/index.blade.php        └── pages/*.blade.php
        └── cash_flows/index.blade.php
```

### 10.2 Client-Side Technologies per Page

| Page | Alpine.js | Chart.js | Leaflet.js | IndexedDB | AJAX Polling | Web Audio |
|---|:---:|:---:|:---:|:---:|:---:|:---:|
| Dashboard Admin | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| POS Kasir | ✅ | ❌ | ❌ | ✅ | ✅ (KDS 5s) | ❌ |
| Cash Flow Report | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| Customer Menu | ✅ | ❌ | ✅ | ❌ | ❌ | ❌ |
| Customer Track | ❌ | ❌ | ❌ | ❌ | ✅ (5s) | ✅ |
| Customer Auth | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ |

### 10.3 Asset Pipeline (Vite)

```
resources/css/app.css ─┐
                       ├──→ Vite ──→ public/build/assets/*.css
resources/js/app.js ───┘            public/build/assets/*.js
                                    public/build/manifest.json

Plugin: laravel-vite-plugin (HMR + auto-refresh)
Plugin: @tailwindcss/vite (Tailwind v4 integration)
```

File `public/js/pos-offline-sync.js` dimuat secara terpisah (bukan lewat Vite) karena butuh akses langsung di browser tanpa bundling.

### 10.4 UI Design Guardrails

Didefinisikan di `.cursorrules` untuk memastikan konsistensi visual:

```yaml
UI_DESIGN_GUARDRAILS:
  - NO_EMOJIS pada UI labels, headers, cards, badges
  - MAX_BORDER_RADIUS: rounded-md atau rounded (BAN rounded-2xl/3xl/full)
  - COLOR_PALETTE: Monochromatic / Slate / Zinc / Dark Utility
  - Accent: Max 1 warna (emerald atau indigo)
  - BAN: Multi-color pastel badges
  - TYPOGRAPHY: font-mono untuk metrics, font-sans untuk labels
  - ANIMATIONS: BAN animate-pulse pada static items
```

---

## 11. Build, Dev & Deployment

### 11.1 Prerequisites

- **PHP** ≥ 8.2
- **Composer** ≥ 2.x
- **Node.js** ≥ 18.x + NPM
- **SQLite** (built-in PHP)

### 11.2 Setup Awal (Fresh Install)

```bash
# 1. Clone repository
git clone <repo-url> notte-coffee
cd notte-coffee

# 2. Jalankan setup script (composer install + env + key + migrate + npm)
composer setup

# 3. Buat symlink storage
php artisan storage:link

# 4. Seed database dengan data awal
php artisan db:seed
```

Atau manual step-by-step:

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --force
npm install
npm run build
php artisan storage:link
php artisan db:seed
```

### 11.3 Development Workflow

```bash
# Jalankan semua service sekaligus (recommended):
composer dev

# Ini menjalankan 4 proses bersamaan via concurrently:
#   1. php artisan serve       → HTTP server (port 8000)
#   2. php artisan queue:listen → Queue worker
#   3. php artisan pail        → Real-time log viewer
#   4. npm run dev             → Vite HMR dev server
```

Atau jika menggunakan **Laragon**:

```
- Akses via http://notte-coffee.test (auto-configured)
- Hanya perlu jalankan: npm run dev (untuk Vite HMR)
```

### 11.4 Testing

```bash
# Jalankan semua test
composer test

# Ini menjalankan:
#   1. php artisan config:clear
#   2. php artisan test (PHPUnit)
```

### 11.5 Environment Variables Penting

| Variable | Default | Fungsi |
|---|---|---|
| `DB_CONNECTION` | `sqlite` | Database driver |
| `SESSION_DRIVER` | `database` | Session storage |
| `QUEUE_CONNECTION` | `database` | Queue backend |
| `CACHE_STORE` | `database` | Cache backend |
| `MAX_KITCHEN_QUEUE` | `5` | Batas antrean dapur |
| `APP_URL` | `http://localhost` | URL aplikasi (penting untuk cookie/CSRF) |
| `APP_TIMEZONE` | `Asia/Jakarta` | (di config/app.php) Zona waktu |

### 11.6 Database

- **Engine:** SQLite (file-based)
- **Location:** `database/database.sqlite`
- **Migrasi:** 10 file di `database/migrations/`
- **Seeder:**
  - `AdminUserSeeder` — Akun admin default
  - `OfficialMenuSeeder` — Katalog menu resmi NOTTE Coffee
  - `MasterDataERPSeeder` — Data master ERP (bahan baku, resep, dll)
  - `NotteSeeder` — Data transaksi sample untuk demo

---

## 12. Konvensi & Design Principles

### 12.1 Naming Conventions

| Elemen | Konvensi | Contoh |
|---|---|---|
| Controller | PascalCase + `Controller` suffix | `PosController`, `CashFlowController` |
| Model | PascalCase singular | `Order`, `OrderItem`, `CashierClosing` |
| Migration | `snake_case` dengan timestamp | `2026_09_21_095704_create_notte_full_schema` |
| View | `kebab-or-dot.blade.php` | `admin.dashboard`, `customer.menu` |
| Route name | `dot.notation` | `admin.dashboard`, `customer.order.track` |
| Table | `snake_case` plural | `orders`, `order_items`, `cash_flows` |

### 12.2 Prinsip Arsitektur

1. **Snapshot Pricing** — Harga dan HPP di-*freeze* saat transaksi dibuat (`price_at_purchase`, `cogs_at_purchase`). Perubahan harga di masa depan tidak mengubah data historis.

2. **Pessimistic Locking** — `lockForUpdate()` pada baris `materials` saat transaksi berjalan untuk mencegah overselling di bawah traffic concurrent.

3. **Transactional Integrity** — Semua operasi multi-tabel dibungkus `DB::beginTransaction()` dengan proper rollback.

4. **Separation of Concerns**:
   - POS dan Online adalah jalur terpisah dengan controller berbeda
   - Arus kas otomatis hanya untuk `order_source === 'online'` di `OrderController` (POS sudah dicatat di `PosController`)
   - Filter tanggal di-*extract* ke Trait reusable

5. **Graceful Degradation** — POS tetap berfungsi saat offline via IndexedDB + batch sync.

6. **Security Isolation** — Dual auth guard (`web` vs `admin`) dengan validasi role ketat di kedua sisi.

### 12.3 File Storage

```
storage/app/
  └── payment_proofs/       # Bukti bayar (private, served via authenticated route)

storage/app/public/
  └── menus/                # Foto produk menu (public via symlink)
```

Bukti pembayaran **tidak** disimpan di folder publik — hanya bisa diakses via route `orders/{order}/payment-proof` yang dilindungi middleware `auth:admin`.

---

## 13. Known Limitations & Future Roadmap

### 13.1 Keterbatasan Saat Ini

| Area | Limitasi |
|---|---|
| **Database** | SQLite (single-file) — tidak ideal untuk multi-server atau high concurrency production. Cocok untuk single-instance deployment. |
| **Real-time** | Menggunakan AJAX polling (5 detik) untuk KDS dan tracking, bukan WebSocket. Menambah beban request. |
| **Payment** | Pembayaran QRIS manual (upload bukti + verifikasi admin). Belum ada integrasi payment gateway otomatis. |
| **Notifikasi** | Belum ada push notification / email notification. Hanya in-app (Web Audio chime + Vibration API). |
| **Multi-outlet** | Arsitektur saat ini single-outlet. Belum ada konsep multi-branch / multi-tenant. |
| **API** | Belum ada RESTful API terpisah untuk integrasi pihak ketiga. Semua endpoint adalah web route. |
| **Testing** | Test coverage minimal. Framework PHPUnit sudah ter-setup tapi belum ada test cases signifikan. |
| **Image Optimization** | Foto menu belum di-compress/resize otomatis saat upload. |

### 13.2 Potensi Pengembangan

- Migrasi database ke MySQL/PostgreSQL untuk produksi
- Integrasi payment gateway (Midtrans, Xendit) untuk auto-verify QRIS
- WebSocket (Laravel Reverb/Pusher) untuk real-time KDS dan tracking
- REST API untuk integrasi mobile app atau third-party
- Multi-outlet support dengan tenant isolation
- Automated email notification (pesanan masuk, status berubah)
- Inventory forecasting berdasarkan data penjualan historis
- Loyalty program / point system untuk pelanggan

---

> **Dokumen ini di-generate dari analisis komprehensif seluruh source code proyek.** Untuk detail implementasi spesifik, rujuk langsung ke file yang disebutkan di setiap modul.
