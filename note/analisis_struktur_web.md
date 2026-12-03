# Dokumen Analisis Struktur & Arsitektur Web "Rapatku"

> **Versi Dokumentasi:** 3.1 (As-Built & Hardened)  
> **Tanggal Pembaruan:** 3 Desember 2026  
> **Status Aplikasi:** Siap Produksi / Active Maintenance  
> **Studi Kasus:** Sistem Manajemen Rapat Formal, Absensi Berbasis QR, Tanda Tangan Digital, Dokumentasi Foto, dan Ekspor Rekap Kedinasan (BNN).

---

## 1. Ringkasan Eksekutif & Filosofi Sistem

**Rapatku** adalah platform web terpadu yang dirancang untuk mendigitalkan seluruh siklus penyelenggaraan rapat dan kegiatan kedinasan: mulai dari pembuatan agenda, penayangan QR statis per-event di layar proyektor rapat, pengisian kehadiran langsung oleh peserta melalui perangkat seluler (smartphone) tanpa antrean, penandatanganan digital via layar sentuh (canvas), pengarsipan dokumentasi visual acara, hingga pencetakan dokumen daftar hadir resmi ber-tanda tangan (PDF dan Excel).

### Prinsip Desain Kunci:
1. **Zero Friction for Attendees:** Peserta rapat (internal staf maupun mitra luar) tidak perlu mengunduh aplikasi khusus atau mendaftarkan akun. Cukup pindai QR di proyektor, isi formulir, goreskan tanda tangan, dan selesai.
2. **Kemandirian Infrastruktur (Offline-First Assets):** Seluruh pustaka eksternal (Tailwind CDN, QRCode.js, SignaturePad) disimpan secara lokal di dalam folder `public/js/`. Aplikasi dapat beroperasi lancar tanpa ketergantungan CDN internet publik.
3. **Privasi & Keamanan Berlapis (UU PDP):** Berkas tanda tangan digital disimpan di dalam storage privat (`storage/app/private`) dan hanya dapat diakses melalui enkapsulasi route admin terotentikasi.
4. **Kontrol Masa Berlaku QR & Auto-Close 24 Jam:** Menggunakan token QR statis per-event (dapat di-print/screenshot untuk rapat di luar kantor sesuai kebutuhan BNN) dengan mekanisme kunci cache atomik (*atomic lock*), penutupan absensi otomatis setelah 24 jam (`auto_close_at`), dan invalidasi penuh token cache saat absensi ditutup.
5. **Efisiensi Bandwidth & Performa Ringan:** Pemuatan aset telah dioptimalkan dengan kompresi otomatis (PHP GD), pemangkasan resolusi logo, dan *lazy loading* pada seluruh foto dokumentasi serta tanda tangan peserta.

---

## 2. Struktur Direktori Proyek

Berikut adalah peta struktur folder dan berkas proyek `rapatku`:

```text
rapatku/
├── app/
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── AdminAttendeeController.php   # Kelola data peserta, update, hapus, stream TTD privat
│   │   │   ├── AdminAuthController.php       # Autentikasi admin, throttle login, catat activity log
│   │   │   ├── AdminEmployeeController.php   # CRUD master pegawai BNN & bulk delete
│   │   │   ├── AdminEventController.php      # CRUD rapat, foto dokumentasi, settings logo/bg, export & ZIP TTD
│   │   │   ├── AdminLogController.php        # Audit trail aktivitas admin & login history
│   │   │   ├── AdminUserController.php       # CRUD akun admin, ubah role, reset password oleh Superadmin
│   │   │   ├── AttendanceController.php      # Alur publik absensi peserta, validasi token, simpan TTD
│   │   │   ├── Controller.php                # Base Laravel controller
│   │   │   └── EventController.php           # Tampilan proyektor (display QR)
│   │   └── Middleware/
│   │       ├── EnsureSuperAdmin.php          # Proteksi akses khusus Superadmin (403 jika admin biasa)
│   │       └── SecurityHeaders.php           # HTTP security headers (X-Frame-Options, nosniff, Referrer-Policy)
│   ├── Models/
│   │   ├── ActivityLog.php                   # Model log aktivitas sistem & riwayat audit
│   │   ├── Attendee.php                      # Model peserta rapat, normalisasi nomor telepon 628xxx, hierarchy_rank, UUID v7
│   │   ├── Category.php                      # Model kategori rapat (internal, eksternal, dll.)
│   │   ├── Employee.php                      # Model master data pegawai internal BNN
│   │   ├── Event.php                         # Model utama rapat/kegiatan, UUID v7, auto_close_at 24 jam, relasi foto & peserta
│   │   ├── EventPhoto.php                    # Model 5 slot foto dokumentasi kegiatan rapat
│   │   ├── Signatory.php                     # Model daftar pejabat penandatangan dokumen dinas
│   │   └── User.php                          # Model akun administrator
│   ├── Providers/
│   │   └── AppServiceProvider.php            # Rate limiter 'absen', view composer logo global, pagination
│   └── Services/
│       └── QrTokenService.php                # Layanan token QR per-event, cache lock & invalidasi saat tutup absen
├── bootstrap/
│   └── app.php                               # Konfigurasi middleware (SecurityHeaders, TRUSTED_PROXIES), exceptions, & routing
├── config/                                   # Konfigurasi aplikasi (auth, cache, database, filesystems, dll.)
├── database/
│   ├── factories/                            # Factory dummy data untuk pengujian
│   ├── migrations/                           # 22 berkas skema & data migrasi database (termasuk hierarchy_rank & auto_close_at)
│   └── seeders/                              # Database seeder (akun default superadmin, kategori awal)
├── note/                                     # Arsip dokumentasi arsitektur, audit, dan pedoman teknis
│   ├── analisis_struktur_web.md              # [Dokumen ini] Analisis arsitektur lengkap terkini
│   ├── architecture.md                       # Catatan rancangan awal sistem
│   ├── Architecture v2_ Sistem Absensi...    # Spesifikasi kebutuhan versi 2
│   ├── audit.md                              # Log audit keamanan dan pengujian performa
│   └── rate_limiter_dan_concurrency.md       # Catatan teknis pengamanan rate limit & race condition
├── public/
│   ├── images/                               # Aset visual default (logo BNN, placeholder default)
│   ├── js/
│   │   ├── qrcode.min.js                     # Pustaka QR Code client-side (offline)
│   │   ├── signature_pad.min.js              # Pustaka HTML5 Canvas digital signature (offline)
│   │   └── tailwindcdn.js                    # Pustaka Tailwind styling lokal (tanpa build step runtime)
│   ├── storage -> ../storage/app/public      # Symlink ke storage publik
│   ├── .htaccess                             # Konfigurasi Apache rewrite engine
│   └── index.php                             # Front controller entry point aplikasi
├── resources/
│   └── views/
│       ├── admin/
│       │   ├── events/
│       │   │   ├── index.blade.php           # Daftar rapat (tabel ringkas)
│       │   │   ├── show.blade.php            # Detail rapat, upload foto dokumentasi, tabel peserta
│       │   │   └── rekap.blade.php           # Halaman cetak daftar hadir resmi / PDF view
│       │   ├── logs/
│       │   │   └── index.blade.php           # Tampilan tabel audit trail log aktivitas & riwayat login
│       │   ├── dashboard.blade.php           # Dasbor admin utama, statistik, pencarian rapat, quick modal
│       │   └── settings.blade.php            # Kelola logo, background login, kategori, penandatangan, akun
│       ├── attendance/
│       │   ├── closed.blade.php              # Tampilan saat rapat dinonaktifkan / absensi ditutup
│       │   ├── expired.blade.php             # Tampilan saat token QR kedaluwarsa
│       │   ├── form.blade.php                # Formulir input data peserta & canvas tanda tangan jari
│       │   └── success.blade.php             # Halaman konfirmasi kehadiran berhasil tercatat
│       ├── auth/
│       │   └── login.blade.php               # Halaman login administrator dinamis (custom background)
│       ├── event/
│       │   └── display.blade.php             # Tampilan layar proyektor (QR statis per-event + live counter)
│       └── layouts/
│           ├── admin.blade.php               # Master layout panel administrasi (sidebar navigasi)
│           └── app.blade.php                 # Master layout halaman publik / formulir peserta
├── routes/
│   ├── console.php                           # Perintah artisan konsol khusus
│   └── web.php                               # Definisi seluruh rute aplikasi (publik & admin)
└── storage/
    ├── app/
    │   ├── private/events/{slug}/signatures/ # Penyimpanan file tanda tangan peserta (PRIVAT)
    │   └── public/                           # Penyimpanan berkas publik (foto dokumentasi, logo custom)
    ├── framework/                            # Cache compiled blade views, sessions, cache data
    └── logs/                                 # Log debug aplikasi (`laravel.log`)
```

