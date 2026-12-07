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
  disk privat `local` (`storage/app/private`) dan hanya disajikan melalui
  route terotorisasi berpolicy. Tidak ada URL publik langsung untuk file
  privat, jadi `php artisan storage:link` **tidak diperlukan** untuk file
  aplikasi. Folder `public/storage` peninggalan lama hanya berisi direktori
  kosong; jangan menulis file sensitif ke sana.
- File privat **tidak boleh dipindahkan atau disalin** ke public storage
  (`storage/app/public` atau `public/storage`) dengan alasan apa pun — di
  sana file dapat diakses langsung lewat URL publik tanpa pemeriksaan
  policy. Bila ada file aplikasi yang terlanjur berada di public storage,
  perlakukan sebagai insiden keamanan: cabut akses publiknya, kembalikan
  file ke disk privat lewat alur aplikasi, dan periksa log akses.
- Pada Linux, pastikan user proses PHP/web server dapat menulis:
  `storage/` (termasuk `storage/app/private`, `storage/framework/*`) dan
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

Satu set backup **wajib berisi ketiganya** — satu sama lain tidak saling
menggantikan:

1. Dump database MySQL (mis. `mysqldump`).
2. Seluruh isi `storage/app/private/` (mis. subfolder `schedules/`,
   `events/`, `duties/`). File privat **tidak** ada di dalam dump database;
   tanpa folder ini jadwal, banner, lampiran, dan file piket hilang saat
   pemulihan.
3. Salinan aman file `.env` (di tempat terpisah dan terproteksi; jangan
   pernah di-commit ke Git atau disimpan di chat/tiket).

Aturan backup:

- Simpan backup di lokasi **di luar server aplikasi** dengan retensi dan
  jadwal yang diputuskan pemilik proyek.
- Beri label/timestamp pada setiap set backup agar tidak tertukar antara
  database dan folder file dari waktu yang berbeda.

Pemulihan yang aman:

1. **Uji dulu di tempat terpisah.** Impor dump ke database sementara dan
   salin `storage/app/private/` ke folder sementara. Bandingkan hitungan
   tabel kunci (`users`, `students`, `rayons`, jadwal/piket) dan keberadaan
   file dengan catatan backup sebelum menyentuh server aktif.
2. **Hentikan aplikasi** di server target (mode maintenance), lalu buat
   backup kondisi-berjalan saat itu juga sebagai jalan kembali.
3. Impor dump ke database target dan salin isi folder privat ke lokasi
   sementara di server, verifikasi, baru tukar ke `storage/app/private/`.
   Jangan menghapus folder privat lama sampai verifikasi selesai.
4. **Jangan menimpa `.env` aktif secara membabi buta.** Bandingkan isi
   backup dengan `.env` server terlebih dahulu; pertahankan kredensial
   dan nilai environment yang benar untuk server target.
5. Jalankan `php artisan migrate --force` hanya untuk migration yang
   tertunda, lalu `config:clear`/`route:clear`/`view:clear` dan bangun
   ulang cache seperlunya (`config:cache`, `route:cache`, `view:cache`).
6. Verifikasi login dan satu unduhan file terotorisasi sebelum aplikasi
   dibuka kembali untuk pengguna.

## 12. Prosedur rollback

1. Kembalikan kode ke commit sebelumnya yang dinyatakan baik, lalu jalankan
   `composer install --no-dev` dan `npm run build` bila perubahan menyentuh
   dependensi/frontend.
2. Database: gunakan `php artisan migrate:rollback` **hanya** bila migration
   terakhir memang reversibel dan dipahami dampaknya. Bila ragu, pulihkan
   backup Bab 11 — jangan menebak.
3. Bersihkan cache: `php artisan config:clear`, `route:clear`, `view:clear`.
4. Verifikasi login dan satu alur unggah/unduh sebelum dinyatakan pulih.

## 13. Checklist Go-Live (operasional)

Centang setiap item **pada lingkungan target deployment** — jangan
mencentangnya berdasarkan kondisi lingkungan pengembangan lokal. Item yang
ditandai *keputusan pemilik project* harus diisi pemilik proyek terlebih
dahulu; kosong berarti belum boleh dianggap selesai.

### A. Persiapan server

- [ ] PHP `^8.3` terpasang dengan ekstensi: `mbstring`, `openssl`,
  `tokenizer`, `xml`, `ctype`, `json`, `bcmath`, `fileinfo`, `pdo_mysql`.
- [ ] Composer 2 tersedia untuk `composer install`.
- [ ] MySQL 8.x/MariaDB siap; database `utf8mb4` dan user khusus aplikasi
  (hak hanya pada database tersebut) sudah dibuat.
- [ ] Node.js 20.19+ atau 22.12+ (Vite 8) dan npm tersedia untuk build.
- [ ] Web server terpasang; **document root mengarah ke folder `public/`**
  (Bab 9).
