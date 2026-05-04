---
title: "feat: Halaman Info Toko, Deskripsi Produk Web, dan Deskripsi Produk Flutter"
type: feat
status: completed
date: 2026-05-04
origin: docs/brainstorms/2026-05-04-contact-info-dan-product-description-requirements.md
---

# feat: Halaman Info Toko, Deskripsi Produk Web, dan Deskripsi Produk Flutter

## Summary

Plan ini menambahkan tiga fitur lintas dua aplikasi: (1) halaman `/info` baru di `warungku_web` yang menampilkan alamat toko dan tombol WhatsApp dari tabel `settings`, lengkap dengan tombol ke-4 di bottom nav; (2) eye-button pada kartu produk di web yang memunculkan Alpine.js modal berisi deskripsi dan gambar produk; (3) field deskripsi opsional pada form produk di `warungku_app` (ItemFormScreen dan PurchaseFlowScreen). Kolom `description` ditambahkan ke tabel `items` via Supabase MCP migration.

---

## Problem Frame

Pelanggan tidak punya cara mudah menemukan kontak toko, dan admin tidak bisa menyimpan deskripsi produk untuk ditampilkan ke pelanggan. (Lihat origin: `docs/brainstorms/2026-05-04-contact-info-dan-product-description-requirements.md`)

---

## Requirements

- R-C1. Halaman `/info` menampilkan nama toko, alamat toko, dan tombol WhatsApp yang membuka `wa.me/<whatsapp_number>`.
- R-C2. Halaman `/info` dapat diakses dari bottom nav (tombol ke-4).
- R-C3. Jika `store_address` belum diisi di settings, halaman tetap tampil tanpa crash — kolom alamat cukup disembunyikan atau ditampilkan placeholder.
- R-C4. Bottom nav tetap berfungsi di semua halaman yang sudah ada.
- R-D1. Kolom `description TEXT NULL` ditambahkan ke tabel `items` di Supabase.
- R-D2. Eye-button pada kartu produk hanya muncul jika `$item->description` tidak null/kosong.
- R-D3. Klik eye-button memunculkan modal yang menampilkan nama produk, gambar (jika ada), dan teks deskripsi.
- R-D4. Modal dapat ditutup via tombol silang, klik luar, atau tombol Escape.
- R-D5. Laravel `Item` model menyertakan `description` di `$fillable`.
- R-F1. Flutter `Item` model memiliki field `String? description`.
- R-F2. `ItemFormScreen` menampilkan textarea deskripsi opsional untuk tambah dan edit item.
- R-F3. `PurchaseFlowScreen` menampilkan field deskripsi pada Step 1 hanya ketika `_isNewItem == true`.
- R-F4. `createItem()` dan `updateItem()` di repository menerima dan mengirim `description` ke Supabase.

**Origin acceptance examples:** AE-1 (info page WhatsApp flow), AE-3 (eye button modal), AE-4 (Flutter description field persisted)

---

## Scope Boundaries

- Tampilan operating hours di halaman Info tidak diimplementasikan sekarang.
- Admin UI untuk mengisi `store_address` tidak dibuat — admin insert manual via Supabase Dashboard.
- Search/filter berdasarkan deskripsi produk tidak termasuk.
- Rich text / markdown pada deskripsi tidak termasuk.
- Unit test Flutter untuk notifier layer tidak ditambahkan — scope dibatasi pada model dan repository.

### Deferred to Follow-Up Work

- Halaman Info: tampilkan jam operasional dari `operating_hours_open/close` — iterasi berikutnya.
- Admin settings page untuk mengelola `store_address` via UI — terpisah di `warungku_app`.

---

## Context & Research

### Relevant Code and Patterns