---

## 3. Komponen Arsitektur Utama (MVC + Services)

```mermaid
flowchart TD
    subgraph Klien_Eksternal ["Pengguna & Perangkat"]
        Peserta["Peserta Rapat (Smartphone)"]
        Proyektor["Layar Proyektor Rapat"]
        AdminUser["Administrator (Laptop/PC)"]
    end

    subgraph Lapisan_Routing ["Routing & Middleware (routes/web.php)"]
        R_Guest["Rute Publik: /absen/{slug} (Throttle 'absen')"]
        R_Display["Rute Proyektor: /admin/events/{id}/display"]
        R_Admin["Rute Admin: /admin/* (Auth Middleware)"]
    end

    subgraph Lapisan_Kontroler ["Controllers & Services"]
        AttendanceCtrl["AttendanceController"]
        EventCtrl["EventController"]
        QrService["QrTokenService (Atomic Cache Lock)"]
        AdminEventCtrl["AdminEventController"]
        AdminAttendeeCtrl["AdminAttendeeController"]
        AdminLogCtrl["AdminLogController"]
    end

    subgraph Lapisan_Penyimpanan ["Database & File Storage"]
        DB[(MySQL / MariaDB)]
        CacheStorage[("Cache Database")]
        StoragePrivate[("Disk Private (TTD .png)")]
        StoragePublic[("Disk Public (Logo & Foto Dokumentasi)")]
    end

    Peserta -->|Scan & Isi Absen| R_Guest --> AttendanceCtrl
    Proyektor -->|Polling State 4s| R_Display --> EventCtrl
    AdminUser -->|Kelola Rapat & Aset| R_Admin --> AdminEventCtrl & AdminAttendeeCtrl & AdminLogCtrl

    AttendanceCtrl --> QrService
    EventCtrl --> QrService
    QrService <--> CacheStorage

    AttendanceCtrl --> DB
    AttendanceCtrl --> StoragePrivate

    AdminEventCtrl --> DB
    AdminEventCtrl --> StoragePublic
    AdminAttendeeCtrl --> DB
    AdminAttendeeCtrl --> StoragePrivate
    AdminLogCtrl --> DB
```

