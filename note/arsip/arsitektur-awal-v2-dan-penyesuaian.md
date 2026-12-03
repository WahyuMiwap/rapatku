# Arsip Arsitektur Awal — Rancangan v2 & Penyesuaian As-Built

> ## 🗄️ DOKUMEN ARSIP — SUPERSEDED per 3 Desember 2026
> File ini adalah **gabungan dua dokumen arsitektur lama** yang disatukan pada 3 Desember 2026 agar arsip cukup tersimpan dalam satu berkas:
> - **Bagian I** — *Architecture v2: Sistem Absensi Acara*, spesifikasi rancangan awal (disusun sebelum implementasi final).
> - **Bagian II** — *Architecture (FINAL / As-Built)*, catatan penyesuaian rancangan terhadap hasil implementasi (status verifikasi 6 Oktober 2026).
>
> Keduanya **sudah tidak berlaku sebagai acuan**. Acuan arsitektur terkini adalah **`note/analisis_struktur_web.md`** (v3.1). Poin utama yang sudah tidak sesuai dengan implementasi saat ini antara lain: QR token berputar 60 detik (sekarang token statis per-event dengan TTL 24 jam atas keputusan BNN, dilengkapi auto-close rapat 24 jam), cache driver `file` (sekarang `database`), export hanya CSV + Rekap (export Excel dengan gambar TTD sudah terimplementasi), normalisasi nomor telepon digit-saja (sekarang kanonis `628xxx` dengan prefix `+62` terkunci di form), serta rencana Tailwind di-compile dan auth berbasis Breeze pada rancangan v2 yang tidak pernah menjadi fondasi implementasi final.
>
> Isi asli kedua dokumen dipertahankan utuh di bawah sub-judul masing-masing sebagai arsip historis. Banner arsip yang sebelumnya menempel di masing-masing file asal tidak diduplikasi di dalam Bagian I/II — cukup header gabungan ini. Satu-satunya penyesuaian adalah level heading agar hierarki dokumen rapi.

---

## Bagian I — Rancangan Awal (Architecture v2)

## Architecture v2: Sistem Absensi Acara (Rotating QR + Digital Signature)

> Stack: **Laravel 12 + PHP 8.2 + Blade + Tailwind (compiled sekali, file CSS di-commit) + Vanilla JS/CDN** Target hosting: **shared hosting / VPS biasa tanpa Node.js di server** Studi kasus: absensi rapat formal BNN (staf internal + mitra eksternal), minim antrean.

### 0. Ringkasan Perubahan dari v1

| # | Perubahan | Alasan |
| --- | --- | --- |
| 1 | Rate limit custom: longgar per IP + ketat per `no_telp` | `throttle:10,1` per IP memblokir peserta di WiFi yang sama |
| 2 | Route `/register` Breeze dihapus, admin dibuat via seeder | Cegah orang asing membuat akun admin |
| 3 | TTD disimpan di disk **privat**, disajikan lewat route admin | TTD adalah data pribadi |
| 4 | QR **token berputar** masuk Fase 1; halaman proyektor jadi route admin | QR statis bisa difoto dan dibagikan |
| 5 | Tambah kolom `events.event_date` | Display menampilkan tanggal |
| 6 | Export Excel menyertakan **gambar TTD** | Daftar hadir formal harus bertanda tangan |
| 7 | `maatwebsite/excel ^3.1` (bukan ^3.3) | Versi 3.3 tidak ada |
| 8 | Unique `(event_id, no_telp)` + validasi lengkap | Cegah absen ganda tanpa NIK |
| 9 | Admin bisa hapus peserta/event (Fase 1) | Salah input pasti terjadi |
| 10 | Tailwind di-compile sekali, bukan Play CDN | Play CDN tidak untuk produksi dan butuh internet venue |
| 11 | TTD diperkecil di client (lebar 600px) | Hindari PNG besar di HP DPR tinggi |
| 12 | Catatan retensi data (UU PDP) | Nomor telepon + TTD = data pribadi |

### 1. Tujuan & Prinsip