- Bottom nav: `warungku_web/resources/views/layouts/app.blade.php` baris 159–187 — `grid-cols-3`, pola `request()->routeIs('name')` untuk active state.
- Alpine.js modal pattern: `warungku_web/resources/views/components/unit-picker-modal.blade.php` — `@open-unit-picker.window` event dispatch, `x-show`, `x-transition`, `@click.outside`, `@keydown.escape.window`.
- Product card component: `warungku_web/resources/views/components/product-card.blade.php` — `@props(['item'])`, image container, existing badge pattern.
- Setting model: `warungku_web/app/Models/Setting.php` — `static getValue(key, default)`, `static setValue(key, value)`, konstanta `KEY_WHATSAPP_NUMBER`, `KEY_WARUNG_NAME`.
- Laravel Item model: `warungku_web/app/Models/Item.php` — `$fillable` array di baris 18–29, `scopeActive`.
- Migrasi pattern: `warungku_web/database/migrations/2026_04_26_000001_ensure_item_units_rls_policies.php` — pakai `Schema::table` + `if (!Schema::hasColumn(...))` guard.
- Flutter Item model sentinel: `warungku_app/lib/features/inventory/data/models/item_model.dart` — `const Object _undefined = Object()` pattern di `copyWith`.
- Flutter repository: `warungku_app/lib/features/inventory/data/repositories/item_repository.dart` — `createItem()` baris 361, `updateItem()` baris 418; named params; `data` map dikirim ke Supabase.
- Flutter ItemFormScreen: `warungku_app/lib/features/inventory/presentation/screens/item_form_screen.dart` — `_prefillFormWithItemData()` baris 105, `_setupDirtyTracking()` baris 136, `dispose()` baris 185; call ke notifier `updateItem()` / `saveItem()`.
- Flutter PurchaseFlowScreen: `warungku_app/lib/features/inventory/presentation/screens/purchase_flow_screen.dart` — `_isNewItem` flag baris 35, form field Step 1 baris 407–430, `_submitPurchase()` baris 202.

### Institutional Learnings

- Tidak ada `docs/solutions/` yang relevan ditemukan di repo ini.

### External References

- Supabase MCP `apply_migration` digunakan untuk DDL — sesuai pola yang sudah ada di codebase.

---

## Key Technical Decisions

- **InfoController di `app/Http/Controllers/` (bukan subdirektori Shop/)**: halaman Info adalah standalone page, bukan bagian dari alur belanja; pemisahan ini konsisten dengan konvensi routing yang ada.
- **`store_address` tidak butuh migrasi DB**: settings adalah key-value store; admin cukup insert baris baru `('store_address', 'alamat...', now(), now())` via Supabase Dashboard setelah deploy.
- **Modal deskripsi sebagai Blade component baru** (`product-description-modal.blade.php`): mengikuti pola `unit-picker-modal` yang sudah ada — komponen terpisah, dispatch via Alpine.js custom event dari product card, sehingga tidak ada duplikasi modal markup di dalam loop produk.
- **Eye-button dispatch event membawa payload item**: event membawa `{id, name, description, imageUrl}` agar modal tidak perlu fetch ulang ke server.
- **Flutter description field opsional**: `String? description` nullable, kosong dikirim sebagai `null` ke Supabase (bukan string kosong) untuk konsistensi query.
- **Flutter notifier layer ikut diupdate**: `ItemFormScreen` memanggil notifier, bukan repo langsung — perlu penelusuran `itemFormNotifierProvider` untuk meneruskan `description` ke repo call.

---

## Open Questions

### Resolved During Planning

- **Eye-button hanya muncul kalau ada deskripsi?** Ya — dikonfirmasi user di sesi brainstorm: `@if($item->description)` guard.
- **`store_address` perlu migrasi?** Tidak — settings adalah key-value, cukup insert manual.
- **Deskripsi PurchaseFlow hanya untuk item baru?** Ya — `_isNewItem == true` saja.

### Deferred to Implementation

- **Apakah `itemFormNotifierProvider.notifier` punya `updateItem()` dan `saveItem()` dengan signature yang bisa menerima `description` langsung, atau perlu wrapper?** Perlu dicek saat implementasi unit U7/U8 — kemungkinan besar tinggal tambah param di notifier method dan teruskan ke repo.
- **Jumlah karakter max untuk deskripsi di Flutter field**: belum ditentukan di requirements — implementer bisa gunakan `maxLines: 4` dan biarkan DB menentukan batas (TEXT tidak ada limit).