### 3.1 Kontroler (Controllers)
- **`AttendanceController`**: Menangani siklus hidup kehadiran peserta. Memvalidasi ketersediaan event (`is_active`), memverifikasi validitas token QR via `QrTokenService`, mencegah pengisian ganda berdasarkan kombinasi unik nomor telepon per rapat, melakukan decode gambar canvas Base64, dan menyimpannya ke disk privat.
- **`EventController`**: Mengatur tampilan layar proyektor rapat (`display.blade.php`) dan melayani request AJAX polling status (`/admin/events/{event}/state`) untuk memperbarui token QR dan menghitung jumlah kehadiran (*live counter*).
- **`AdminEventController`**: Pusat kendali agenda rapat. Mengatur pembuatan acara baru dengan generate slug otomatis, pencarian agenda, toggle status aktif/tutup, unggah foto dokumentasi (maks 5 foto), auto-resize & kompresi logo instansi via PHP GD, export CSV/Excel, serta kustomisasi background login.
- **`AdminAttendeeController`**: Mengelola daftar peserta terdaftar, pengubahan data nama/divisi/instansi, penghapusan data salah input, dan *streaming* aman gambar tanda tangan peserta dari disk privat ke panel admin.
- **`AdminUserController`**: Mengelola seluruh akun administrator sistem (tambah admin baru, penetapan peran Superadmin/Admin, reset password pengguna, dan penghapusan akun) dengan pengamanan anti *self-delete* dan pencegahan penghapusan Superadmin terakhir.
- **`AdminLogController`**: Menampilkan audit trail aktivitas sistem (riwayat login admin, tindakan CRUD penting, alamat IP, dan User Agent) serta fitur pembersihan log (*purge logs*), terproteksi khusus untuk Superadmin.
- **`AdminAuthController`**: Menangani proses otentikasi admin dengan rate-limiting ketat (maksimal 5 percobaan per menit) serta pencatatan otomatis ke tabel `activity_logs`.

### 3.2 Model & Relasi Data
1. **`Event`**:
   - Primary Key: `id` (bigint), didukung `uuid` (UUIDv7 string untuk identifikasi rute publik/admin).
   - Relasi: `hasMany(Attendee::class)`, `hasMany(EventPhoto::class)`.
   - Kolom Snapshot Penandatangan: `nama_penandatangan`, `jabatan_penandatangan`, `nip_penandatangan` agar dokumen rekap masa lalu tidak berubah meskipun data master pejabat diperbarui.
2. **`Attendee`**:
   - Relasi: `belongsTo(Event::class)`.
   - Menggunakan UUIDv7 untuk penyajian gambar tanda tangan (`/admin/attendees/{uuid}/signature`).
   - Normalisasi nomor telepon otomatis ke bentuk kanonis `628xxx` lewat `Attendee::normalizePhone()`: semua karakter non-digit dibuang, awalan `0` diganti `62`, awalan `8` ditambah `62` di depannya, dan hasil yang sudah berawalan `62` dipertahankan — sehingga `0813…`, `813…`, dan `+62813…` selalu tersimpan sebagai string yang sama. Validasi memakai pola `/^628\d{8,12}$/`.
3. **`EventPhoto`**:
   - Relasi: `belongsTo(Event::class)`.
   - Menyimpan metadata foto dokumentasi (`path`, `original_name`, `size`, `mime_type`, `sort_order`).
   - Aksesor ramah pengguna: `human_size` (KB/MB), `ext`, dan `is_portrait`.
4. **`Signatory`**:
   - Master data pejabat penandatangan dokumen (Nama, Jabatan, NIP/NRP, status aktif).
   - Dilengkapi *SoftDeletes* agar riwayat penandatangan tidak merusak integritas data lama.
5. **`Category`**:
   - Kategori rapat dinamis (misal: Rapat Internal, Rapat Koordinasi Mitra, Sosialisasi).
6. **`ActivityLog`**:
   - Mencatat setiap aktivitas krusial beserta konteks IP address, user agent, dan metadata JSON `properties`.