1. Peserta **scan QR di layar proyektor** → isi form di HP → tanda tangan dengan jari → selesai.
2. Data **langsung tersimpan otomatis** tanpa persetujuan siapa pun.
3. Admin sederhana: buat event, buka/tutup absen, lihat jumlah hadir, kelola data, download Excel.
4. Mudah dirawat: tanpa build di server, tanpa websocket, tanpa queue.
5. File TTD terpisah per event dan **tidak pernah publik**.
6. Link absen **tidak bisa dibagikan** ke orang yang tidak ada di ruangan (token berputar).

Non-goals (fase 1): approval workflow, NIK, PWA offline, multi-tenant.

### 2. Tech Stack

| Lapisan | Pilihan | Catatan |
| --- | --- | --- |
| Backend | Laravel 12, PHP 8.2 |  |
| View | Blade + Tailwind hasil compile (`public/css/app.css`) | Compile sekali di laptop dengan Tailwind standalone CLI, commit hasilnya |
| QR | `qrcodejs 1.0.0` via cdnjs | Render client-side, di-refresh saat token berganti |
| TTD | `signature_pad 4.1.7` via jsdelivr (UMD) | `isEmpty()`, `clear()` |
| Auth admin | `laravel/breeze` (blade), **register dinonaktifkan** | Admin via seeder |
| Excel | `maatwebsite/excel ^3.1` | Pakai `WithDrawings` untuk gambar TTD; cek kompatibilitas Laravel 12 saat install |
| DB | MySQL / MariaDB |  |
| Counter & token | `fetch()` polling 4 detik | Tanpa websocket |
| Cache | driver `file` / `database` | Menyimpan token QR |
| Storage TTD | disk `local` (privat, `storage/app/private`) | **Tanpa** `storage:link` untuk TTD |
| Storage logo | disk `public` | Logo tidak sensitif |

### 3. Alur Kerja

```
[Admin] login → /admin/events → buat event (slug otomatis)
        → klik "Tampilkan" → /admin/events/{event}/display di laptop proyektor
        → QR tampil, token berganti tiap ~60 detik
[Peserta] scan QR → /absen/{slug}?t={token} di HP
        → server cek token, simpan izin di session (berlaku 20 menit)
        → isi form + TTD → POST /absen/{slug} → simpan → /absen/{slug}/sukses
[Proyektor] counter "Jumlah Hadir: X" naik via polling
[Admin] kelola data, lihat TTD, download Excel (dengan gambar TTD)
```

Status event:

- `is_active = true` → form bisa dibuka dan disubmit.
- `is_active = false` → GET dan POST ditolak dengan view `closed` (403).

### 4. Skema Database

#### 4.1 `events`

| Kolom | Tipe | Ket |
| --- | --- | --- |
| id | bigint PK |  |
| slug | string unique | `Str::slug(title)` + suffix unik jika duplikat |
| title | string | Nama rapat/acara |
| event_date | date | **Baru**, tampil di proyektor dan Excel |
| category | string nullable | `Rapat Internal`, `Rapat Mitra` |
| logo_path | string nullable | Disk `public` |
| is_active | boolean default true | Buka/Tutup absen |
| timestamps |  |  |

#### 4.2 `attendees`

| Kolom | Tipe | Ket |
| --- | --- | --- |
| id | bigint PK |  |
| event_id | foreignId → events cascadeOnDelete |  |
| kategori_instansi | enum `internal`,`eksternal` |  |
| nama | string(100) |  |
| divisi | string(100) nullable | Wajib jika `internal` |
| nama_instansi | string(150) nullable | Wajib jika `eksternal` |
| no_telp | string(15) | Disimpan **hanya digit** (normalisasi, `+62` → `62`) |
| jenis_kelamin | enum `L`,`P` |  |
| agree_resume | boolean default false | Opsional |
| agree_daftar_hadir | boolean default false | Opsional |
| signature_path | string | Disk `local`: `events/{slug}/signatures/{id}.png` |
| timestamps |  |  |
| unique | `(event_id, no_telp)` | Cegah absen ganda |

### 5. Routes (`routes/web.php`)