---

## High-Level Technical Design

> *Ini mengilustrasikan pendekatan yang dimaksud dan merupakan panduan arah untuk review, bukan spesifikasi implementasi. Implementing agent harus memperlakukannya sebagai konteks, bukan kode yang harus direproduksi.*

**Alur Alpine.js description modal:**

```
product-card (eye button click)
  └─► $dispatch('open-description-modal', { id, name, description, imageUrl })
        │
        ▼
product-description-modal (x-data, @open-description-modal.window)
  ├─ set modalItem = event.detail
  └─ show modal (x-show, x-transition)
       ├─ gambar produk (jika imageUrl ada)
       ├─ nama produk
       └─ teks deskripsi
```

**Alur Settings → Info Page:**

```
Setting::getValue(KEY_STORE_ADDRESS) ──► $storeAddress
Setting::getValue(KEY_WHATSAPP_NUMBER) ──► $whatsappNumber
Setting::getValue(KEY_WARUNG_NAME) ──► $warungName
  └─► InfoController@index → view info/index.blade.php
```

---

## Implementation Units

- U1. **Supabase Migration — Tambah kolom `description` ke tabel `items`**

**Goal:** Menambahkan kolom `description TEXT NULL` ke tabel `items` di Supabase sehingga unit-unit berikutnya bisa menyimpan dan membaca data deskripsi.

**Requirements:** R-D1

**Dependencies:** None

**Files:**
- Create: `warungku_web/database/migrations/2026_05_04_000001_add_description_to_items_table.php`

**Approach:**
- Gunakan Supabase MCP `apply_migration` dengan query `ALTER TABLE items ADD COLUMN IF NOT EXISTS description TEXT NULL`.
- File migrasi Laravel dibuat sebagai catatan lokal (tidak dijalankan via `php artisan migrate` karena DB adalah Supabase hosted).
- File migrasi menggunakan guard `if (!Schema::hasColumn('items', 'description'))` mengikuti pola `2026_04_26_000001`.

**Patterns to follow:**
- `warungku_web/database/migrations/2026_04_26_000001_ensure_item_units_rls_policies.php`

**Test scenarios:**
- Test expectation: none — pure DDL migration, tidak ada behavioral change yang bisa di-unit test.

**Verification:**
- Kolom `description` muncul di Supabase Table Editor untuk tabel `items`.
- Query `SELECT description FROM items LIMIT 1` tidak error.

---

- U2. **Laravel `Item` Model — Tambah `description` ke `$fillable`**

**Goal:** Memastikan kolom `description` bisa di-mass-assign oleh Eloquent sehingga controller dan seeder bisa mengisinya.

**Requirements:** R-D5

**Dependencies:** U1

**Files:**
- Modify: `warungku_web/app/Models/Item.php`

**Approach:**
- Tambah string `'description'` ke array `$fillable`.
- Tidak perlu cast khusus — tipe `text` sudah di-handle Eloquent sebagai string.

**Patterns to follow:**
- `warungku_web/app/Models/Item.php` — existing `$fillable` array pattern.

**Test scenarios:**
- Test expectation: none — perubahan konfigurasi model, tidak ada behavioral logic.

**Verification:**
- `Item::create([..., 'description' => 'test'])` tidak lempar `MassAssignmentException`.

---

- U3. **Laravel `Setting` Model — Tambah konstanta `KEY_STORE_ADDRESS`**

**Goal:** Menambahkan konstanta dan (opsional) helper untuk mengakses `store_address` dari settings dengan cara yang konsisten dengan konstanta yang sudah ada.

**Requirements:** R-C1, R-C3

**Dependencies:** None

**Files:**
- Modify: `warungku_web/app/Models/Setting.php`

**Approach:**
- Tambah konstanta `KEY_STORE_ADDRESS = 'store_address'` di blok konstanta yang ada (baris 22–25).
- `InfoController` akan memanggil `Setting::getValue(Setting::KEY_STORE_ADDRESS, null)` — jika null, view menyembunyikan blok alamat.

