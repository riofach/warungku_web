---
date: 2026-05-04
topic: contact-info-dan-product-description
---

# Info Toko & Deskripsi Produk

## Summary

Tiga penambahan fitur: (1) halaman baru info/kontak toko — alamat, WhatsApp, jam operasional — dapat diakses melalui tombol ke-4 di bottom navigation bar (`warungku_web`); (2) kolom `description` pada tabel `items` dengan tombol info/mata di product card yang menampilkan popup deskripsi beserta gambar produk (`warungku_web`); (3) field deskripsi produk di form admin Flutter (`warungku_app`) — pada PurchaseFlowScreen Step 1 saat membuat item baru, dan pada ItemFormScreen saat edit item.

---

## Problem Frame

Pelanggan warung saat ini tidak memiliki cara mudah untuk mengetahui alamat toko atau menghubungi pemilik warung langsung dari aplikasi. Informasi seperti nomor WhatsApp sudah tersimpan di database (`settings.whatsapp_number`) namun tidak diekspos ke halaman pelanggan.

Selain itu, product card saat ini hanya menampilkan nama, harga, dan gambar — tidak ada ruang untuk informasi tambahan seperti komposisi, berat, atau catatan produk. Pemilik warung tidak bisa memberikan konteks lebih untuk produk yang membutuhkan penjelasan.

---

## Actors

- A1. **Pelanggan** — Mengunjungi halaman toko, melihat produk, dan mungkin ingin menghubungi warung atau melihat detail produk sebelum membeli.
- A2. **Pemilik Warung (Admin)** — Mengelola data toko melalui panel admin (terpisah dari scope ini); mengisi deskripsi produk dan alamat toko.

---

## Key Flows

### F1 — Melihat Info Kontak Toko
**Trigger:** Pelanggan menekan tombol "Info" di bottom navigation  
**Actors:** A1  
**Steps:**
1. Pelanggan menekan ikon "Info" di bottom nav
2. Aplikasi menampilkan halaman `/info` (atau `/kontak`)
3. Halaman menampilkan: nama toko, alamat, nomor WhatsApp (sebagai tombol klik langsung ke `wa.me`), dan jam operasional
4. Pelanggan dapat menekan tombol WhatsApp untuk membuka obrolan langsung

**Outcome:** Pelanggan mendapat informasi kontak toko dan dapat menghubungi pemilik warung.  
**Covered by:** R-C1, R-C2, R-C3

---

### F2 — Melihat Deskripsi Produk
**Trigger:** Pelanggan menekan tombol mata/info di product card  
**Actors:** A1  
**Steps:**
1. Pelanggan melihat product card dengan ikon mata/info (hanya muncul jika produk punya deskripsi)
2. Pelanggan menekan ikon tersebut
3. Popup/modal muncul menampilkan: gambar produk (full/larger), nama produk, dan teks deskripsi
4. Pelanggan menekan tombol tutup atau area luar modal untuk menutup

**Outcome:** Pelanggan mendapat informasi lebih lengkap tentang produk sebelum memutuskan membeli.  
**Covered by:** R-D1, R-D2, R-D3

---

## Requirements

### Fitur 1 — Info / Kontak Toko

- **R-C1** — Halaman baru (`/info` atau `/kontak`) menampilkan informasi toko yang diambil dari tabel `settings`: nama toko (atau default "WarungLuthfan"), alamat toko (key baru `store_address`), nomor WhatsApp (`whatsapp_number`), dan jam operasional (`operating_hours_open` / `operating_hours_close`).
- **R-C2** — Nomor WhatsApp ditampilkan sebagai tombol yang membuka link `https://wa.me/<number>` di tab baru.
- **R-C3** — Bottom navigation bar menambahkan item ke-4 ("Info" dengan ikon yang sesuai), mengubah layout dari `grid-cols-3` menjadi `grid-cols-4`. Item aktif mengikuti pola highlight yang sudah ada.
- **R-C4** — Key `store_address` ditambahkan ke tabel `settings` (key-value); jika belum diisi, halaman info tetap ditampilkan dengan placeholder atau teks "Belum diisi".

### Fitur 2 — Deskripsi Produk (warungku_web, customer-facing)

- **R-D1** — Kolom `description` (tipe `text`, nullable) ditambahkan ke tabel `items` melalui database migration.
- **R-D2** — Tombol ikon mata/info ditambahkan ke component `resources/views/components/product-card.blade.php`. Tombol ini **hanya muncul jika produk memiliki `description` yang tidak null dan tidak kosong**.
- **R-D3** — Menekan tombol mata/info membuka modal/popup yang menampilkan: gambar produk (jika ada), nama produk, dan teks deskripsi lengkap.
- **R-D4** — Modal menggunakan Alpine.js konsisten dengan pola modal yang sudah ada (`unit-picker-modal`, `shopping-guide-modal`).
- **R-D5** — Model `Item` (Laravel) dan `$fillable` diperbarui untuk menyertakan kolom `description`.

