# Panduan Deployment RAYONKU

Dokumen ini adalah checklist persiapan deployment RAYONKU (Laravel 13, PHP 8.3).
Nilai pada contoh memakai placeholder — selalu sesuaikan dengan lingkungan
target dan **jangan pernah menuliskan password, token, atau `APP_KEY` ke
dokumen, repositori, atau tiket**.

## 1. Persyaratan server

- PHP `^8.3` dengan ekstensi bawaan Laravel: `mbstring`, `openssl`,
  `tokenizer`, `xml`, `ctype`, `json`, `bcmath`, `fileinfo`, `pdo_mysql`
  (atau `pdo_sqlite` untuk pengembangan lokal).
- Composer 2 untuk dependensi PHP.
- Node.js 20.19+ atau 22.12+ dan npm untuk build frontend (Vite 8).
- Database MySQL 8.x/MariaDB (produksi) — proyek saat ini memakai MySQL.
  SQLite hanya untuk pengembangan dan pengujian.
- Queue worker bila `QUEUE_CONNECTION=database` dipakai untuk memproses job.

## 2. Persiapan database

1. Buat database kosong dengan charset `utf8mb4` dan user khusus aplikasi
   yang hanya memiliki hak pada database tersebut.
2. Urutan 19 migration berjalan bersih dari nol (terverifikasi pada SQLite
   testing): migration `create_rayons_table` menyemai Rayon bawaan
   `Cisarua 5` (`code = cisarua-5`) secara internal, lalu migration
   `add_rayon_id_to_operational_tables` mengisi `rayon_id` data lama dari
   rayon bawaan itu bila ada data. Instalasi baru **tidak** bergantung pada
   data lokal pengembang.
3. Rayon tambahan dibuat kemudian oleh Super Admin melalui UI
   (menu *Kelola Rayon*), bukan lewat migration.

## 3. Konfigurasi environment

Salin `.env.example` menjadi `.env` di server, lalu sesuaikan. Contoh nilai
production:

```dotenv
APP_NAME=RAYONKU
APP_ENV=production
APP_DEBUG=false
APP_URL=https://domain-contoh.sch.id

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=rayonku
DB_USERNAME=pengguna-database
DB_PASSWORD=ganti-dengan-rahasia-server

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax

CACHE_STORE=database
QUEUE_CONNECTION=database
FILESYSTEM_DISK=local
LOG_CHANNEL=stack
LOG_LEVEL=warning
MAIL_MAILER=log
```

Catatan:

- `APP_KEY` dibuat sekali saat instalasi baru dengan `php artisan key:generate`.
  Jangan mengganti `APP_KEY` pada instalasi yang sudah berjalan tanpa rencana
  migrasi sesi/data terenkripsi.
- `SESSION_SECURE_COOKIE=true` mengharuskan aplikasi diakses lewat HTTPS.
- Ubah `MAIL_MAILER` bila server surat sungguhan tersedia; keputusan ini
  menunggu pemilik proyek (saat ini aplikasi tidak bergantung pada email
  untuk alur akun utama).
- File `.env` harus berada di luar document root web dan tidak boleh dapat
  diunduh publik. Document root selalu diarahkan ke folder `public/`.

## 4. Instalasi dependensi

```bash
composer install --no-dev --optimize-autoloader --no-interaction
```

Jalankan di server deployment. Untuk pengembangan lokal, `composer install`
biasa (termasuk dependensi dev) sudah cukup.

## 5. Build frontend

```bash
npm ci
npm run build
```

Hasil build masuk ke `public/build/`. Jangan menghapus `vendor/` atau
`node_modules/` yang masih dibutuhkan proses build berikutnya.

## 6. Proses migration yang aman