**Patterns to follow:**
- `warungku_web/app/Models/Setting.php` — pola konstanta `KEY_WHATSAPP_NUMBER`, `KEY_WARUNG_NAME`.

**Test scenarios:**
- Test expectation: none — penambahan konstanta, tidak ada behavioral logic.

**Verification:**
- `Setting::KEY_STORE_ADDRESS` dapat diakses tanpa error.

---

- U4. **warungku_web — InfoController + Route + View**

**Goal:** Membuat halaman `/info` yang menampilkan nama toko, alamat toko, dan tombol WhatsApp yang bisa diklik.

**Requirements:** R-C1, R-C2, R-C3

**Dependencies:** U3

**Files:**
- Create: `warungku_web/app/Http/Controllers/InfoController.php`
- Create: `warungku_web/resources/views/info/index.blade.php`
- Modify: `warungku_web/routes/web.php`

**Approach:**
- `InfoController@index` membaca tiga nilai settings: `KEY_WARUNG_NAME`, `KEY_STORE_ADDRESS`, `KEY_WHATSAPP_NUMBER`.
- Nilai dikirim ke view sebagai variabel `$warungName`, `$storeAddress` (nullable), `$whatsappNumber`.
- View menampilkan card info toko; blok alamat di-wrap dengan `@if($storeAddress)`.
- Tombol WhatsApp membuka `https://wa.me/$whatsappNumber` di tab baru (`target="_blank"`).
- Route: `Route::get('/info', [InfoController::class, 'index'])->name('info.index')` — ditambah di `routes/web.php` berdekatan dengan route toko lainnya.
- Gunakan layout `layouts.app` yang sama dengan halaman lain.

**Patterns to follow:**
- `warungku_web/app/Http/Controllers/Shop/ShopController.php` — pola controller sederhana.
- `warungku_web/resources/views/layouts/app.blade.php` — `@extends('layouts.app')` dan `@section('content')`.
- `warungku_web/routes/web.php` — pola `Route::get(...)->name(...)`.

**Test scenarios:**
- Happy path: `GET /info` mengembalikan 200; halaman menampilkan nama toko dan tombol WhatsApp.
- Edge case: `store_address` null di settings → halaman tetap render 200, blok alamat tidak muncul.
- Edge case: `whatsapp_number` null → tombol WhatsApp disembunyikan atau href graceful (tidak crash).
- Covers AE-1: User tap tombol WhatsApp → redirect ke `wa.me/6285155162264`.

**Verification:**
- `GET /info` mengembalikan 200.
- Halaman menampilkan nama warung dari settings.
- Tombol WhatsApp memiliki href `https://wa.me/6285155162264` (sesuai nilai di Supabase).

---

- U5. **warungku_web — Bottom Nav: `grid-cols-3` → `grid-cols-4` + Tombol Info**

**Goal:** Menambahkan tombol ke-4 "Info" di bottom nav agar pengguna bisa mengakses halaman `/info` dari semua halaman.

**Requirements:** R-C2, R-C4

**Dependencies:** U4

**Files:**
- Modify: `warungku_web/resources/views/layouts/app.blade.php`

**Approach:**
- Ubah class `grid-cols-3` menjadi `grid-cols-4` di container bottom nav.
- Tambah `<a>` item keempat dengan href `{{ route('info.index') }}`, label "Info", ikon SVG (misal ikon info-circle atau telepon).
- Active state menggunakan `request()->routeIs('info.*')` — konsisten dengan pola nav item yang ada.

**Patterns to follow:**
- `warungku_web/resources/views/layouts/app.blade.php` baris 159–187 — existing nav item pattern dengan `text-primary bg-primary/10` active state.

**Test scenarios:**
- Happy path: semua halaman menampilkan 4 tombol nav; tombol Info memiliki active state saat berada di `/info`.
- Edge case: ukuran layar kecil (320px) — 4 tombol masih muat dalam satu baris (Tailwind `grid-cols-4` otomatis).
- R-C4 check: tombol Beranda, Keranjang, Pesanan tetap berfungsi dan active state masing-masing tidak berubah.