### 3.3 Layanan Khusus (Services)
- **`QrTokenService`**:
  - Mengelola token statis per-event yang disematkan pada QR Code. Token bersifat tahan lama sesuai keputusan BNN (QR boleh di-screenshot/dicetak), dengan masa berlaku `TOKEN_TTL = 86400` detik (24 jam).
  - Menggunakan `Cache::lock` atomik berdurasi 5 detik untuk mencegah *race condition* saat banyak klien merefresh layar proyektor secara bersamaan.
  - Menyimpan token aktif (`current`), token sebelumnya (`prev`), dan token cadangan (`prev2`). Saat token berganti setelah 24 jam, token lama dipindah ke `prev` (dan `prev` lama ke `prev2`) dan disimpan di cache selama 172800 detik (48 jam), dan `isTokenValid()` menerima ketiganya — jadi QR yang sudah terlanjur di-screenshot/dicetak sebelum pergantian tetap dapat dipakai selama absensi masih dibuka.
  - Batas akhirnya bukan token, melainkan sesi rapat itu sendiri: event membawa `auto_close_at` (diisi otomatis 24 jam sejak event dibuat/ diaktifkan) dan `Event::closeIfExpired()` menutup absensi (`is_active = false`) begitu batas itu lewat; pada saat yang sama `QrTokenService::invalidateTokens()` menghapus seluruh token (`current`, `prev`, `prev2`, penanda waktu) dari cache. `currentToken()` dan `isTokenValid()` memanggil pemeriksaan ini setiap kali diakses.

---

## 4. Skema Database & Relasi Tabel

Aplikasi menggunakan 7 tabel bisnis utama:

| Nama Tabel | Deskripsi | Kunci Utama / Unik | Indeks Penting |
|---|---|---|---|
| **`users`** | Akun administrator sistem | `id` (PK), `email` (Unique) | `email` |
| **`events`** | Agenda rapat dan konfigurasi sesi | `id` (PK), `uuid` (Unique), `slug` (Unique) | `uuid`, `slug`, `event_date`, `is_active` |
| **`attendees`** | Data kehadiran & tanda tangan peserta | `id` (PK), `uuid` (Unique), `(event_id, no_telp)` (Unique) | `event_id`, `uuid`, `created_at` |
| **`event_photos`** | Dokumentasi visual kegiatan (maks 5) | `id` (PK) | `event_id`, `sort_order` |
| **`categories`** | Master kategori agenda rapat | `id` (PK), `name` (Unique) | `name` |
| **`signatories`** | Master data pejabat penandatangan | `id` (PK) | `is_active`, `deleted_at` |
| **`activity_logs`** | Audit trail aktivitas & riwayat login | `id` (PK) | `user_id`, `activity`, `created_at` |

### Integritas Data & Aturan Penghapusan:
- Menghapus record pada `events` akan secara otomatis mengeksekusi `CASCADE DELETE` pada seluruh `attendees` dan `event_photos` terkait, sehingga database terbebas dari *orphan records*.
- Berkas fisik tanda tangan dan foto dokumentasi pada storage dibersihkan oleh controller saat aksi hapus dipicu.

---

## 5. Matriks Routing Lengkap (`routes/web.php`)