- [ ] Folder `storage/` (termasuk `storage/app/private/` dan
  `storage/framework/`) serta `bootstrap/cache/` dapat ditulis user
  proses web (Bab 7).

### B. Konfigurasi produksi

- [ ] Domain final ditetapkan —
  *keputusan pemilik project: __________*
- [ ] HTTPS aktif dengan sertifikat valid dan HTTP dialihkan ke HTTPS.
- [ ] `APP_ENV=production` dan `APP_DEBUG=false` ter-set di server.
- [ ] `APP_URL` memakai `https://` sesuai domain final.
- [ ] `APP_KEY` dibuat sekali untuk instalasi baru
  (`php artisan key:generate`) dan disimpan aman; tidak diganti pada
  instalasi yang sudah berjalan.
- [ ] Kredensial database production terisi **hanya di server** (tidak
  ditulis ke dokumen/repositori).
- [ ] `SESSION_SECURE_COOKIE=true` (dan tetap `SESSION_HTTP_ONLY=true`,
  `SESSION_SAME_SITE=lax`).
- [ ] `LOG_LEVEL=warning` ter-set.
- [ ] Bila aplikasi berada di balik reverse proxy: trusted proxies
  dikonfigurasi — *keputusan pemilik project: __________*
- [ ] Setelah konfigurasi final: `php artisan config:cache`,
  `route:cache`, dan `view:cache` dijalankan.

### C. Instalasi dan database

- [ ] `composer install --no-dev --optimize-autoloader --no-interaction`.
- [ ] `npm ci` lalu `npm run build` berhasil di server/pipeline.
- [ ] **Backup sebelum migration**: dump database +
  `storage/app/private/` + salinan aman `.env` (Bab 11).
- [ ] `php artisan migrate --force` dijalankan terkontrol;
  `php artisan migrate:status` bersih. (`migrate:fresh` dilarang di
  production.)
- [ ] Verifikasi data dan relasi rayon: hitungan `users`/`students`/
  `rayons` masuk akal; tidak ada `rayon_id` NULL tak terduga selain akun
  yatim yang memang sedang ditinjau manual.

### D. Go-live akun

- [ ] `php artisan app:create-super-admin` dijalankan **satu kali** pada
  database production (Bab 8). Command akan menolak bila Super Admin
  sudah ada — jangan mengakali penolakan itu.
- [ ] Login sebagai Super Admin dan ganti password pada login pertama
  (paksa ganti password).
- [ ] Tinjau akun yatim (`rayon_id` NULL) di halaman pengguna Super Admin
  **sebelum** menetapkan rayon; pastikan identitasnya manual, bukan
  tebakan. Penetapan hanya mengubah `users.rayon_id` dan **tidak**
  membuat/menghubungkan record `Student` secara otomatis.
- [ ] Uji login keempat role: Super Admin, Admin Pusat, Admin Rayon, Siswa.
- [ ] Uji isolasi antar-rayon: Admin Rayon rayon A tidak dapat melihat/
  mengubah data rayon B; operator global berpindah konteks dengan benar.
- [ ] Uji upload dan download file privat melalui UI; pastikan akses
  langsung tanpa login/izin ditolak dan tidak ada file aplikasi di
  public storage.

### E. Operasional

- [ ] Jadwal backup ditetapkan —
  *keputusan pemilik project: __________* (isi backup: dump MySQL +
  `storage/app/private/` + `.env` aman, Bab 11)
- [ ] Retensi backup ditetapkan —
  *keputusan pemilik project: __________*
- [ ] Lokasi backup **di luar server aplikasi** ditetapkan —
  *keputusan pemilik project: __________*
- [ ] Uji pemulihan ke database sementara berhasil dilakukan minimal
  sekali sebelum go-live (Bab 11).
- [ ] Monitoring endpoint `/up` terjadwal aktif.
- [ ] Pemantauan `storage/logs` menjadi rutinitas operator.
- [ ] Prosedur rollback (Bab 12) dipahami operator yang bertugas.

### F. Keputusan pemilik project yang masih diperlukan

Jangan mengarang nilai berikut — isi hanya dari keputusan pemilik project:

- [ ] Domain final: __________
- [ ] Spesifikasi server: __________
- [ ] Provider hosting: __________
- [ ] Kredensial database production (diisi hanya di server):
  __________
- [ ] Email provider (`MAIL_MAILER=log` cukup sampai diputuskan):
  __________
- [ ] Retensi backup: __________
- [ ] Trusted proxies / topologi reverse proxy (bila dipakai):
  __________

## Keputusan pemilik proyek yang masih terbuka

- Domain final, sertifikat HTTPS, dan penyedia hosting/server.
- Server email sungguhan bila notifikasi email dibutuhkan pada masa depan.
- Supervisor/process manager untuk queue worker bila antrean database dipakai
  aktif.
- Jadwal dan retensi backup resmi.