```php
// Publik: peserta
GET  /absen/{slug}         → AttendanceController@create   // cek token + is_active
POST /absen/{slug}         → AttendanceController@store    // limiter 'absen'
GET  /absen/{slug}/sukses  → AttendanceController@success

// Admin (middleware auth)
GET    /admin/events                          → AdminEventController@index
POST   /admin/events                          → AdminEventController@store
PATCH  /admin/events/{event}/toggle           → AdminEventController@toggle
DELETE /admin/events/{event}                  → AdminEventController@destroy
GET    /admin/events/{event}/display          → EventController@display   // halaman proyektor
GET    /admin/events/{event}/state            → EventController@state     // JSON {count, qr_url}
GET    /admin/events/{event}/attendees        → AdminAttendeeController@index
DELETE /admin/attendees/{attendee}            → AdminAttendeeController@destroy
GET    /admin/attendees/{attendee}/signature  → AdminAttendeeController@signature
GET    /admin/events/{event}/export           → AdminEventController@export
```

`routes/auth.php`: **hapus** route `register` (GET dan POST). Buat admin lewat `DatabaseSeeder`:

```php
User::create([
    'name' => 'Admin',
    'email' => env('ADMIN_EMAIL'),
    'password' => Hash::make(env('ADMIN_PASSWORD')),
]);
```

Halaman proyektor sekarang di bawah `auth`. Kalau tetap publik, siapa pun yang menebak slug bisa membuka halaman itu dan mengambil token QR, sehingga token berputar jadi sia-sia.

### 6. Rate Limiting (`AppServiceProvider::boot`)

```php
RateLimiter::for('absen', function (Request $request) {
    $phone = preg_replace('/\D/', '', (string) $request->input('no_telp'));
    return [
        Limit::perMinute(150)->by('ip:'.$request->ip()),        // satu WiFi kantor, banyak peserta
        Limit::perMinute(3)->by('tel:'.($phone ?: $request->ip())), // cegah spam per nomor
    ];
});
```

Route: `->middleware('throttle:absen')`. Batas per IP sengaja longgar karena satu ruangan berbagi IP publik.

### 7. Token QR Berputar

Tujuan: link yang difoto dan dikirim ke grup WhatsApp cepat kedaluwarsa.

**Penyimpanan (cache):** `event:{id}:token_current`, `event:{id}:token_prev`, `event:{id}:token_at`.

**Rotasi** (dijalankan saat halaman proyektor polling `/state`):

```php
public function currentToken(Event $event): string
{
    $k = "event:{$event->id}:token";
    $at = Cache::get("{$k}_at");
    if (!Cache::has("{$k}_current") || now()->timestamp - $at > 60) {
        Cache::put("{$k}_prev", Cache::get("{$k}_current"), 300);
        Cache::put("{$k}_current", Str::random(24), 300);
        Cache::put("{$k}_at", now()->timestamp, 300);
    }
    return Cache::get("{$k}_current");
}
```

**Validasi** (`create`): token dari query `t` valid jika sama dengan `current` atau `prev` (masa tenggang untuk yang sedang scan saat token berganti). Jika valid, simpan `session(['absen_ok.'.$slug => now()->timestamp])`.

**`store`:** wajib ada session `absen_ok.{slug}` yang umurnya ≤ 20 menit. Dengan begitu peserta yang mengisi form lama tidak gagal, tapi orang yang tidak pernah scan QR tidak bisa POST.

Batasan yang diterima: orang yang duduk di ruangan bisa meneruskan QR ke luar dalam hitungan detik, dan token hanya mempersempit jendelanya menjadi sekitar 1-2 menit. Untuk risiko lebih rendah, perpendek rotasi ke 30 detik.

### 8. Controllers & Logika Kunci

#### 8.1 `EventController`

- `display(Event $event)`: kirim `title`, `event_date`, `logo_path` ke view.
- `state(Event $event)`: `['count' => $event->attendees()->count(), 'qr_url' => url("/absen/{$event->slug}")."?t=".$this->currentToken($event)]`.