**Verification:**
- Bottom nav menampilkan 4 ikon di semua halaman utama.
- Klik "Info" mengarahkan ke `/info` dan tombol Info berstatus aktif.

---

- U6. **warungku_web — Eye-Button pada Product Card + Description Modal**

**Goal:** Menambahkan eye-button yang hanya muncul jika produk memiliki deskripsi, dan modal Alpine.js yang menampilkan nama, gambar, dan deskripsi produk saat tombol diklik.

**Requirements:** R-D2, R-D3, R-D4

**Dependencies:** U1, U2

**Files:**
- Modify: `warungku_web/resources/views/components/product-card.blade.php`
- Create: `warungku_web/resources/views/components/product-description-modal.blade.php`
- Modify: `warungku_web/resources/views/layouts/app.blade.php` (include modal component sekali di layout)

**Approach:**
- Di `product-card.blade.php`: tambah blok `@if($item->description)` di area gambar produk, berisi tombol eye (ikon SVG `eye`) yang men-`$dispatch('open-description-modal', {name, description, imageUrl: image_url})`.
- `product-description-modal.blade.php`: Alpine.js component dengan `x-data="{ open: false, item: {} }"`, mendengarkan `@open-description-modal.window` untuk set `item` dan `open = true`. Markup: overlay gelap + panel card berisi gambar (jika `item.imageUrl`), nama, deskripsi, tombol tutup.
- Transisi menggunakan `x-transition` seperti di `unit-picker-modal.blade.php`.
- Include `<x-product-description-modal />` satu kali di `layouts/app.blade.php`, bukan di dalam loop kartu.
- Modal ditutup via: tombol ×, `@click.outside`, `@keydown.escape.window`.

**Patterns to follow:**
- `warungku_web/resources/views/components/unit-picker-modal.blade.php` — event dispatch + Alpine.js modal pattern.
- `warungku_web/resources/views/components/shopping-guide-modal.blade.php` — overlay + close patterns.
- `warungku_web/resources/views/components/product-card.blade.php` — `@props`, `@if` guard, existing image container.

**Test scenarios:**
- Happy path: produk dengan deskripsi → eye-button tampil; klik → modal muncul dengan nama dan deskripsi.
- Happy path: gambar ada → modal menampilkan gambar. Gambar tidak ada → blok gambar disembunyikan.
- Edge case: produk tanpa deskripsi → eye-button tidak muncul sama sekali.
- Edge case: deskripsi sangat panjang (>500 karakter) → modal scroll dengan benar, tidak overflow.
- Error path: `imageUrl` null tapi `description` ada → modal tetap tampil hanya teks.
- Integration: klik eye di satu kartu → modal muncul; klik eye di kartu berbeda → modal update ke item baru.
- R-D4 check: tutup via Escape, klik luar, dan tombol × semua berfungsi.
- Covers AE-3: produk "Beras" dengan deskripsi muncul modal dengan konten yang benar.

**Verification:**
- Kartu produk berisi deskripsi menampilkan eye-button; kartu tanpa deskripsi tidak menampilkannya.
- Modal terbuka dengan data yang benar dan tertutup via semua mekanisme yang ditentukan.

---

- U7. **warungku_app — Flutter `Item` Model + Repository**

**Goal:** Menambahkan field `description` ke model `Item` dan parameter `description` ke `createItem()` / `updateItem()` di repository sehingga data deskripsi tersimpan dan terbaca dari Supabase.

**Requirements:** R-F1, R-F4

**Dependencies:** U1

**Files:**
- Modify: `warungku_app/lib/features/inventory/data/models/item_model.dart`
- Modify: `warungku_app/lib/features/inventory/data/repositories/item_repository.dart`