| Metode | URI | Nama Route | Kontroler & Aksi | Hak Akses |
|---|---|---|---|---|
| `GET` | `/` | - | Redirect ke `/login` | Publik |
| `GET` | `/login` | `login` | `AdminAuthController@showLogin` | Tamu |
| `POST` | `/login` | `login.post` | `AdminAuthController@login` (throttle: 5,1) | Tamu |
| `POST` | `/logout` | `logout` | `AdminAuthController@logout` | Admin |
| `GET` | `/absen/{slug}` | `absen.create` | `AttendanceController@create` | Peserta |
| `GET` | `/absen/{slug}/pegawai/search` | `absen.pegawai.search` | `AttendanceController@searchEmployee` (throttle: 60,1; wajib sesi `absen_ok.{slug}` yang sah, 403 bila tidak ada/kedaluwarsa) | Peserta (sudah scan QR) |
| `POST` | `/absen/{slug}` | `absen.store` | `AttendanceController@store` (throttle: absen) | Peserta |
| `GET` | `/absen/{slug}/sukses` | `absen.success` | `AttendanceController@success` | Peserta |
| `GET` | `/manifest.json` | `manifest` | `AdminEventController@manifest` | Publik / PWA |
| `GET` | `/admin` | `admin.dashboard` | `AdminEventController@dashboard` | Admin (Auth) |
| `GET` | `/admin/events` | `admin.events.index` | `AdminEventController@index` | Admin (Auth) |
| `POST` | `/admin/events` | `admin.events.store` | `AdminEventController@store` | Admin (Auth) |
| `GET` | `/admin/events/{event}` | `admin.events.show` | `AdminEventController@show` | Admin (Auth) |
| `PATCH` | `/admin/events/{event}/toggle` | `admin.events.toggle` | `AdminEventController@toggle` | Admin (Auth) |
| `DELETE` | `/admin/events/{event}` | `admin.events.destroy` | `AdminEventController@destroy` | Admin (Auth) |
| `GET` | `/admin/events/{event}/display` | `admin.events.display` | `EventController@display` | Admin (Auth) |
| `GET` | `/admin/events/{event}/state` | `admin.events.state` | `EventController@state` | Admin (Auth) |
| `GET` | `/admin/events/{event}/rekap` | `admin.events.rekap` | `AdminEventController@rekap` | Admin (Auth) |
| `POST` | `/admin/events/{event}/signatory`| `admin.events.signatory.update` | `AdminEventController@updateSignatorySnapshot` | Admin (Auth) |
| `GET` | `/admin/events/{event}/export-excel` | `admin.events.export-excel` | `AdminEventController@exportExcel` | Admin (Auth) |
| `POST` | `/admin/events/{event}/photos` | `admin.events.photos.store` | `AdminEventController@storePhoto` | Admin (Auth) |
| `DELETE` | `/admin/events/{event}/photos/{photo}` | `admin.events.photos.destroy` | `AdminEventController@destroyPhoto` | Admin (Auth) |
| `PUT` | `/admin/attendees/{attendee}` | `admin.attendees.update` | `AdminAttendeeController@update` | Admin (Auth) |
| `DELETE` | `/admin/attendees/{attendee}` | `admin.attendees.destroy` | `AdminAttendeeController@destroy` | Admin (Auth) |
| `GET` | `/admin/attendees/{attendee}/signature` | `admin.attendees.signature` | `AdminAttendeeController@signature` | Admin (Auth) |
| `GET` | `/admin/settings` | `admin.settings.index` | `AdminEventController@settings` | Admin & Superadmin |
| `POST` | `/admin/settings/password` | `admin.settings.password` | `AdminEventController@updatePassword` | Admin & Superadmin |
| `POST` | `/admin/settings/profile` | `admin.settings.profile` | `AdminEventController@updateProfile` | Admin & Superadmin |
| `POST` | `/admin/settings/users` | `admin.settings.users.store` | `AdminUserController@store` | **Superadmin Saja** |
| `PUT` | `/admin/settings/users/{user}` | `admin.settings.users.update` | `AdminUserController@update` | **Superadmin Saja** |
| `PUT` | `/admin/settings/users/{user}/password` | `admin.settings.users.password` | `AdminUserController@resetPassword` | **Superadmin Saja** |
| `DELETE` | `/admin/settings/users/{user}` | `admin.settings.users.destroy` | `AdminUserController@destroy` | **Superadmin Saja** |
| `POST` | `/admin/settings/categories` | `admin.settings.categories.store` | `AdminEventController@storeCategory` | **Superadmin Saja** |
| `PUT` | `/admin/settings/categories/{category}` | `admin.settings.categories.update` | `AdminEventController@updateCategory` | **Superadmin Saja** |
| `DELETE` | `/admin/settings/categories/{category}` | `admin.settings.categories.destroy` | `AdminEventController@destroyCategory` | **Superadmin Saja** |
| `POST` | `/admin/settings/signatories` | `admin.settings.signatories.store` | `AdminEventController@storeSignatory` | **Superadmin Saja** |
| `PUT` | `/admin/settings/signatories/{signatory}` | `admin.settings.signatories.update` | `AdminEventController@updateSignatory` | **Superadmin Saja** |
| `PATCH` | `/admin/settings/signatories/{signatory}/toggle` | `admin.settings.signatories.toggle` | `AdminEventController@toggleSignatory` | **Superadmin Saja** |
| `DELETE` | `/admin/settings/signatories/{signatory}` | `admin.settings.signatories.destroy` | `AdminEventController@destroySignatory` | **Superadmin Saja** |
| `POST` | `/admin/settings/logo` | `admin.settings.logo.update` | `AdminEventController@updateLogo` | **Superadmin Saja** |
| `DELETE` | `/admin/settings/logo` | `admin.settings.logo.destroy` | `AdminEventController@destroyLogo` | **Superadmin Saja** |
| `POST` | `/admin/settings/login-background` | `admin.settings.login-background.update` | `AdminEventController@updateLoginBackground` | **Superadmin Saja** |
| `DELETE` | `/admin/settings/login-background` | `admin.settings.login-background.destroy` | `AdminEventController@destroyLoginBackground` | **Superadmin Saja** |
| `GET` | `/admin/logs` | `admin.logs.index` | `AdminLogController@index` | **Superadmin Saja** |
| `DELETE` | `/admin/logs` | `admin.logs.destroy` | `AdminLogController@destroyAll` | **Superadmin Saja** |