#### 8.2 `AttendanceController`

- `create`: cek `is_active` (403 `closed`), cek token (jika tidak valid → view `expired`: "Scan ulang QR di layar").
- `store`:
  1. Normalisasi `no_telp` ke digit saja.
  2. Validasi:
     - `kategori_instansi`: `required|in:internal,eksternal`
     - `nama`: `required|string|min:3|max:100`
     - `divisi`: `required_if:kategori_instansi,internal|nullable|string|max:100`
     - `nama_instansi`: `required_if:kategori_instansi,eksternal|nullable|string|max:150`
     - `no_telp`: `required|digits_between:10,15`, plus unique `(event_id, no_telp)` dengan pesan "Nomor ini sudah tercatat hadir".
     - `jenis_kelamin`: `required|in:L,P`
     - `signature`: `required|string|starts_with:data:image/png;base64,`
  3. Strip prefix, `base64_decode(strict)`, cek `getimagesizefromstring()` = PNG, ukuran ≤ 2MB.
  4. `DB::transaction()`: `create()` → `Storage::disk('local')->put("events/{slug}/signatures/{id}.png", $decoded)` → update `signature_path`. Hapus file jika DB gagal.
  5. Redirect ke `success` (PRG).
- Nama file memakai `id` saja karena disk privat tidak bisa ditebak dari luar.

#### 8.3 `AdminAttendeeController`

- `index`: daftar peserta event, kolom pencarian (nama/instansi/telp), tombol hapus, thumbnail TTD.
- `destroy`: hapus file TTD + baris DB.
- `signature`: `return Storage::disk('local')->response($attendee->signature_path);` (hanya di group `auth`).

#### 8.4 `AdminEventController`

- `store`: validasi `title required|max:150`, `event_date required|date`, logo `nullable|image|mimes:png,jpg|max:2048`. Slug + `-uniqid` bila duplikat. Logo ke disk `public`.
- `toggle`: flip `is_active`.
- `destroy`: hapus folder `events/{slug}` di disk `local` dan `public`, lalu hapus event (peserta ikut terhapus lewat cascade). Minta konfirmasi di UI.
- `export`: `Excel::download(new AttendeesExport($event), "hadir-{$slug}.xlsx")`.

#### 8.5 `AttendeesExport`

Implement `FromCollection`, `WithHeadings`, `WithDrawings`, `WithEvents` (atur tinggi baris ±60 dan lebar kolom TTD).

Kolom: No, Nama, Divisi, Kategori, Instansi, No Telp, L/P, Setuju Resume, Setuju Hadir, Waktu, **TTD** (gambar).

```php
public function drawings(): array
{
    return $this->event->attendees()->orderBy('id')->get()
        ->map(function ($a, $i) {
            $d = new Drawing();
            $d->setPath(Storage::disk('local')->path($a->signature_path));
            $d->setHeight(55);
            $d->setCoordinates('K'.($i + 2));
            return $d;
        })->all();
}
```

Catatan: ratusan gambar membuat file besar dan lambat dibuat. Untuk event >300 peserta, naikkan `memory_limit` atau pertimbangkan rekap PDF (Fase 2).

### 9. Views (Blade)

```
resources/views/
  event/display.blade.php        // landscape: logo, judul, tanggal, #qrcode, counter
  attendance/form.blade.php      // mobile-first max-w-md
  attendance/success.blade.php
  attendance/closed.blade.php    // "Absensi ditutup"
  attendance/expired.blade.php   // "QR kedaluwarsa, scan ulang"
  admin/events/index.blade.php   // tabel event, form buat (dengan tanggal), Tampilkan/Toggle/Export/Hapus
  admin/events/attendees.blade.php
```

- **Display:** `setInterval` 4 detik → `fetch(stateUrl)` → update counter; jika `qr_url` berubah, `qr.clear(); qr.makeCode(newUrl)`.
- **Form:** `new SignaturePad(canvas, {backgroundColor:'rgb(255,255,255)'})`, resize canvas untuk DPR. Saat submit, tolak jika `isEmpty()`, lalu gambar ke canvas sementara lebar **600px** (proporsional) dan `toDataURL('image/png')` ke hidden input. Nonaktifkan tombol submit setelah klik pertama.

