# SRS — Software Requirements Specification
# Rapatku: Sistem Absensi Acara BNN Kota Surabaya

| | |
|---|---|
| **Status dokumen** | Berdasarkan implementasi saat ini (as-built) |
| **Berdasarkan implementasi per** | 3 Desember 2026 (commit `3f544f7`) |
| **Versi dokumen** | 1.0 — 3 Desember 2026 |
| **Format** | Mengikuti struktur umum IEEE 830 |
| **Bahasa** | Bahasa Indonesia |

Dokumen ini adalah spesifikasi kebutuhan perangkat lunak Rapatku **sebagaimana yang benar-benar terimplementasi di kode** pada tanggal di atas. Setiap kebutuhan fungsional di Bagian 3 telah diverifikasi ke `routes/web.php`, controller, model, dan migration di repo ini. Kebutuhan yang belum ada di kode tidak ditulis sebagai fitur — kebutuhan tersebut dipisah secara tegas di Bagian 6 sebagai kebutuhan masa depan.

---

## 1. Pendahuluan

### 1.1 Tujuan
Dokumen ini menjadi acuan tunggal kebutuhan Rapatku bagi pengembang, penguji (pegawai BNN selaku penguji non-developer), dan maintainer berikutnya: apa yang harus dilakukan sistem, untuk siapa, dengan batasan apa. Dokumen ini juga menjadi dasar pengujian penerimaan (acceptance) — fitur dianggap ada hanya bila tercantum di Bagian 3 dan dapat ditunjukkan di kode/aplikasi.

### 1.2 Ruang Lingkup Produk
Rapatku adalah aplikasi web absensi acara/rapat untuk BNN Kota Surabaya. Alur intinya:

1. Admin membuat rapat (event), lalu membuka halaman display yang menampilkan QR code di proyektor/layar ruangan.
2. Peserta memindai QR dengan ponsel, memperoleh sesi absensi singkat, mengisi form (data diri, jabatan, nomor HP, jenis kelamin), lalu **menggambar tanda tangan langsung dengan jari** di canvas web.
3. Admin mengelola peserta, mencetak rekap daftar hadir bertanda tangan penandatangan, dan mengekspor data (CSV, Excel, ZIP tanda tangan).

Sistem tidak menyediakan registrasi publik; seluruh akun pengelola dibuat oleh Superadmin.

### 1.3 Definisi dan Istilah
| Istilah | Arti |
|---|---|
| Event / rapat | Satu kegiatan absensi: judul, tanggal, kategori, tipe rapat, status aktif/tutup. Diidentifikasi `slug` dan `uuid`. |
| Tipe rapat | `internal` (khusus pegawai BNN) atau `eksternal` (terbuka untuk tamu luar). Menentukan pilihan kategori peserta yang tampil di form. |
| Peserta internal | Peserta dari pegawai BNN; dapat dipilih dari master pegawai atau diisi manual. |
| Peserta eksternal | Peserta dari instansi luar; wajib mengisi nama instansi. |
| Penandatangan (signatory) | Pejabat yang namanya tampil sebagai penandatangan pada rekap (mis. Kepala BNN Kota Surabaya). Master datanya dikelola Superadmin; tiap event menyimpan *snapshot*-nya. |
| `hierarchy_rank` | Angka urutan hierarki peserta yang dihitung otomatis di model `Attendee` (Kepala = 1, Kasubbag Umum = 2, pegawai internal lain = 3, eksternal = 4, tidak dikenal = 999). Dipakai untuk urutan tampil di halaman detail, rekap, dan export. |
| TTD | Tanda tangan peserta yang digambar dengan jari pada canvas (SignaturePad), tersimpan sebagai berkas PNG privat. |
| Sesi `absen_ok` | Penanda sesi browser peserta setelah memindai QR yang sah; berlaku 20 menit dan menjadi syarat submit form dan pencarian pegawai. |
| Token QR | String acak per event yang tersimpan di cache; URL QR memuat token ini. Token berlaku 24 jam dan token sebelumnya tetap diterima sampai 48 jam (lihat batasan di §2.4). |