### Fitur 3 — Field Deskripsi di Admin Flutter (warungku_app)

- **R-F1** — Class `Item` di Flutter (`lib/features/inventory/data/models/item_model.dart`) ditambahkan field `description` (nullable `String?`), termasuk di `fromJson`, `toJson`, dan `copyWith`.
- **R-F2** — **PurchaseFlowScreen Step 1** (`purchase_flow_screen.dart`): saat admin memilih membuat item baru (`_isNewItem = true`), tampilkan field teks opsional "Deskripsi Produk". Field ini dikirim ke Supabase sebagai bagian dari data item baru.
- **R-F3** — **ItemFormScreen** (`item_form_screen.dart`): tambahkan field teks opsional "Deskripsi Produk" (multiline, maks ~5 baris). Saat edit mode, field terisi dengan nilai deskripsi yang sudah ada. Field bersifat opsional — tidak wajib diisi.
- **R-F4** — Field deskripsi di Flutter adalah textarea (multiline TextFormField), tidak ada batas karakter yang ketat, dan tidak ada validasi wajib.

---

## Acceptance Examples

### AE-1 — Tombol mata hanya muncul jika ada deskripsi (Covers: R-D2)
- Produk A: `description = null` → **tidak ada** tombol mata di card
- Produk A: `description = ""` (string kosong) → **tidak ada** tombol mata di card
- Produk B: `description = "Beras premium kualitas medium"` → **ada** tombol mata di card

### AE-3 — Field deskripsi di PurchaseFlowScreen (Covers: R-F2)
- Admin memilih "Buat Produk Baru" di Step 1 → field "Deskripsi Produk" muncul
- Admin memilih produk yang sudah ada → field deskripsi **tidak** muncul di Step 1 (bisa diedit via ItemFormScreen)

### AE-4 — Field deskripsi di ItemFormScreen (Covers: R-F3)
- Edit item yang punya deskripsi → field terisi dengan teks deskripsi yang ada
- Edit item tanpa deskripsi → field kosong, dapat diisi atau dibiarkan kosong
- `store_address` belum ada di settings → halaman tetap tampil, alamat menampilkan teks fallback (mis. "Alamat belum diisi")
- `whatsapp_number` ada → tombol WA ditampilkan dengan link `wa.me`

---

## Success Criteria

1. Pelanggan dapat mengakses halaman info toko dari bottom nav dalam 1 tap
2. Tombol WhatsApp di halaman info berhasil membuka chat WA langsung
3. Tombol mata hanya muncul pada product card yang memiliki deskripsi terisi
4. Modal deskripsi menampilkan gambar dan teks tanpa error, dan bisa ditutup
5. Field deskripsi di ItemFormScreen dan PurchaseFlowScreen tersimpan ke kolom `items.description` di Supabase
6. Bottom nav tetap fungsional dan tidak ada item yang terpotong pada layar mobile (≤ 375px)

---

## Scope Boundaries

**Dalam scope:**
- Halaman info toko (read-only, data dari settings) — `warungku_web`
- Migrasi kolom `description` di tabel `items` (Supabase)
- Tombol mata + modal deskripsi di product card (customer-facing) — `warungku_web`
- Update `Item` model Laravel + `$fillable` — `warungku_web`
- Field deskripsi di PurchaseFlowScreen Step 1 (new item only) — `warungku_app`
- Field deskripsi di ItemFormScreen (add & edit) — `warungku_app`
- Update `Item` model Flutter (field + fromJson/toJson/copyWith) — `warungku_app`

**Di luar scope:**
- Admin UI untuk mengedit alamat toko atau deskripsi produk (diasumsikan melalui panel admin terpisah atau langsung di Supabase)
- Rich text / HTML formatting dalam deskripsi
- Multiple images per produk
- Halaman detail produk tersendiri (dedicated product detail page)
- Peta / Google Maps embed

---

## Key Decisions

- **Placement contact info**: Halaman baru + tombol ke-4 di bottom nav (bukan footer, karena footer di-hide dan bottom nav adalah pola navigasi utama di app mobile-first ini)
- **Settings storage**: Alamat toko disimpan sebagai key baru (`store_address`) di tabel `settings` yang sudah ada (key-value store) — tidak perlu tabel baru
- **Visibilitas tombol mata**: Hanya tampil jika deskripsi terisi (dikonfirmasi user)
- **Modal library**: Alpine.js (konsisten dengan modal yang sudah ada di proyek)
- **Flutter field placement**: description muncul di PurchaseFlowScreen hanya saat `_isNewItem = true`, dan selalu di ItemFormScreen

---

## Dependencies / Assumptions

- Data `whatsapp_number` sudah ada di `settings` dan siap dipakai
- Key `store_address` perlu ditambahkan manual ke `settings` oleh admin setelah fitur ini selesai
- Bottom nav dengan 4 item (grid-cols-4) masih memuat dengan baik pada layar 375px ke atas