### 10. Penyimpanan File

```
storage/app/private/events/{slug}/signatures/{id}.png   // privat, tidak ada symlink
storage/app/public/events/{slug}/logo.png               // publik via storage:link
```

Setup awal:

```bash
composer require laravel/breeze maatwebsite/excel:^3.1
php artisan breeze:install blade
# hapus route register, siapkan seeder admin
php artisan storage:link        # hanya untuk logo
php artisan migrate --seed
```

Compile CSS (di laptop, sekali; ulangi hanya jika class berubah):

```bash
./tailwindcss -i resources/css/app.css -o public/css/app.css --minify
```

### 11. Keamanan & Validasi

- CSRF di semua form, XSS auto-escape Blade.
- Tolak submit jika event ditutup (cek di GET dan POST).
- Validasi MIME + ukuran TTD di server.
- Rate limit `absen` (per IP longgar, per nomor ketat).
- Register publik dimatikan, semua `/admin/*` dan akses TTD di balik `auth`.
- TTD tidak pernah memiliki URL publik.
- Logo: `png/jpg`, max 2MB.
- Set `APP_DEBUG=false` dan `SESSION_SECURE_COOKIE=true` (HTTPS) di produksi.
- Ekstensi PHP: `gd`, `zip`, `xml`, `fileinfo`.

### 12. Data Pribadi (UU PDP)

- Data yang dikumpulkan: nama, instansi, nomor telepon, TTD.
- Tampilkan satu kalimat pemberitahuan di form: tujuan pengumpulan data (daftar hadir rapat).
- Tetapkan **masa retensi** (misalnya arsipkan lalu hapus data peserta setelah X bulan sesuai aturan kearsipan instansi) dan **siapa saja yang punya akun admin**.
- Backup database dan folder `storage/app/private` harus ikut dijaga aksesnya.

### 13. Deployment Shared Hosting

1. Upload project (tanpa `node_modules`), arahkan domain ke `public/`.
2. `.env`: DB, `APP_URL=https://[domain]`, `APP_DEBUG=false`, `ADMIN_EMAIL`, `ADMIN_PASSWORD`.
3. `composer install --no-dev`, `php artisan migrate --seed`, `php artisan storage:link`.
4. Pastikan `storage/` dan `bootstrap/cache` writable dan **tidak** dapat diakses dari web.
5. QR mengikuti `APP_URL`, jadi pindah domain tidak perlu cetak ulang. Cukup buka ulang halaman proyektor.
6. Ganti password admin setelah login pertama.

### 14. Fase Berikutnya (Opsional)

- Edit data peserta, undo hapus.
- Rekap PDF bertanda tangan untuk arsip formal.
- Kunci tambahan anti titip absen (geolokasi kasar atau PIN yang ditampilkan di layar).
- PWA offline / kiosk mode.

---

## Bagian II — Penyesuaian As-Built (Oktober 2026)

## Architecture (FINAL / As-Built) — Sistem Absensi Acara (Rotating QR + TTD Gambar-Jari)

> Acuan: `Architecture v2_ Sistem Absensi Acara.md`, disesuaikan dengan hasil implementasi.
> Stack: **Laravel 12 + PHP 8.2 + Blade + Tailwind CDN + Vanilla JS/CDN**
> DB: **MySQL/MariaDB (`rapatku`)** via phpMyAdmin. Cache: `file`.
> Target hosting: **shared hosting / VPS biasa tanpa Node.js build runtime**.
> Studi kasus: absensi rapat formal BNN (staf internal + mitra eksternal), minim antrean.
> TTD **digambar langsung di web** (canvas `SignaturePad`) — tidak ada fitur upload gambar.

### 1. Tujuan & Prinsip