### 1.4 Referensi
- `note/analisis_struktur_web.md` (v3.1) — acuan arsitektur & struktur as-built terkini.
- `note/desain_absensi_internal_eksternal.md` — desain form internal/eksternal beserta Status Implementasi per 3 Des 2026.
- `note/audit.md` (khususnya §8) — catatan keamanan dan penyelesaian temuan audit.
- Lampiran A di `note/analisis_struktur_web.md` — penjelasan rate limiter dan absensi serentak (semula dokumen tersendiri `note/rate_limiter_dan_concurrency.md`, digabungkan menjadi lampiran tersebut pada 3 Desember 2026).
- `note/arsip/arsitektur-awal-v2-dan-penyesuaian.md` — gabungan dokumen historis Architecture v2 dan architecture.md (ARSIP/SUPERSEDED; kedua file asal digabungkan pada 3 Desember 2026).

### 1.5 Ikhtisar
Bagian 2 memberi gambaran umum produk dan batasannya. Bagian 3 merinci kebutuhan fungsional berkode FR. Bagian 4 merinci kebutuhan non-fungsional berkode NFR. Bagian 5 merinci antarmuka dan entitas data. Bagian 6 mencatat kebutuhan yang **belum** terimplementasi. Lampiran memetakan FR ke dokumen sumbernya.

---

## 2. Deskripsi Umum

### 2.1 Perspektif Produk
Aplikasi web monolitik Laravel (server-rendered Blade) dengan satu server dan satu database. Tidak ada API publik dan tidak ada aplikasi mobile terpisah; peserta mengakses lewat browser ponsel melalui tautan hasil scan QR. Saat dokumen ini ditulis, aplikasi dijalankan lokal di laptop pengelola dan dibuka ke perangkat peserta melalui tunnel ngrok untuk pengujian.

### 2.2 Ringkasan Fungsi Utama
- Login admin tanpa registrasi publik, dengan pembatasan percobaan login.
- Pengelolaan rapat: buat, ubah status buka/tutup, hapus, kategori, tipe rapat, foto dokumentasi.
- Halaman display proyektor yang menampilkan QR dan jumlah peserta masuk.
- Form absensi publik berbasis sesi scan: data diri + TTD gambar jari.
- Master data pegawai dengan pencegahan duplikat, dan autocomplete pegawai pada form internal.
- Rekap daftar hadir siap cetak/PDF dengan snapshot penandatangan.
- Export daftar hadir: CSV, Excel (dengan gambar TTD atau mode data-only), ZIP berisi berkas TTD.
- Pengelolaan akun admin, kategori, penandatangan, logo, dan background login (khusus Superadmin).
- Log aktivitas admin dan riwayat login.

### 2.3 Aktor dan Karakteristik Pengguna
| Aktor | Hak dan karakteristik |
|---|---|
| **Superadmin** | Seluruh hak Admin, ditambah: kelola akun admin, kategori, master penandatangan, logo, background login, dan log aktivitas. Sistem wajib selalu menyisakan minimal satu Superadmin. |
| **Admin** | Kelola rapat, peserta, master pegawai, foto, rekap/export, pengaturan profil & password sendiri, dan membuka halaman display. |
| **Peserta** | Tanpa akun dan tanpa login. Mengakses form hanya melalui scan QR yang sah dan dalam masa sesi 20 menit. Umumnya memakai ponsel pribadi. |
| **Halaman Display/Proyektor** | Bukan aktor mandiri: halaman ini adalah route admin (`/admin/events/{event}/display`) yang dibuka admin yang sudah login, lalu ditampilkan di proyektor. Halaman menampilkan QR aktif dan jumlah peserta; saat absensi ditutup, token QR diinvalidasi. |

### 2.4 Batasan dan Asumsi yang Dikunci
Keputusan berikut adalah **keputusan pemilik produk/BNN** dan tidak boleh diubah oleh pengembang tanpa persetujuan:

1. **QR statis/tahan lama.** Token QR berlaku 24 jam (`TOKEN_TTL = 86400`), token generasi sebelumnya tetap diterima hingga 48 jam. QR **boleh di-screenshot dan dicetak** agar dapat ditempel/dibagikan sebelum acara. Konsekuensi yang diterima: perlindungan terhadap penyebaran tautan absensi bertumpu pada sesi `absen_ok` 20 menit, status aktif event, dan auto-close — bukan pada kerahasiaan QR.
2. **Auto-close 24 jam.** Event aktif otomatis ditutup 24 jam setelah dibuat (`auto_close_at`), dan penutupan menginvalidasi token QR.
3. **Deployment saat ini lokal.** Aplikasi berjalan di lingkungan lokal dan diakses via ngrok; `TRUSTED_PROXIES=127.0.0.1`. Checklist production (APP_ENV=production, APP_DEBUG=false, SESSION_SECURE_COOKIE=true, TRUSTED_PROXIES sesuai server) tercantum di README dan berlaku saat naik server.
4. **Bahasa antarmuka** seluruhnya Bahasa Indonesia.
5. **Nomor HP peserta diasumsikan nomor Indonesia**; form memakai prefix +62 terkunci tanpa pemilih negara.

---

## 3. Kebutuhan Fungsional

### 3.1 Autentikasi dan Manajemen Pengguna
| Kode | Kebutuhan |
|---|---|
| FR-01 | Sistem menyediakan login admin (email + password) **tanpa registrasi publik**. Percobaan login dibatasi `throttle:5,1` (maks 5 kali per menit). Login berhasil meregenerasi sesi; logout menginvalidasi sesi. Percobaan login gagal dan berhasil sama-sama tercatat di log aktivitas. |
| FR-02 | Setiap admin dapat mengganti passwordnya sendiri dengan memasukkan password saat ini. Password baru wajib mengikuti policy: minimal 8 karakter, mengandung huruf dan angka, dan cocok dengan konfirmasi. |
| FR-03 | Superadmin dapat menambah akun admin/superadmin baru (nama, email unik, role, password sesuai policy FR-02). |
| FR-04 | Superadmin dapat mengubah nama, email, dan role akun lain. |
| FR-05 | Superadmin dapat mereset password akun lain (sesuai policy FR-02) dan menghapus akun. |
| FR-06 | Sistem menolak penghapusan/penurunan role yang mengakibatkan tidak ada Superadmin tersisa, dan menolak admin menghapus/menurunkan akunnya sendiri yang sedang dipakai. |