---

## 6. Aspek Keamanan & Mitigasi Risiko

1. **Privasi Tanda Tangan Digital (Signature Encapsulation):**
   - Berkas tanda tangan disimpan pada folder `storage/app/private/events/{slug}/signatures/{id}.png`.
   - File ini **tidak memiliki URL publik** dan tidak terjangkau oleh direktori `public/storage`.
   - Hanya admin dengan sesi aktif yang dapat melihat gambar melalui route terproteksi `admin.attendees.signature`.
2. **Rate Limiting Bertingkat (Dual-Tier Throttle):**
   - Masalah umum sistem absensi pada satu ruangan rapat adalah seluruh peserta menggunakan satu koneksi Wi-Fi (IP publik yang sama). Jika limit IP ketat (misal 10 req/menit), peserta lain akan terblokir.
   - Solusi Rapatku:
     - **Limit per IP:** Dibuat longgar (**150 request / menit**) untuk mengakomodasi puluhan HP di satu jaringan Wi-Fi.
     - **Limit per Nomor Telepon:** Dibuat ketat (**3 request / menit**) untuk memblokir bot / pengisian formulir spam berulang dari individu yang sama.
3. **Pemberian Izin Berbasis Token & Session:**
   - Saat peserta memindai QR code (`/absen/{slug}?t={token}`), server memverifikasi token terhadap `QrTokenService` dan memastikan rapat masih aktif (`is_active` & belum melewati `auto_close_at`).
   - Jika sah, server menyematkan izin sesi (`absen_ok.{slug}`) berdurasi 20 menit (`AttendanceController::SESSION_TTL`), yang juga wajib dimiliki untuk mengakses endpoint autocomplete pegawai (`/absen/{slug}/pegawai/search`, dilindungi `throttle:60,1`).
   - Jika seseorang mencoba membuka link tanpa scan QR yang valid atau saat absensi sudah ditutup, akses ditolak dengan halaman `expired` atau `closed` (403).