1. Peserta cukup **scan QR di layar proyektor** → isi form di HP → tanda tangan dengan jari → selesai.
2. Data **langsung tersimpan otomatis** tanpa persetujuan (acc) siapapun.
3. Admin sederhana: buat event, buka/tutup absen, lihat jumlah hadir realtime, kelola data, export/rekap.
4. Mudah dirawat jangka panjang: tanpa build step, tanpa websocket, tanpa queue.
5. File TTD **privat per event** (tidak pernah punya URL publik), mudah diarsipkan.
6. Link absen **tidak bisa dibagikan** ke orang di luar ruangan (token berputar 60 detik).

Non-goals: tanpa approval workflow, tanpa NIK, tanpa PWA offline, tanpa multi-tenant.

### 2. Tech Stack (Final)

| Lapisan | Pilihan | Ket |
|---|---|---|
| Backend | Laravel 12, PHP 8.2 | Ekstensi: `gd`, `zip`, `xml`, `fileinfo` (terpenuhi) |
| View | Blade + Tailwind Play (file lokal `public/js/tailwindcdn.js`) | Tanpa build & tanpa internet venue |
| QR | `qrcodejs 1.0.0` lokal (`public/js/qrcode.min.js`) | Render client-side, di-refresh saat token berganti |
| TTD | `signature_pad 4.1.7` lokal (`public/js/signature_pad.min.js`) | Murni gambar-jari: `isEmpty()` + `clear()` + resize 600px client |
| Auth admin | Manual (session `Auth::attempt`, **tanpa register publik**) | Pengganti `breeze` (offline). Admin via seeder + `ADMIN_EMAIL/PASSWORD` |
| Export | CSV (`streamDownload`) + halaman Rekap print/PDF | Pengganti `maatwebsite/excel` (offline). Upgrade: `maatwebsite/excel:^3.1` + `WithDrawings` |
| DB | MySQL/MariaDB (`rapatku`) | Relasi `events` → `attendees` (`cascadeOnDelete`) |
| Counter & token | `fetch()` polling 4 detik | Tanpa websocket. Token di cache `file` |
| Storage TTD | disk `local` privat (`storage/app/private`) | **Tanpa** `storage:link` untuk TTD |
| Storage logo | disk `public` | Via `php artisan storage:link` |

### 3. Alur Kerja

```
[Admin] login /login → /admin/events → buat event (slug otomatis)
        → klik "Tampilkan" → /admin/events/{event}/display di laptop proyektor (wajib login)
        → QR tampil, token berganti tiap 60 detik, counter naik via polling /state
[Peserta] scan QR → /absen/{slug}?t={token} di HP
        → server cek token (current/prev), simpan izin session 20 menit
        → isi form + gambar TTD di canvas → POST /absen/{slug} → /absen/{slug}/sukses
[Admin] kelola Peserta (cari/hapus/lihat TTD), Rekap (print/PDF), Export CSV
```

Status event: `is_active=true` → bisa dibuka & disubmit; `false` → GET & POST ditolak view `closed` (403).

### 4. Skema Database

#### 4.1 `events`

| Kolom | Tipe | Ket |
|---|---|---|
| id | bigint PK | |
| slug | string unique | `Str::slug(title)` + suffix random jika duplikat |
| title | string(150) | Nama rapat/acara |
| event_date | date | Tampil di proyektor & rekap |
| category | string nullable | ex: `Rapat Internal` |
| logo_path | string nullable | Disk `public` (`events/{slug}/...`), png/jpg max 2MB |
| is_active | boolean default true | Toggle Buka/Tutup absen |
| timestamps | | |

#### 4.2 `attendees`

| Kolom | Tipe | Ket |
|---|---|---|
| id | bigint PK | |
| event_id | foreignId → events.id cascadeOnDelete | |
| kategori_instansi | enum `internal`, `eksternal` | Radio |
| nama | string(100) | min 3 |
| divisi | string(100) nullable | Wajib jika `internal` |
| nama_instansi | string(150) nullable | Wajib jika `eksternal` |
| no_telp | string(15) | **Hanya digit** (normalisasi `+62 812-…` → `62812…`), `digits_between:10,15` |
| jenis_kelamin | enum `L`, `P` | |
| agree_resume | boolean default false | Opsional, tidak memblokir submit |
| agree_daftar_hadir | boolean default false | Opsional + kalimat pemberitahuan PDP di form |
| signature_path | string | Disk `local`: `events/{slug}/signatures/{id}.png` |
| timestamps | | |
| unique | `(event_id, no_telp)` | Cegah absen ganda tanpa NIK (+ catch race 23000) |