### 3.2 Manajemen Event/Rapat
| Kode | Kebutuhan |
|---|---|
| FR-07 | Admin dapat membuat event dengan judul, tanggal, kategori, dan tipe rapat (`internal`/`eksternal`). Setiap event mendapat `slug` unik dan `uuid` unik, dan otomatis mendapat batas auto-close 24 jam bila berstatus aktif. |
| FR-08 | Admin dapat melihat dashboard berisi statistik jumlah event (total, aktif, ditutup, internal, eksternal) dan daftar event dengan pencarian, filter status (termasuk *upcoming*/*done* berdasarkan tanggal), serta saran pencarian (suggestions). |
| FR-09 | Admin dapat membuka/menutup absensi event secara manual (toggle). Event yang melewati `auto_close_at` tertutup otomatis saat diakses/diproses (`closeIfExpired`). |
| FR-10 | Admin dapat menghapus event; peserta dan foto terkait ikut terhapus sesuai relasi database. |
| FR-11 | Event dikaitkan ke salah satu kategori rapat yang tersedia; pengelolaan kategori (tambah/ubah/hapus) adalah hak Superadmin — lihat FR-38. Nama kategori unik. |
| FR-12 | Admin dapat mengunggah dan menghapus foto dokumentasi rapat pada suatu event. |
| FR-13 | Halaman display menampilkan QR berisi URL absensi + token event yang aktif beserta jumlah peserta yang sudah masuk; bila event tidak aktif, halaman tidak menerbitkan QR dan token diinvalidasi. |

### 3.3 QR dan Sesi Absensi
| Kode | Kebutuhan |
|---|---|
| FR-14 | URL absensi publik berbentuk `/absen/{slug}` dan hanya berfungsi penuh bila memuat token QR yang valid untuk event tersebut (`QrTokenService::isTokenValid`, perbandingan `hash_equals`). Token dibuat acak (`Str::random(24)`) dan tersimpan di cache database. |
| FR-15 | Scan QR yang sah membuat sesi `absen_ok.{slug}` pada browser peserta yang berlaku **20 menit** (`SESSION_TTL`). |
| FR-16 | Form absensi hanya dapat disubmit, dan pencarian pegawai hanya dapat dipakai, bila sesi `absen_ok` masih berlaku dan event berstatus aktif; di luar itu peserta diarahkan ke halaman kedaluwarsa/ditutup. Setelah absensi berhasil tersimpan, sesi `absen_ok` dihapus. |

### 3.4 Form Absensi Peserta
| Kode | Kebutuhan |
|---|---|
| FR-17 | Form memuat: nama lengkap (3–100 karakter), jabatan (wajib), jenis kelamin (wajib), nomor HP/WA (wajib), kategori peserta sesuai tipe rapat, dan TTD. Rapat internal mengunci kategori ke internal; rapat eksternal memberi pilihan internal/eksternal. Peserta internal wajib mengisi divisi; peserta eksternal wajib mengisi nama instansi. |
| FR-18 | Kolom nomor HP memakai prefix **+62 terkunci** (teks saja, tanpa pemilih negara dan tanpa bendera); pengguna hanya mengetik nomor lokal, yang otomatis terformat berkelompok dengan strip untuk keterbacaan. |
| FR-19 | Nomor HP dinormalkan di server ke bentuk kanonis `628xxx` oleh `Attendee::normalizePhone()` (awalan `0` diganti `62`, awalan `8` ditambah `62`) dan divalidasi dengan pola `/^628\d{8,12}$/`. |
| FR-20 | Sistem menolak absensi ganda untuk nomor yang sama pada event yang sama **lintas format penulisan** (berkat normalisasi FR-19 dan unique `(event_id, no_telp)`), dengan pesan ramah bahwa nomor sudah tercatat hadir. |
| FR-21 | Untuk peserta internal, form menyediakan autocomplete pencarian pegawai dari master data; memilih pegawai mengisi nama/jabatan/divisi. Bila `employee_id` yang dikirim tidak cocok namanya dengan master, server menyimpan `employee_id = null` dan peserta diperlakukan sebagai isian manual. |
| FR-22 | Endpoint autocomplete pegawai (`GET /absen/{slug}/pegawai/search`) wajib sesi `absen_ok` yang sah dan dibatasi `throttle:60,1`; tanpa sesi, respons 403 dan data pegawai tidak ditampilkan. |
| FR-23 | TTD digambar peserta pada canvas (SignaturePad) dan dikirim sebagai gambar; server memvalidasi berkas adalah PNG yang valid (`getimagesizefromstring`) dengan ukuran maks **2 MB**, lalu menyimpannya di disk privat. Submit absensi dibatasi rate limiter `absen` (lihat NFR-06). |

### 3.5 Master Pegawai
| Kode | Kebutuhan |
|---|---|
| FR-24 | Admin dapat menambah, mengubah, dan menghapus (termasuk hapus massal) data pegawai: nama lengkap, jabatan, divisi, jenis kelamin, status aktif. |
| FR-25 | Sistem mencegah pegawai duplikat melalui validasi dan unique constraint identitas `(nama_lengkap, jabatan, divisi)`; pelanggaran race di database ditangani menjadi pesan yang dapat dipahami. |
| FR-26 | Admin dapat mencari dan memfilter daftar pegawai (dengan pagination). |
| FR-27 | Menghapus pegawai tidak menghapus riwayat absensinya; `attendees.employee_id` menjadi null (`nullOnDelete`). |

### 3.6 Manajemen Peserta oleh Admin
| Kode | Kebutuhan |
|---|---|
| FR-28 | Admin dapat melihat daftar peserta per event dengan pencarian dan pagination, terurut menurut `hierarchy_rank` lalu urutan masuk. |
| FR-29 | Admin dapat mengubah data peserta dan menghapus peserta. |
| FR-30 | Admin dapat melihat TTD peserta melalui route khusus admin yang mensyaratkan login; berkas TTD tidak dapat diakses publik. |
| FR-31 | Detail event menampilkan statistik peserta (termasuk hitungan per jenis kelamin) dalam satu query agregat. |

### 3.7 Rekap dan Export
| Kode | Kebutuhan |
|---|---|
| FR-32 | Admin dapat membuka halaman rekap daftar hadir per event yang siap dicetak/disimpan sebagai PDF dari browser, menampilkan peserta terurut `hierarchy_rank`, beserta gambar TTD peserta. |
| FR-33 | Rekap menampilkan penandatangan berdasarkan **snapshot** penandatangan yang tersimpan pada event (bukan data master live), dan admin dapat memperbarui snapshot penandatangan suatu event. |
| FR-34 | Admin dapat mengekspor daftar hadir ke **CSV** secara streaming (`cursor()`), terurut `hierarchy_rank`, dengan sanitasi terhadap formula injection pada sel yang diawali karakter berbahaya. |
| FR-35 | Admin dapat mengekspor daftar hadir ke **Excel** dalam dua mode: lengkap dengan gambar TTD, atau mode `data_only` tanpa gambar untuk data besar. |
| FR-36 | Admin dapat mengekspor **ZIP** berisi berkas TTD seluruh peserta event (streaming dengan `cursor()`). Seluruh aksi export tercatat di log aktivitas. |

### 3.8 Penandatangan, Kategori, dan Pengaturan (Superadmin)
| Kode | Kebutuhan |
|---|---|
| FR-37 | Superadmin dapat mengelola master penandatangan: tambah, ubah, aktif/nonaktifkan, hapus. |
| FR-38 | Superadmin dapat mengelola kategori rapat (tambah, ubah, hapus). |
| FR-39 | Superadmin dapat mengganti dan menghapus logo aplikasi serta background halaman login. |
| FR-40 | Setiap admin dapat memperbarui profilnya sendiri (nama/email) melalui halaman pengaturan. |

### 3.9 Log Aktivitas
| Kode | Kebutuhan |
|---|---|
| FR-41 | Sistem mencatat aktivitas penting beserta pelaku, alamat IP, dan waktu: login/logout/login gagal, CRUD event, buka/tutup absensi, upload/hapus foto, perbarui snapshot penandatangan, CRUD peserta, CRUD pegawai, CRUD kategori, CRUD penandatangan, CRUD akun admin, ganti/reset password, ubah profil, export CSV/Excel/ZIP, serta penghapusan log. |
| FR-42 | Superadmin dapat melihat daftar log aktivitas (dengan pencarian dan pagination) dan menghapus seluruh riwayat log; penghapusan log itu sendiri tercatat. |

---

## 4. Kebutuhan Non-Fungsional

### 4.1 Keamanan
| Kode | Kebutuhan |
|---|---|
| NFR-01 | Seluruh route admin berada di balik middleware `auth`; fitur kelola akun, kategori, penandatangan, logo/background, dan log berada di balik middleware `superadmin` (403 bagi non-superadmin). Tidak ada registrasi publik. |
| NFR-02 | Seluruh form memakai proteksi CSRF bawaan Laravel; tidak ada pengecualian CSRF untuk route aplikasi. |
| NFR-03 | Output ke halaman di-escape (Blade `{{ }}` dan `escapeHtml()` pada konten yang dirender lewat `innerHTML`); parameter pencarian LIKE di-escape dari wildcard dengan `addcslashes($q, '%_\\')` di controller admin maupun endpoint publik. Query database memakai Eloquent/parameter binding (tidak ada interpolasi input ke SQL mentah). |
| NFR-04 | Setiap respons membawa security headers: `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin` (middleware `SecurityHeaders`). |
| NFR-05 | Berkas TTD disimpan di disk privat (`local`) dan hanya disajikan melalui route admin terautentikasi. Upload TTD divalidasi sisi server (PNG valid, maks 2 MB). |
| NFR-06 | Password disimpan ter-hash (bcrypt melalui `Hash::make`) dan tunduk pada policy FR-02. File `.env` tidak ter-commit; seeder menolak berjalan bila `ADMIN_PASSWORD` kosong (tidak ada password bawaan/fallback). |
| NFR-07 | Perbandingan token QR memakai `hash_equals` (tahan timing attack) dan token dibuat dari generator acak kriptografis. |

### 4.2 Rate Limiting dan Concurrency
| Kode | Kebutuhan |
|---|---|
| NFR-08 | Submit absensi dibatasi limiter ganda `absen` di `AppServiceProvider`: **150 permintaan/menit per alamat IP** dan **3 permintaan/menit per nomor telepon** (kunci nomor memakai hasil normalisasi kanonis). Kombinasi ini menampung absensi serentak satu venue (satu IP WiFi bersama) sambil menahan pengulangan per nomor. |
| NFR-09 | Login dibatasi 5 percobaan/menit (FR-01); autocomplete pegawai dibatasi 60 permintaan/menit (FR-22). |
| NFR-10 | Rotasi/pembuatan token QR dilindungi `Cache::lock` atomik agar tidak terjadi token ganda saat akses bersamaan. Penyimpanan absensi dibungkus transaksi database; tabrakan unique constraint (kode SQLSTATE 23000) diubah menjadi pesan duplikat yang ramah, bukan error 500. |

### 4.3 Performa
| Kode | Kebutuhan |
|---|---|
| NFR-11 | Daftar yang berpotensi panjang (peserta, pegawai, log, dashboard) memakai pagination. |
| NFR-12 | Pengurutan peserta memakai kolom tersimpan `hierarchy_rank` di level SQL (`orderBy('hierarchy_rank')`), bukan penghitungan ulang per baris di PHP, pada halaman detail, rekap, dan export. |
| NFR-13 | Export CSV dan ZIP diproses streaming dengan `cursor()` agar pemakaian memori tetap rendah pada data besar; mode Excel `data_only` tersedia sebagai jalur ringan. |
| NFR-14 | Cache aplikasi memakai store `database` (`CACHE_STORE=database`), termasuk penyimpanan token QR. |

### 4.4 Keandalan dan Integritas Data
| Kode | Kebutuhan |
|---|---|
| NFR-15 | Integritas dijaga constraint database: `events.slug` unik, `events.uuid` dan `attendees.uuid` unik, `categories.name` unik, `users.email` unik, `(event_id, no_telp)` unik pada attendees, dan `(nama_lengkap, jabatan, divisi)` unik pada employees. |
| NFR-16 | Relasi foreign key: peserta terhapus mengikuti event-nya (`cascadeOnDelete`); penghapusan pegawai dan pengguna men-null-kan referensinya (`nullOnDelete`) agar riwayat tetap utuh. |
| NFR-17 | Data lama nomor HP peserta telah dinormalkan ke bentuk kanonis melalui migration data (`2026_12_02_000002`), sehingga anti-duplikat lintas format berlaku juga untuk data historis. |

### 4.5 Usabilitas dan Portabilitas
| Kode | Kebutuhan |
|---|---|
| NFR-18 | Seluruh antarmuka berbahasa Indonesia, termasuk pesan validasi dan pesan error. |
| NFR-19 | Form absensi dirancang untuk ponsel peserta (input mode telepon, canvas TTD yang dapat digambar dengan jari, alur satu halaman). |
| NFR-20 | Aplikasi tidak mensyaratkan Node.js di server produksi (aset CSS/JS disajikan sebagai berkas lokal/CDN sesuai implementasi saat ini) dan berjalan pada PHP 8.2 + MySQL/MariaDB. |

---

## 5. Kebutuhan Antarmuka dan Data

### 5.1 Antarmuka Perangkat Lunak
| Komponen | Kebutuhan (terverifikasi dari `composer.json` dan konfigurasi) |
|---|---|
| Bahasa & framework | PHP `^8.2`, Laravel Framework `^12.0` |
| Tampilan | Blade server-rendered; Tailwind melalui berkas lokal; SignaturePad untuk canvas TTD |
| Database | MySQL/MariaDB (database `rapatku`); pengujian memakai SQLite in-memory |
| Cache | Store `database` |
| Berkas | Disk `public` untuk logo/foto acara; disk `local` (privat) untuk TTD |
| Eksternal saat ini | Tunnel ngrok untuk akses perangkat peserta pada pengujian lokal; tidak ada integrasi API pihak ketiga pada alur inti |

### 5.2 Entitas Data Utama
| Entitas (tabel) | Isi pokok |
|---|---|
| `users` | Akun pengelola: nama, email unik, password ter-hash, `role` (`admin`/`superadmin`) |
| `events` | Rapat: `uuid`, `slug` unik, judul, tanggal, kategori, `tipe_rapat`, status aktif, `auto_close_at`, snapshot penandatangan |
| `attendees` | Peserta: relasi event, `employee_id` (nullable), nama, jabatan, divisi/instansi (snapshot), nomor HP kanonis, jenis kelamin, `hierarchy_rank`, path TTD |
| `employees` | Master pegawai: nama lengkap, jabatan, divisi, jenis kelamin, status aktif; identitas unik gabungan |
| `categories` | Kategori rapat: nama unik |
| `signatories` | Master penandatangan: nama, jabatan, status aktif |
| `activity_logs` | Log aktivitas: pelaku (nullable), jenis aktivitas, deskripsi, IP, user-agent, properti tambahan |
| `event_photos` | Foto dokumentasi per event: path berkas dan nama asli |

---

## 6. Kebutuhan yang BELUM Terimplementasi (Masa Depan)

Butir berikut berasal dari dokumen desain dan **belum ada di kode** per 3 Desember 2026. Butir ini dicatat sebagai kebutuhan terencana — bukan fitur yang dapat diuji hari ini:

| Kode | Kebutuhan terencana | Sumber |
|---|---|---|
| FUT-01 | Kolom `is_verified` pada peserta beserta alur verifikasi admin: penandaan peserta isian manual sebagai "belum terverifikasi", filter "perlu verifikasi", dan aksi verifikasi oleh admin. | Desain internal/eksternal §4.2, §8.2 |
| FUT-02 | Unique constraint `(event_id, employee_id)` agar satu pegawai tidak tercatat dua kali pada event yang sama melalui jalur master pegawai. | Desain internal/eksternal (Status Implementasi) |
| FUT-03 | Snapshot `nip` pada tabel attendees (mengikuti penambahan kolom NIP pada master pegawai, yang saat ini juga belum ada). | Desain internal/eksternal §6.1 |
| FUT-04 | Kolom `kategori_peserta` pada events sebagai penanda kategori peserta di level event. | Desain internal/eksternal §6.3/§13 |

---

## Lampiran A — Matriks Ketertelusuran

| Kelompok kebutuhan | Dokumen sumber utama |
|---|---|
| FR-01 s.d. FR-06 (autentikasi & pengguna) | analisis_struktur_web.md §3.1, §6; audit.md §8 |
| FR-07 s.d. FR-13 (event & display) | analisis_struktur_web.md §3, §5 |
| FR-14 s.d. FR-16 (QR & sesi) | analisis_struktur_web.md §3.3; audit.md §8 (auto-close & invalidasi token) |
| FR-17 s.d. FR-23 (form absensi) | desain_absensi_internal_eksternal.md; analisis_struktur_web.md §6.5; audit.md §8 (proteksi pencarian pegawai, +62 kanonis) |
| FR-24 s.d. FR-27 (master pegawai) | desain_absensi_internal_eksternal.md (Status Implementasi); analisis_struktur_web.md §4 |
| FR-28 s.d. FR-31 (peserta) | analisis_struktur_web.md §3.1, §7 (hierarchy_rank) |
| FR-32 s.d. FR-36 (rekap & export) | analisis_struktur_web.md §3.1, §7; audit.md §8 |
| FR-37 s.d. FR-40 (penandatangan & pengaturan) | analisis_struktur_web.md §5 |
| FR-41 s.d. FR-42 (log aktivitas) | audit.md §8 (kelengkapan ActivityLog); analisis_struktur_web.md §6 |
| NFR-01 s.d. NFR-07 (keamanan) | audit.md §8; analisis_struktur_web.md §6 |
| NFR-08 s.d. NFR-10 (rate limit & concurrency) | Lampiran A di analisis_struktur_web.md; `AppServiceProvider` |
| NFR-11 s.d. NFR-14 (performa) | analisis_struktur_web.md §7 |
| NFR-15 s.d. NFR-17 (integritas data) | analisis_struktur_web.md §4; migration repo |
| FUT-01 s.d. FUT-04 (masa depan) | desain_absensi_internal_eksternal.md (Status Implementasi — Belum dikerjakan) |

---

*Dokumen ini hidup mengikuti kode: bila implementasi berubah, perbarui versi dan tanggal di header, dan sesuaikan butir FR/NFR yang terdampak.*