```bash
php artisan migrate --force --no-interaction
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Aturan wajib:

- **Backup database dan folder file privat sebelum migration** (lihat Bab 11).
- Jangan menjalankan `migrate:fresh` pada database berisi data produksi —
  perintah itu menghapus seluruh tabel.
- Untuk database yang sudah terisi, `migrate` hanya menjalankan migration
  yang belum dijalankan; migration backfill `rayon_id` aman karena hanya
  mengisi baris yang masih `NULL` dari rayon bawaan yang sudah ada.
- Jalankan `php artisan migrate:status` untuk memeriksa sebelum dan sesudah.

## 7. Konfigurasi storage dan permission

- File aplikasi (jadwal, banner event, lampiran, file piket) disimpan di
  disk privat `local` (`storage/app/local`) dan hanya disajikan melalui
  route terotorisasi berpolicy. Tidak ada URL publik langsung untuk file
  privat, jadi `php artisan storage:link` **tidak diperlukan** untuk file
  aplikasi. Folder `public/storage` peninggalan lama hanya berisi direktori
  kosong; jangan menulis file sensitif ke sana.
- Pada Linux, pastikan user proses PHP/web server dapat menulis:
  `storage/` (termasuk `storage/app/local`, `storage/framework/*`) dan
  `bootstrap/cache/`. Contoh generik:

```bash
chown -R <user-web>:<grup-web> storage bootstrap/cache
chmod -R ug+rwX storage bootstrap/cache
```

- Folder `storage/logs` dapat ditulis server; rotasi log mengikuti
  konfigurasi `LOG_CHANNEL=stack`.

## 8. Pembuatan Super Admin pertama

Hanya untuk instalasi baru yang belum memiliki Super Admin. Command menolak
berjalan bila Super Admin sudah ada, menolak email/username duplikat, meminta
password secara tersembunyi beserta konfirmasinya, dan memaksa akun baru
wajib mengganti password pada login pertama.

```bash
php artisan app:create-super-admin
```

- Jalankan dari terminal server; jangan pernah membuat route web publik
  untuk pembuatan Super Admin.
- Akun hasil provisioning adalah operator global dengan `rayon_id = NULL`;
  konteks rayon aktifnya dipilih lewat session/UI pergantian rayon.
- Jangan menuliskan kredensial hasil provisioning ke dokumentasi atau chat.

## 9. Pengaturan web server

Prinsip umum (tanpa mengasumsikan hosting tertentu):

- Arahkan document root ke `public/` aplikasi.
- Semua request yang bukan file fisik diteruskan ke `public/index.php`.
- Izinkan `.htaccess` pada Apache (bawaan proyek sudah ada), atau pada
  Nginx gunakan pola setara:

```nginx
root /path/ke/aplikasi/public;
try_files $uri $uri/ /index.php?$query_string;
```

- Aktifkan HTTPS dan alihkan HTTP ke HTTPS sebelum memakai
  `SESSION_SECURE_COOKIE=true`.
- Endpoint pemeriksaan kesehatan Laravel tersedia di `/up`.

## 10. Pemeriksaan setelah deployment

1. `php artisan route:list` — pastikan tidak ada route debug terbuka
   (proyek saat ini tidak memiliki route debug/test publik).
2. Buka `/login`; login dengan akun Admin Rayon dan pastikan dashboard hanya
   menampilkan data rayonnya.
3. Login Super Admin, coba pergantian rayon aktif, dan pastikan data berubah
   mengikuti konteks.
4. Uji unggah jadwal/event dan unduh file melalui UI; pastikan unduhan tanpa
   login/izin ditolak.
5. Periksa `storage/logs` tidak ada error berulang dan `APP_DEBUG=false`
   (halaman error tidak membocorkan detail).
6. Jalankan rangkaian test pada lingkungan staging sebelum promosi:
   `php artisan test`.

## 11. Backup dan pemulihan database

- Backup berkala: dump database (mis. `mysqldump`) **dan** folder
  `storage/app/local` serta salinan aman file `.env`. Ketiganya diperlukan
  untuk pemulihan utuh; file privat tidak ada di dalam dump database.
- Simpan backup di lokasi terpisah dari server aplikasi dengan retensi
  yang diputuskan pemilik proyek.
- Sebelum pemulihan pada server aktif: hentikan aplikasi, uji hasil dump
  pada database sementara terpisah, baru impor ke database target, lalu
  jalankan `php artisan migrate --force` untuk migration yang tertunda dan
  bersihkan cache konfigurasi.

## 12. Prosedur rollback

1. Kembalikan kode ke commit sebelumnya yang dinyatakan baik, lalu jalankan
   `composer install --no-dev` dan `npm run build` bila perubahan menyentuh
   dependensi/frontend.
2. Database: gunakan `php artisan migrate:rollback` **hanya** bila migration
   terakhir memang reversibel dan dipahami dampaknya. Bila ragu, pulihkan
   backup Bab 11 — jangan menebak.
3. Bersihkan cache: `php artisan config:clear`, `route:clear`, `view:clear`.
4. Verifikasi login dan satu alur unggah/unduh sebelum dinyatakan pulih.

## Keputusan pemilik proyek yang masih terbuka

- Domain final, sertifikat HTTPS, dan penyedia hosting/server.
- Server email sungguhan bila notifikasi email dibutuhkan pada masa depan.
- Supervisor/process manager untuk queue worker bila antrean database dipakai
  aktif.
- Jadwal dan retensi backup resmi.