### 5. Routes (`routes/web.php`)

```php
// Landing
GET / → redirect route('login')

// Auth admin manual (TANPA register)
GET  /login  → AdminAuthController@showLogin
POST /login  → AdminAuthController@login
POST /logout → AdminAuthController@logout

// Publik: peserta
GET  /absen/{slug}         → AttendanceController@create   // cek is_active + token, simpan session
POST /absen/{slug}         → AttendanceController@store    // throttle:absen
GET  /absen/{slug}/sukses  → AttendanceController@success

// Admin (middleware auth)
GET    /admin/events                           → AdminEventController@index
POST   /admin/events                           → AdminEventController@store
PATCH  /admin/events/{event}/toggle            → AdminEventController@toggle
DELETE /admin/events/{event}                   → AdminEventController@destroy
GET    /admin/events/{event}/display           → EventController@display    // halaman proyektor
GET    /admin/events/{event}/state             → EventController@state      // JSON {count, qr_url}
GET    /adminevents/{event}/attendees          → AdminAttendeeController@index (q, paginate 25)
DELETE /admin/attendees/{attendee}             → AdminAttendeeController@destroy
GET    /admin/attendees/{attendee}/signature   → AdminAttendeeController@signature
GET    /admin/events/{event}/export            → AdminEventController@export // CSV
GET    /admin/events/{event}/rekap             → AdminEventController@rekap  // print/PDF + gambar TTD
```

> Display/state di bawah `auth`: kalau publik, siapa pun bisa mengambil token sehingga rotasi sia-sia.

### 6. Rate Limiting (`AppServiceProvider::boot`, limiter `absen`)

```php
Limit::perMinute(150)->by('ip:'.$request->ip()),            // satu WiFi ruangan
Limit::perMinute(3)->by('tel:'.($phone ?: $request->ip())),  // anti-spam per nomor
```

### 7. Token QR Berputar (60 detik)

- Cache: `event:{id}:token_current`, `token_prev`, `token_at` (TTL 300).
- Rotasi dijalankan saat proyektor polling `/state`; token baru `Str::random(24)`.
- `create`: token valid jika == `current` atau `prev` (grace ±1 menit untuk yang sedang scan).
  Jika valid → `session absen_ok.{slug} = now()`. Jika tidak → view `expired`.
- `store`: wajib session `absen_ok.{slug}` umur ≤ 20 menit. Isi form lama tidak gagal,
  tapi yang tidak pernah scan tidak bisa POST. Sekali submit → session dihapus (satu scan = satu submit).
- Batasan: forward QR dari dalam ruangan <60 detik masih mungkin; ini mempersempit jendela, bukan anti-titip absolut.

### 8. Controllers & Logika Kunci

#### 8.1 `EventController`
- `display(Event $event)`: kirim title, event_date, logo ke view proyektor.
- `state(Event $event)`: `{count: attendees()->count(), qr_url: /absen/{slug}?t=currentToken, expires_in: sisa detik}`.
  Display memakai `expires_in` untuk countdown realtime ("QR berganti dalam X detik", tick 1 detik, sinkron ulang tiap poll 4 detik).
- `currentToken()` / `tokenValid()` (`hash_equals`, dukung `prev`).

#### 8.2 `AttendanceController`
- `create`: cek `is_active` (403 `closed`); session masih berlaku → form; else cek token → session / `expired`.
- `store`: normalisasi telp → validasi (§4.2 + `signature starts_with:data:image/png;base64,`)
  → `base64_decode(strict)`, ≤2MB, `getimagesizefromstring()==PNG`
  → `DB::transaction(create → put local → update signature_path)` → catch 23000 "Nomor ini sudah tercatat hadir"
  → PRG ke `success`.