**Approach:**
- `item_model.dart`: tambah `final String? description` ke class dan constructor; tambah `json['description'] as String?` di `fromJson`; tambah `'description': description` di `toJson`; tambah `Object? description = _undefined` di `copyWith` mengikuti pola sentinel yang ada.
- `item_repository.dart`: tambah `String? description` optional param ke `createItem()` dan `updateItem()`; sertakan di `data` map sebagai `'description': description` (null dikirim jika tidak diisi — Supabase menerima null untuk kolom nullable).

**Patterns to follow:**
- `warungku_app/lib/features/inventory/data/models/item_model.dart` — pola `_undefined` sentinel di `copyWith` untuk nullable fields.
- `warungku_app/lib/features/inventory/data/repositories/item_repository.dart` — pola named optional params di `createItem` / `updateItem`.

**Test scenarios:**
- Happy path: `Item.fromJson({'description': 'test', ...})` → `item.description == 'test'`.
- Edge case: `Item.fromJson({'description': null, ...})` → `item.description == null`.
- Edge case: `Item.fromJson({...})` tanpa key description → `item.description == null` (tidak crash).
- Happy path: `item.copyWith(description: 'new')` → description terupdate; field lain tidak berubah.
- Edge case: `item.copyWith()` tanpa arg description → description tidak berubah (sentinel berfungsi).
- Happy path: `createItem(name: ..., description: 'test')` → data map mengandung `{'description': 'test'}`.
- Edge case: `createItem(name: ...)` tanpa description → data map mengandung `{'description': null}`.
- Covers AE-4: item baru dengan description tersimpan dan terbaca dari Supabase.

**Verification:**
- `Item.fromJson` dan `toJson` round-trip benar untuk nilai description string dan null.
- `copyWith` mempertahankan nilai description yang tidak diubah.

---

- U8. **warungku_app — Flutter UI: `ItemFormScreen` dan `PurchaseFlowScreen`**

**Goal:** Menampilkan textarea deskripsi di `ItemFormScreen` (tambah & edit item) dan di `PurchaseFlowScreen` Step 1 (hanya saat `_isNewItem == true`), serta meneruskan nilai description ke notifier/repo call.

**Requirements:** R-F2, R-F3

**Dependencies:** U7

**Files:**
- Modify: `warungku_app/lib/features/inventory/presentation/screens/item_form_screen.dart`
- Modify: `warungku_app/lib/features/inventory/presentation/screens/purchase_flow_screen.dart`

**Approach:**
- `item_form_screen.dart`:
  - Deklarasi `_descriptionController = TextEditingController()`.
  - Di `_prefillFormWithItemData(item)`: set `_descriptionController.text = item.description ?? ''`.
  - Di `_setupDirtyTracking()`: daftarkan `_descriptionController` sebagai listener.
  - Di `dispose()`: panggil `_descriptionController.dispose()`.
  - Tambah `TextFormField` dengan `controller: _descriptionController`, `maxLines: 4`, label "Deskripsi (opsional)", di bawah field harga.
  - Pada submit (path `updateItem` dan `saveItem` via notifier): sertakan `description: _descriptionController.text.trim().isEmpty ? null : _descriptionController.text.trim()`.
  - Perlu penelusuran notifier untuk meneruskan description ke repo (deferred implementation detail).
- `purchase_flow_screen.dart`:
  - Deklarasi `_descCtrl = TextEditingController()`.
  - Di `initState` / `dispose`: init dan dispose controller.
  - Di `_buildStep1()`: tambah `TextFormField` di dalam blok `if (_isNewItem)`, setelah `_CategoryDropdown`, dengan `controller: _descCtrl`, `maxLines: 3`, label "Deskripsi (opsional)".
  - Di `_submitPurchase()`: sertakan `description: _descCtrl.text.trim().isEmpty ? null : _descCtrl.text.trim()` pada call `createItem()`.

**Patterns to follow:**
- `warungku_app/lib/features/inventory/presentation/screens/item_form_screen.dart` — pola controller lifecycle (init, prefill, dirty tracking, dispose).
- `warungku_app/lib/features/inventory/presentation/screens/purchase_flow_screen.dart` — pola `if (_isNewItem)` Step 1 fields.