4. **Proteksi Enumerasi ID via UUID & Security Headers:**
   - Parameter URL publik dan route admin menggunakan format UUIDv7 alih-alih ID numerik urut (`1, 2, 3`), mencegah pihak luar menebak URL rapat atau data peserta lain.
   - Middleware `SecurityHeaders` menyematkan `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, dan `Referrer-Policy: strict-origin-when-cross-origin`.
5. **Input Nomor Telepon Prefix `+62` Terkunci & Normalisasi Kanonis:**
   - Form absensi menyediakan kotak input menyatu dengan prefix `+62` terkunci, format strip lokal (`813-5884-5236`), serta normalisasi kanonis `628xxx` (`/^628\d{8,12}$/`) untuk deteksi duplikat lintas format.

---

## 7. Optimasi Performa & Penanganan Bottleneck

Berdasarkan audit teknis dan pemantauan log traffic, sejumlah optimasi krusial telah diterapkan:

1. **Kompresi & Resize Otomatis Logo Aplikasi:**
   - *Masalah Sebelumnya:* File logo yang diunggah berukuran **1.08 MB (1254x1254 px)** dimuat berulang kali untuk favicon dan sidebar icon (36x36 px), memakan waktu transfer 1–2 detik di jaringan lokal/tunnel.
   - *Solusi Terpasang:* Ditambahkan sistem kompresi otomatis berbasis PHP GD pada [AdminEventController.php](file:///d:/Dokumen%20Tugas%20Kuliah/portofolio/rapatku/rapatku/app/Http/Controllers/AdminEventController.php). Logo otomatis dipangkas maksimal ke **320x320 px** dengan kompresi PNG level 9. Ukuran berkas terpangkas drastis dari **1.080 KB menjadi 63 KB** (**turun 94%**), sehingga waktu muat menjadi instan (<50 ms).
2. **Penerapan Native Lazy Loading:**
   - Seluruh foto dokumentasi rapat (5 slot) dan gambar tanda tangan pada tabel peserta di [resources/views/admin/events/show.blade.php](file:///d:/Dokumen%20Tugas%20Kuliah/portofolio/rapatku/rapatku/resources/views/admin/events/show.blade.php) telah dilengkapi atribut `loading="lazy"`.
   - Browser tidak lagi mendownload belasan megabyte foto secara bersamaan saat pertama kali membuka halaman, menghemat kuota dan membebaskan antrean server built-in PHP.
3. **Pengurutan Hierarki & Ekspor Skala Besar (> 500 Peserta):**
   - Kolom terindeks `hierarchy_rank` pada tabel `attendees` mengurutkan peserta langsung di level SQL (`show()`, `rekap()`, `export()`, `exportExcel()`) tanpa sorting memori PHP.
   - Untuk rapat dengan peserta > 500 orang, UI menawarkan ekspor Excel data-only (tanpa Drawing gambar) + unduh arsip ZIP tanda tangan terautentikasi (`export-signatures-zip`).
4. **Pencegahan Double-Submit Form & Kompresi Aset:**
   - Tombol upload foto, tambah pegawai, dan submit absensi dilengkapi mekanisme *loading state* (`handleSingleSubmit`) untuk mencegah klik ganda saat koneksi lambat.
   - Ikon halaman absensi ditutup memakai aset WebP terkompresi (`public/images/iconsorry.webp`, 46,6 KB).

---

## 8. Panduan Pemeliharaan & Prosedur Operasional

### 8.1 Menjalankan Aplikasi Secara Lokal
```bash
# 1. Menjalankan web server lokal
php artisan serve --port=8000

# 2. (Opsional) Membuka tunnel untuk pengujian perangkat mobile
ngrok http 8000
```

### 8.2 Perintah Pemeliharaan Rutin (Artisan)
```bash
# Membersihkan seluruh cache saat memperbarui tampilan Blade
php artisan view:clear
php artisan cache:clear
php artisan config:clear

# Menautkan storage publik (wajib dieksekusi sekali di lingkungan baru)
php artisan storage:link

# Memeriksa status tabel migrasi
php artisan migrate:status
```

### 8.3 Pembersihan Berkas & Log
- Log aktivitas sistem dapat dibersihkan langsung oleh Administrator melalui tombol **"Kosongkan Semua Log"** di menu `/admin/logs`.
- Berkas tanda tangan digital tersimpan di `storage/app/private/events/`. Disarankan untuk melakukan *backup* folder ini secara berkala bersamaan dengan *dump* database MySQL.

---

*Dokumen ini disusun sebagai panduan teknis resmi arsitektur perangkat lunak Rapatku untuk keperluan portofolio, audit kode, dan pemeliharaan berkelanjutan.*
