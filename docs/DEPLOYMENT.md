# Deployment — warungku_web

Domain: `https://warungluthfan.my.id` — di-host di **Dokploy** (self-hosted PaaS).
Database: **Supabase PostgreSQL** (project `hqkidcrsmbusfythfgbb`).

## TL;DR — Aturan utama

> **JANGAN PERNAH** set Dokploy pre-deploy command ke `php artisan migrate:fresh` atau `php artisan db:wipe`.
> Perintah-perintah itu menghapus **semua tabel public** di Supabase, termasuk `orders`, `transactions`, `items`. Data customer hilang tanpa backup otomatis.

Migrasi sekarang dijalankan otomatis oleh `docker/entrypoint.sh` tiap kali container start, dengan `php artisan migrate --force`. Ini idempotent: hanya migrasi yang belum tercatat di tabel `migrations` yang dijalankan.

## Konfigurasi Dokploy yang benar

Di dashboard Dokploy → project `warungku_web` → **Settings**:

| Field | Value yang benar |
|-------|------------------|
| Branch | `main` |
| Build type | Dockerfile (`./Dockerfile`) |
| **Pre-deploy command** | **(kosong)** — biarkan kosong. Migrasi sudah handled oleh entrypoint. |
| **Post-deploy command** | (kosong) |
| Environment variables | lihat tabel di bawah |

Pre-deploy command yang **dilarang**:

- ❌ `php artisan migrate:fresh`
- ❌ `php artisan migrate:fresh --seed`
- ❌ `php artisan db:wipe`
- ❌ `php artisan migrate:refresh`

Pre-deploy command yang **aman** (tapi tidak perlu lagi karena ada di entrypoint):

- ✅ `php artisan migrate --force`

## Environment variables (Dokploy)

| Key | Contoh / Catatan |
|-----|------------------|
| `APP_NAME` | `WarungKu` |
| `APP_ENV` | `production` |
| `APP_KEY` | `base64:...` (generate sekali, jangan diganti — `APP_KEY` baru bikin session/encrypted data lama tidak terbaca) |
| `APP_DEBUG` | `false` |
| `APP_URL` | `https://warungluthfan.my.id` |
| `DB_CONNECTION` | `pgsql` |
| `DB_HOST` | `aws-1-ap-south-1.pooler.supabase.com` |
| `DB_PORT` | `6543` (pooler) atau `5432` (direct) |
| `DB_DATABASE` | `postgres` |
| `DB_USERNAME` | `postgres.<project_ref>` |
| `DB_PASSWORD` | (Supabase database password) |
| `SUPABASE_URL` | `https://<project>.supabase.co` |
| `SUPABASE_ANON_KEY` | (anon key dari Supabase) |
| `PAKASIR_SLUG` | `warungluthfan` |
| `PAKASIR_API_KEY` | (api key dari dashboard Pakasir) |
| `PAKASIR_MODE` | `sandbox` saat testing, `production` setelah Pakasir approve mode live |

## Alur deploy normal

1. Push ke `main` (atau merge PR) di GitHub.
2. Dokploy detect dan trigger build.
3. Multi-stage Dockerfile: Node 20 build Vite assets → PHP 8.2-fpm-alpine + Nginx + Supervisor.
4. Container start → `entrypoint.sh` jalan:
   - Render nginx config
   - `storage:link`
   - `config:cache`, `route:cache`, `view:cache`
   - **`php artisan migrate --force --no-interaction`** ← migrasi pending applied di sini
   - `supervisord` start php-fpm + nginx
5. App live di `https://warungluthfan.my.id`.

## Jika ada migrasi yang gagal saat startup

Container akan exit (karena `set -e` di entrypoint). Dokploy menampilkan log error. Cek log di Dokploy dashboard. Penyebab umum:

- Migrasi mereferensikan tabel yang tidak ada (urutan salah). Verifikasi nama file migrasi sesuai urutan kronologis.
- DB credentials salah → connection refused.
- Migrasi mengandung SQL yang tidak idempotent (mis. `CREATE TABLE foo` tanpa `IF NOT EXISTS`). Untuk Supabase, gunakan `Schema::hasTable` guard atau `IF NOT EXISTS` di raw SQL.

## Restore DB setelah `migrate:fresh` tidak sengaja

Kalau seseorang menjalankan `migrate:fresh` dan data hilang:

1. **Jangan panik**. Schema bisa di-rebuild dari migrasi.
2. Pastikan Dokploy pre-deploy command **bukan** `migrate:fresh` lagi.
3. Redeploy. Entrypoint `migrate --force` akan apply semua migrasi yang belum tercatat. Schema kembali.
4. **Data hilang tetap hilang** kecuali ada backup Supabase. Aktifkan Supabase Point-in-Time Recovery (PITR) atau scheduled backups untuk perlindungan ke depan.
5. Jalankan seeder kalau perlu data dummy: `php artisan db:seed --class=DummyDataSeeder` (dari local terhubung ke Supabase, atau via `docker exec` ke container Dokploy).

## Seeder

Seeder tidak jalan otomatis di entrypoint (bersifat sekali pakai untuk dev). Jika butuh:

```bash
# Dari local, dengan .env mengarah ke Supabase
php artisan db:seed --class=DummyDataSeeder

# Atau dari container Dokploy
docker exec -it <container_name> php artisan db:seed --class=DummyDataSeeder
```

## Catatan: `railway.json`

File `railway.json` di root proyek adalah artefak deploy lama (Railway). Dokploy mengabaikannya. File tidak dihapus untuk menjaga history, tapi `preDeployCommand` di dalamnya **tidak berlaku** untuk Dokploy.

## Catatan: tabel `migrations`

Tabel ini melacak migrasi yang sudah jalan. Jangan diutak-atik manual kecuali untuk recovery. Setelah `migrate --force`, isi tabel ini harus berisi seluruh file `.php` di `database/migrations/` (kecuali yang khusus production / skipped via env).