**Test scenarios:**
- Happy path (ItemFormScreen edit): buka edit item dengan description → field pre-filled dengan nilai dari model.
- Happy path (ItemFormScreen edit): ubah description → isDirty true → tombol save aktif.
- Happy path (ItemFormScreen create): isi description → submit → `saveItem` dipanggil dengan description.
- Edge case (ItemFormScreen): biarkan description kosong → submit dengan `description: null`.
- Happy path (PurchaseFlowScreen, new item): pilih "Produk Baru" → field description muncul; isi → `createItem` dipanggil dengan description.
- Edge case (PurchaseFlowScreen, existing item): pilih item yang sudah ada → field description tidak muncul.
- Covers AE-4: admin isi description baru → description tersimpan ke Supabase.

**Verification:**
- ItemFormScreen menampilkan field description; edit item yang punya description → field ter-prefill.
- PurchaseFlowScreen menampilkan field description hanya saat "Produk Baru" dipilih.
- Nilai description kosong dikirim sebagai null, bukan string kosong.

---

## System-Wide Impact

- **Interaction graph:** Bottom nav diubah di `layouts/app.blade.php` — semua halaman yang menggunakan layout ini akan merender 4 tombol nav.
- **Error propagation:** `Setting::getValue` mengembalikan default jika key tidak ada — tidak ada exception; halaman Info tetap render dengan graceful fallback.
- **State lifecycle risks:** Alpine.js modal menyimpan state `item` di memory — tidak ada persistensi, tidak ada risiko stale data lintas request.
- **API surface parity:** `createItem` dan `updateItem` di Flutter repository menerima parameter baru opsional — backward compatible, tidak ada breaking change pada call site yang sudah ada.
- **Integration coverage:** End-to-end: admin isi description via Flutter app → data tersimpan di Supabase → web pelanggan buka modal → description tampil. Cross-layer ini tidak dapat dibuktikan hanya via unit test.
- **Unchanged invariants:** Alur checkout, keranjang, dan pesanan di `warungku_web` tidak disentuh. Alur purchase Step 2–3 di `warungku_app` tidak berubah.

---

## Risks & Dependencies

| Risk | Mitigation |
|------|------------|
| `store_address` belum diisi admin saat deploy → Info page terlihat kosong | InfoController menangani null dengan `@if($storeAddress)` guard di view; halaman tetap render normal |
| Alpine.js modal conflict dengan modal lain yang sudah ada di layout | Modal menggunakan event name unik `open-description-modal`; scope `x-data` terpisah di component sendiri |
| Flutter notifier layer memerlukan perubahan lebih dari sekedar repo — ada state model terpisah | Deferred ke implementasi U8; flag sebagai deferred implementation question di plan |
| Supabase RLS policy pada tabel `items` mungkin perlu update untuk kolom baru | Kolom `description` mengikuti RLS yang sama dengan kolom lain di tabel `items` — tidak perlu policy baru; verifikasi saat U1 |

---

## Documentation / Operational Notes

- Setelah deploy, admin perlu insert `store_address` secara manual via Supabase Dashboard:
  ```sql
  INSERT INTO settings (key, value) VALUES ('store_address', 'Alamat toko Anda di sini')
  ON CONFLICT (key) DO UPDATE SET value = EXCLUDED.value;
  ```
- Tidak ada migration untuk `settings` — cukup insert baris baru.
- File migrasi Laravel di `database/migrations/` dibuat sebagai dokumentasi lokal saja; tidak perlu dijalankan via `php artisan migrate` karena DDL sudah diterapkan via Supabase MCP.

---

## Sources & References

- **Origin document:** [docs/brainstorms/2026-05-04-contact-info-dan-product-description-requirements.md](docs/brainstorms/2026-05-04-contact-info-dan-product-description-requirements.md)
- Supabase project: `hqkidcrsmbusfythfgbb`
- Related code: `warungku_web/resources/views/components/unit-picker-modal.blade.php`, `warungku_web/app/Models/Setting.php`, `warungku_app/lib/features/inventory/data/models/item_model.dart`