#### 8.3 `AdminEventController`
- `store`: title/event_date/category/logo(image png/jpg 2MB); slug unik; logo ke disk `public`.
- `toggle`: flip `is_active`. `destroy`: hapus folder `local`+`public` `events/{slug}`, lalu event (cascade peserta).
- `export`: CSV streaming: No, Nama, Divisi, Kategori, Instansi, No Telp, L/P, Setuju Resume, Setuju Hadir, Waktu.
- `rekap`: tabel formal + `<img>` TTD per baris (Print → PDF).

#### 8.4 `AdminAttendeeController`
- `index`: pencarian `q` (nama/instansi/telp), paginate 25, thumbnail TTD.
- `destroy`: hapus file TTD + baris DB.
- `signature`: `Storage::disk('local')->response(...)` — hanya di grup `auth`, tanpa URL publik.

#### 8.5 Upgrade Excel (saat online)
`composer require maatwebsite/excel:^3.1`, class `AttendeesExport`
(`FromCollection, WithHeadings, WithDrawings, WithEvents`; tinggi baris ±60, gambar di kolom TTD).
Catatan: >300 gambar → lambat; naikkan `memory_limit` atau pakai Rekap PDF.

### 9. Views (Blade)

```
resources/views/
  layouts/app.blade.php
  auth/login.blade.php
  event/display.blade.php          // landscape proyektor + #qrcode + counter (polling /state)
  attendance/form.blade.php        // mobile-first max-w-md: radio kategori, divisi/instansi toggle,
                                   // telp, L/P, 2 checkbox, canvas + tombol ulangi, hidden signature
  attendance/success.blade.php
  attendance/closed.blade.php
  attendance/expired.blade.php     // "QR kedaluwarsa, scan ulang"
  admin/events/index.blade.php     // tabel event + form buat + Tampilkan/Peserta/Rekap/CSV/Toggle/Hapus
  admin/events/attendees.blade.php // cari + thumbnail TTD + hapus
  admin/events/rekap.blade.php     // tabel formal + gambar TTD, tombol Cetak/PDF
```

- Form: `new SignaturePad(canvas,{backgroundColor:'rgb(255,255,255)'})`, resize DPR,
  tolak `isEmpty()`, resize ke lebar 600px via canvas sementara → `toDataURL('image/png')`,
  disable tombol setelah klik pertama. **Tidak ada input upload.**

### 10. Penyimpanan File

```
storage/app/private/events/{slug}/signatures/{id}.png  // privat, tanpa symlink
storage/app/public/events/{slug}/logo.*                // publik via storage:link
```

Setup:

```bash
cp .env.example .env   # DB mysql/rapatku + ADMIN_EMAIL/PASSWORD
php artisan migrate --seed
php artisan storage:link   # hanya untuk logo
php artisan serve
```

### 11. Keamanan, Validasi & Data Pribadi

- CSRF semua form, XSS auto-escape Blade; cek `is_active` ganda GET+POST.
- Validasi MIME + ukuran TTD di server; rate limit `absen`; no register publik.
- TTD tidak pernah punya URL publik (akses tanpa login → redirect login, `text/html`).
- Set produksi: `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true` (HTTPS).
- PDP: data = nama, instansi, no HP, TTD. Form memuat kalimat persetujuan;
  tetapkan masa retensi + batasi pemilik akun admin; ikutkan `storage/app/private` dalam backup.

### 12. Status Verifikasi (06 Okt 2026, lokal :8099)

Login → buat event → `/state` token → form → POST → sukses, count 0→1;
file privat tersimpan; tanpa token → `expired`; nomor ganda ditolak;
TTD tanpa login → login page; hapus event → folder ikut terhapus. Data uji dibersihkan.

### 13. Fase Berikutnya (Opsional)

- Export `.xlsx` bergambar (§8.5), edit data peserta, undo hapus.
- Compile Tailwind Standalone CLI (`public/css/app.css` di-commit) untuk venue tanpa internet.
- Anti-titip tambahan (PIN layar / geolokasi kasar), rekap PDF server-side, PWA/kiosk.
