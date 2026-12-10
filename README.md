<p align="center">
  <img src="public/images/logo.svg" alt="Logo LMS" width="150">
</p>

<h1 align="center">LMS</h1>

<p align="center">
  <strong>Legal Management System</strong><br>
  Arsip dokumen legal perusahaan: aplikasi Laravel 13, PHP 8.3+, Filament 5, Livewire 4,
  dan SQLite. File disimpan secara privat di S3-compatible storage.
</p>

LMS menyediakan dua jalur penggunaan:

- **Panel Filament** di `/admin` untuk tim legal dan admin: arsip dokumen, pengajuan dokumen, data master, pengaturan WhatsApp, dan hak akses. Alamat `/` dialihkan ke panel ini. Login memakai email dan kata sandi, atau tanpa password lewat `/phone-login` (WhatsApp) dan `/email-login` (email).
- **Form pengajuan publik** di `/pengajuan` untuk pengaju dari divisi lain tanpa login: mengirim pengajuan dokumen, mengecek status di `/pengajuan/cek`, dan menindaklanjuti pengajuan lewat tautan status `/pengajuan/{token}`.

Di luar kedua jalur itu ada halaman operator `/horizon` dan `/log-viewer` (dijaga permission) serta health check `/up`.

Bahasa utama aplikasi adalah Bahasa Indonesia (locale `id`); zona waktu aplikasi adalah `UTC`, sedangkan status masa berlaku, filter, dashboard, dan pengingat memakai hari kalender `Asia/Jakarta`.

> [!IMPORTANT]
> Form `/pengajuan` terbuka tanpa login, dan tautan status `/pengajuan/{token}` adalah satu-satunya otorisasi pengaju: siapa pun yang memegang tautan itu dapat melihat status, mengunduh draft, soft file, dan scan, mengunggah soft file, menulis alasan keterlambatan, dan mengirim revisi. File dokumen legal harus tetap privat: jangan memakai `FILESYSTEM_DISK=public`, karena file di disk itu dapat dibuka siapa saja tanpa login lewat `/storage/...` setelah `php artisan storage:link`.

## Daftar isi

- [Tujuan dan scope](#tujuan-dan-scope)
- [Fitur utama](#fitur-utama)
- [Role dan hak akses](#role-dan-hak-akses)
- [Cara kerja aplikasi](#cara-kerja-aplikasi)
- [Arsitektur](#arsitektur)
- [Tech stack](#tech-stack)
- [Persiapan development](#persiapan-development)
- [Konfigurasi environment](#konfigurasi-environment)
- [Menjalankan aplikasi](#menjalankan-aplikasi)
- [WhatsApp dan scheduler](#whatsapp-dan-scheduler)
- [Riwayat dan batas pencatatan](#riwayat-dan-batas-pencatatan)
- [UAT dummy dan pemeriksaan produksi](#uat-dummy-dan-pemeriksaan-produksi)
- [Workflow development](#workflow-development)
- [Testing dan quality check](#testing-dan-quality-check)
- [Batasan dan technical debt](#batasan-dan-technical-debt)
- [Troubleshooting](#troubleshooting)

## Tujuan dan scope

LMS adalah arsip dokumen legal perusahaan. Setiap dokumen disimpan bersama seluruh versi filenya, masa berlakunya dipantau, dan PIC-nya diingatkan lewat WhatsApp sebelum dokumen berakhir. Pengajuan dokumen dari divisi lain diproses tim legal di aplikasi yang sama, mulai dari pemeriksaan sampai scan dokumen bertanda tangan masuk arsip.

### Termasuk dalam scope

- Panel Filament di `/admin` dengan menu Dasbor, Dokumen, Pengajuan Dokumen, Badan Usaha, Jenis Dokumen, User, Hak Akses, Pengaturan WhatsApp, Log Pengingat, Riwayat Penghapusan, dan Panduan.
- Arsip dokumen: unggah file, versi immutable, status masa berlaku, pencarian, filter, tampilan tabel/grid, dan ekspor Excel.
- Impor dokumen lama dari satu file Excel dan satu atau lebih ZIP di `/admin/documents/import`.
- Pengajuan dokumen lewat form publik `/pengajuan` atau dari panel: pemeriksaan, draft, soft file bertanda tangan, penyerahan dokumen fisik, lalu scan yang masuk arsip.
- Pengingat dan notifikasi WhatsApp lewat WagHub: masa berlaku dokumen, status pengajuan, pengajuan yang belum diperiksa, soft file yang belum diunggah, dan dokumen fisik yang terlambat.
- Login panel dengan email dan kata sandi, kode OTP WhatsApp di `/phone-login`, dan kode OTP atau magic link email di `/email-login`.
- Hak akses per resource lewat Filament Shield, aksi **Masuk sebagai**, nonaktifkan user dengan alih tugas, tempat sampah (soft delete), dan Riwayat Penghapusan.
- Halaman **Panduan** di `/admin/panduan` berisi video dan langkah per fitur.
- Command terjadwal (`lms:send-reminders`, `lms:send-request-reminders`, `lms:send-request-notifications`, pembersihan kode OTP dan file sementara) dan command operasional (`lms:check-production`, `lms:reorganize-files`).
- Horizon di `/horizon` dan Log Viewer di `/log-viewer` untuk akun yang memegang permission-nya, serta health check Laravel di `/up`.

### Di luar scope implementasi saat ini

- Tanda tangan digital (e-sign). Draft dicetak, ditandatangani, dan dicap di luar aplikasi; yang diunggah adalah soft file (scan atau foto) dokumen bertanda tangan.
- OCR dan pencarian isi dokumen. Pencarian hanya membaca data dokumen: judul, nomor, pihak lawan, badan usaha, dan nama file.
- Registrasi mandiri dan reset password di panel. Keduanya dimatikan; akun dibuat admin.
- REST API. Repositori ini hanya punya `routes/web.php` dan `routes/console.php`.
- Notifikasi email. Email hanya dipakai untuk login; pengingat dan notifikasi pengajuan dikirim lewat WhatsApp, dan hasil impor atau ekspor lewat ikon lonceng panel.
- Integrasi dengan sistem eksternal selain WagHub, storage S3-compatible, dan mailer untuk login email.
- Pipeline CI/CD, image container, atau skrip deploy. `.github/workflows` hanya berisi penjaga pull request `staging` ke `main`.

## Fitur utama

Ketersediaan modul pada setiap jalur saat ini:

| Modul | Panel `/admin` | Publik `/pengajuan` | Keterangan |
|---|:---:|:---:|---|
| Data master | Ya | Tidak | Master perusahaan (menu **Badan Usaha**) dan jenis dokumen; jadwal hari pengingat diatur sekali di Pengaturan WhatsApp dan berlaku untuk semua jenis dokumen bermasa berlaku |
| Arsip dokumen | Ya | Tidak | Tampilan dokumen tabel/grid, pencarian dan filter perusahaan, jenis, status, PIC, pihak lawan, tanggal berakhir, serta format file |
| Pencarian global | Ya | Tidak | Berdasarkan judul, nomor dokumen, dan perusahaan |
| Versi dan tempat sampah | Ya | Tidak | Versi file immutable; unggah versi baru mempertahankan file lama. Penghapusan dokumen memakai soft delete (tempat sampah); hanya super admin yang dapat memulihkan atau menghapus permanen |
| Masa berlaku | Ya | Tidak | Status masa berlaku, dashboard, dan pengingat WhatsApp WagHub |
| Riwayat aktivitas | Ya | Tidak | Pada detail dokumen: unggah, versi baru, perubahan informasi, permintaan unduhan, pratinjau, penghapusan, pemulihan, dan pengalihan PIC |
| Hak akses | Ya | Tidak | Per resource melalui Filament Shield |
| Pengajuan dokumen | Ya | Ya | Form publik tanpa login atau menu **Pengajuan Dokumen**; tim legal memeriksa, mengeluarkan draft, menerima dokumen fisik, lalu mengunggah scan yang masuk arsip |
| Status pengajuan | Ya | Ya | Pengaju memantau lewat tautan status atau `/pengajuan/cek`; tim legal lewat tab **Perlu tindakan saya** dan filter Tahap |
| Impor dokumen lama | Ya | Tidak | Satu Excel dan satu atau lebih ZIP; diperiksa dulu tanpa menyimpan, lalu diimpor di antrean |
| Ekspor Excel | Ya | Tidak | Mengikuti pencarian dan filter yang aktif; di atas 1000 baris dibuat di antrean dan tautannya dikirim ke ikon lonceng |
| Pengaturan WhatsApp | Ya | Tidak | Jadwal, isi pesan, pesan uji, riwayat pengiriman, dan kirim ulang pesan yang gagal; Log Pengingat mencatat pengingat masa berlaku |
| User | Ya | Tidak | Nonaktifkan user dengan alih tugas ke pengganti dan aksi **Masuk sebagai** |
| Panduan | Ya | Tidak | Video dan langkah per fitur di `/admin/panduan` |
| Login tanpa password | `/phone-login`, `/email-login` | Tidak | Tombolnya tampil di halaman login bila WagHub atau mailer sudah diatur |

## Role dan hak akses

Hak akses ditentukan permission Filament Shield yang dipegang role, diatur di menu **Hak Akses**, lalu diperiksa policy di [`app/Policies`](app/Policies). Satu-satunya role bawaan adalah `super_admin`, yang dibuat `PermissionSeeder`; role lain dibuat sendiri di menu Hak Akses. Kode hanya membaca nama role `super_admin`; akses role lain sepenuhnya mengikuti permission-nya.

User hanya dapat masuk panel bila aktif, tidak berada di tempat sampah, dan memegang minimal satu role atau permission (`User::canAccessPanel()`).

### Akun dan seeder

```bash
php artisan db:seed --no-interaction
php artisan make:filament-user --panel=admin
```

`db:seed` aman dijalankan ulang dan berisi:

| Seeder | Isi |
|---|---|
| `PermissionSeeder` | Semua permission yang dicek policy (`app/Policies`) ditambah custom permission di `config/filament-shield.php`; role `super_admin` mendapat semuanya. Cukup jalankan seeder ini saja untuk instalasi yang sudah berisi data: `php artisan db:seed --class=PermissionSeeder --no-interaction`. |
| `DocumentTypeSeeder` | Tiga jenis dokumen awal. Jenis yang sudah ada tidak diubah. |
| `ReminderTemplateSeeder` | Pengaturan pengingat global contoh, hanya di `local`/`testing`. |
| `DummyAccountSeeder` | Hanya di `APP_ENV=local`: satu akun per role, email `{nama-role tanpa awalan dummy_}@test.com` (misalnya `legal@test.com`, `super-admin@test.com`) dan kata sandi `DummyAccountSeeder::PASSWORD`. Menolak berjalan di production. |

`make:filament-user` meminta nama, email, dan password secara interaktif. Setelah mengetahui ID pengguna, jalankan `php artisan shield:super-admin --user=ID --panel=admin --no-interaction` untuk memberi pengguna itu role `super_admin` beserta semua permission yang tersedia. Di instalasi yang sudah berjalan, atur permission baru melalui menu Hak Akses sesuai kebutuhan.

Di luar `local`, `db:seed` tidak membuat akun apa pun, jadi akun pertama selalu dibuat dengan `make:filament-user` dan `shield:super-admin`.

Di `local`, `DummyAccountSeeder` membuat enam role dasar berikut, lalu satu akun untuk setiap role yang ada di database, termasuk `super_admin` dan role buatan sendiri:

| Role | Email | Permission |
|---|---|---|
| `dummy_legal` | `legal@test.com` | Lihat, buat, ubah, dan hapus dokumen; lihat badan usaha, jenis dokumen, Log Pengingat, dan Pengaturan WhatsApp; lihat semua pengajuan dan memeriksanya; `receive_reminder` |
| `dummy_viewer` | `viewer@test.com` | Lihat dokumen |
| `dummy_pemeriksa` | `pemeriksa@test.com` | Lihat dan buat dokumen; lihat dan periksa pengajuan |
| `dummy_penyetuju` | `penyetuju@test.com` | Lihat dan buat dokumen; lihat semua pengajuan; `Approve:DocumentRequest` |
| `dummy_koordinator` | `koordinator@test.com` | Lihat dokumen; lihat semua pengajuan; `ReceiveEscalation:DocumentRequest` |
| `dummy_pengaju` | `pengaju@test.com` | Lihat, buat, dan ubah pengajuan |

Nomor WhatsApp akun dummy dikosongkan agar pesan tidak sampai ke nomor sungguhan. Isi `LMS_DUMMY_PHONE` di `.env` dengan nomor sendiri bila ingin menguji pengiriman.

### Permission

`ViewAny:Document` mengizinkan daftar/pencarian; `View:Document` mengizinkan detail, riwayat, pratinjau, dan unduhan. `Create:Document`, `Update:Document`, dan `Delete:Document` mengatur perubahan. Log Pengingat hanya memakai `ViewAny:ReminderLog` dan `View:ReminderLog`. `receive_reminder` menentukan penerima cadangan jika PIC tidak memiliki nomor WhatsApp valid. Isi nomor melalui menu profil. Horizon dan Log Laravel memiliki permission tersendiri (lihat [Horizon dan Log Laravel](#horizon-dan-log-laravel)).

Permission di luar aksi resource didaftarkan di `custom_permissions` pada `config/filament-shield.php`:

| Permission | Dipakai untuk |
|---|---|
| `ViewAll:DocumentRequest` | Melihat semua pengajuan. Tanpa permission ini user hanya melihat pengajuan miliknya dan pengajuan yang ia pegang sebagai PIC; pemegang `Review:DocumentRequest` juga melihat pengajuan yang ditugaskan kepadanya, yang belum punya pemeriksa, serta yang berstatus Menunggu Tanda Tangan, Menunggu Dokumen Fisik, Scanning, Selesai, atau Dibatalkan |
| `Review:DocumentRequest` | Staff Legal: Periksa, Proses Drafting, Revisi, Tolak, Keluarkan Draft, dan Batalkan. Bersama `Create:Document` juga Fisik Diterima dan Unggah Scan & Selesaikan |
| `ReceiveEscalation:DocumentRequest` | Koordinator yang ikut dikabari bila dokumen fisik belum diterima sampai hari ke-22 setelah soft file masuk |
| `Approve:DocumentRequest` | Tidak dipakai; sisa tahap persetujuan lama |
| `receive_reminder` | Penerima cadangan pengingat masa berlaku |
| `View:Horizon`, `View:LogViewer`, `Download:LogViewer`, `Delete:LogViewer` | Horizon dan Log Laravel |

Pembatasan akses resource tetap berlaku di produksi; tidak ada bypass otomatis untuk role tanpa permission. Pengecualiannya pulihkan, hapus permanen, dan Riwayat Penghapusan, yang hanya terbuka untuk role `super_admin`. Role `super_admin` sendiri tidak punya jalan pintas di Gate (`super_admin.define_via_gate` bernilai `false` di `config/filament-shield.php`); aksesnya penuh karena `PermissionSeeder` memberinya semua permission.

### Masuk sebagai

Aksi **Masuk sebagai** di tabel User dan di halaman Edit user hanya untuk akun aktif yang memegang permission `Impersonate:User`; secara bawaan hanya `super_admin`. Akun yang bisa dimasuki harus memenuhi semua syarat berikut: (1) bukan super admin; (2) bisa membuka panel; (3) semua permission akun itu juga dimiliki pelaku (super admin lolos syarat ini). Setiap mulai dan akhir sesi dicatat di log aplikasi (`Impersonation started.` / `Impersonation ended.`) beserta ID pelaku, ID akun yang dimasuki, dan alamat IP. Tombol **Kembali ke akun saya** menolak pelaku yang akunnya sudah dihapus, dinonaktifkan, atau kehilangan permission-nya, lalu mengakhiri sesi. Semua tindakan selama sesi itu tercatat atas nama akun yang dimasuki.

### Horizon dan Log Laravel

| Halaman | Isi |
|---|---|
| `/horizon` | Antrean Redis: job yang berjalan, gagal, dan metriknya. |
| `/log-viewer` | Isi file log di `storage/logs`. |

- **Akses:** hanya untuk akun aktif yang memegang permission `View:Horizon` / `View:LogViewer`; unduh dan hapus log juga butuh `Download:LogViewer` / `Delete:LogViewer`. Role `super_admin` memegang keempatnya secara bawaan. Tautannya ada di grup **Sistem** pada sidebar panel.
- **Path:** path Horizon bisa diubah lewat `HORIZON_PATH`. Log Viewer selalu di `/log-viewer` dan bisa dimatikan dengan `LOG_VIEWER_ENABLED=false`.
- **Server:** Horizon hanya memproses koneksi `redis`; dengan `QUEUE_CONNECTION=database` jalankan `php artisan queue:work`.

## Cara kerja aplikasi

```mermaid
flowchart TD
    Pengaju["Pengaju: form publik /pengajuan atau menu Pengajuan Dokumen"] --> Diperiksa["Menunggu Diperiksa, lalu Sedang Diperiksa"]
    Diperiksa --> Drafting["Proses Drafting"]
    Diperiksa -.-> Revisi["Perlu Revisi atau Ditolak"]
    Drafting --> TandaTangan["Menunggu Tanda Tangan"]
    TandaTangan --> Fisik["Menunggu Dokumen Fisik"]
    Fisik --> Scanning["Scanning"]
    Scanning --> Selesai["Selesai: scan diarsipkan sebagai dokumen"]
    Legal["Tim legal: Tambah Dokumen atau Impor"] --> Arsip["Dokumen dengan versi aktif"]
    Selesai --> Arsip
    Arsip --> MasaBerlaku["Status masa berlaku dari versi aktif"]
    MasaBerlaku --> Pengingat["lms:send-reminders setiap hari 08.00 Asia/Jakarta"]
    Pengingat --> WhatsApp["WhatsApp ke PIC lewat WagHub"]
    WhatsApp --> VersiBaru["Perpanjang atau Unggah Versi Baru"]
    VersiBaru --> Arsip
```

### 1. Unggah dokumen dan versi

1. User dengan `Create:Document` membuka **Dokumen → Tambah Dokumen**, memilih badan usaha, jenis dokumen, dan PIC, mengisi judul, lalu mengunggah file. Nomor dokumen, pihak lawan, tanggal terbit, dan catatan boleh kosong; tanggal berakhir wajib bila jenis dokumennya memiliki masa berlaku.
2. `Document::archive()` menyimpan dokumen dan versi 1 dalam satu transaksi database, menaruh file di disk `FILESYSTEM_DISK`, dan mencatat aktivitas "Dokumen diunggah". Bila transaksi gagal, file yang sudah tersimpan dihapus kembali.
3. File diperbarui lewat **Unggah Versi Baru** atau **Perpanjang** di halaman detail dokumen (butuh `Update:Document`; catatan perubahan wajib). `Document::appendVersion()` menjadikan versi lama arsip dan versi baru sebagai versi aktif. **Perpanjang** mengisi tanggal dan catatan dari versi aktif untuk diperiksa ulang sebelum disimpan.
4. `DocumentVersion` dan `DocumentActivity` menolak perubahan dan penghapusan lewat Eloquent, sehingga versi lama dan riwayat aktivitas tidak berubah.
5. Unduhan dan pratinjau melewati `GET /admin/documents/{document}/download`, yang memeriksa `View:Document`. File di disk ber-driver S3 diberikan sebagai redirect ke signed URL; file di disk lokal dikirim langsung oleh aplikasi. Pratinjau hanya tersedia untuk PDF, JPG, dan PNG. Versi lama diunduh dari tab **Riwayat Versi**.

Halaman **Impor Dokumen Lama** (`/admin/documents/import`, butuh `Create:Document`) berjalan dalam empat langkah: unduh template, unggah satu Excel (`.xlsx`) dan hingga 10 ZIP, periksa, lalu impor. Pemeriksaan tidak menyimpan apa pun. Baris yang lolos diimpor di antrean per 20 baris memakai `Document::archive()`, dan hasilnya dikabarkan lewat ikon lonceng. Dokumen dengan badan usaha, jenis, dan nomor yang sama (atau judul yang sama bila nomor kosong) dilewati, sehingga impor ulang aman. Satu impor dibatasi `LMS_IMPORT_MAX_ROWS` baris dan `LMS_IMPORT_MAX_ZIP_KB` per ZIP. File sementaranya disimpan di disk `local` pada folder `imports/` dan dibersihkan setelah 24 jam.

Tombol **Ekspor Excel** di daftar dokumen mengikuti pencarian dan filter yang aktif. Sampai `LMS_EXPORT_DIRECT_MAX_ROWS` baris file langsung diunduh; di atas itu file dibuat di antrean, lalu tautan unduhnya dikirim ke ikon lonceng dan berlaku 24 jam untuk user yang memintanya.

### 2. Status masa berlaku dan pengingat

- Status dihitung dari tanggal berakhir versi aktif: **Aktif**, **Segera Berakhir**, **Kedaluwarsa**, atau **Tanpa Masa Berlaku** (jenis dokumen tanpa masa berlaku atau versi tanpa tanggal berakhir).
- Dokumen berstatus Segera Berakhir bila tanggal berakhirnya masuk jendela hari terjauh pada jadwal pengingat. Bila jadwal kosong atau nonaktif, jendelanya 30 hari.
- Status masa berlaku, filter, dashboard, dan pengingat menggunakan hari kalender Asia/Jakarta, sementara timestamp database mengikuti zona aplikasi.
- Jadwal pengingat diatur di **Pengaturan WhatsApp**: diulang setiap beberapa hari sejak sekian hari sebelum berakhir, atau pada hari-hari yang dipilih sendiri, dengan pilihan tambahan hari setelah kedaluwarsa.
- `lms:send-reminders` berjalan setiap hari pukul 08.00 Asia/Jakarta. Untuk setiap dokumen, command memilih jadwal terdekat yang sudah tercapai, sehingga jadwal yang terlewat tetap dikirim satu kali. Penerima, retry, dan idempotensi dijelaskan di [Pengingat masa berlaku dokumen](#pengingat-masa-berlaku-dokumen).
- Dasbor menampilkan peringatan **Perlu Perhatian: Pengingat WhatsApp** (jadwal belum aktif, PIC tanpa nomor WhatsApp valid, PIC nonaktif, atau pengingat gagal), kartu **Masa Berlaku Dokumen**, daftar **Berakhir dalam 30 Hari**, dan rekap **Dokumen Berakhir per Badan Usaha**.

### 3. Pengajuan dokumen

Status pengajuan: Draf, Menunggu Diperiksa, Sedang Diperiksa, Proses Drafting, Perlu Revisi, Menunggu Tanda Tangan, Menunggu Dokumen Fisik, Scanning, Selesai, Ditolak, dan Dibatalkan.

1. **Pengajuan masuk.** Pengaju mengisi form publik `/pengajuan`: nama, nomor WhatsApp, divisi, badan usaha, jenis dokumen, judul, keperluan, dan dokumen pendukung, ditambah isian dan lampiran yang diatur per jenis dokumen. Pengajuan langsung berstatus Menunggu Diperiksa dan mendapat tautan status bertoken. User panel dengan `Create:DocumentRequest` membuatnya dari **Pengajuan Dokumen → Tambah Pengajuan** sebagai Draf, lalu menekan **Ajukan**.
2. **Pemeriksaan.** Staff Legal (pemegang `Review:DocumentRequest`) menekan **Periksa**, lalu **Proses Drafting**. Bila belum sesuai, **Revisi** mengembalikan pengajuan ke pengaju dan **Tolak** menghentikannya; keduanya wajib disertai catatan. Sebelum draft keluar, aksi ini hanya untuk pemeriksa yang ditunjuk (atau Staff Legal mana pun bila pemeriksa belum ditunjuk) dan super admin.
3. **Draft dan tanda tangan.** **Keluarkan Draft** mengunggah draft dan memindahkan pengajuan ke Menunggu Tanda Tangan. Pengaju mengunduh draft, menandatanganinya di luar aplikasi, lalu mengunggah soft file bertanda tangan; Staff Legal juga dapat mengunggahkannya. Tenggatnya 14 hari sejak draft pertama keluar, dan lewat tenggat pengaju diingatkan satu kali. Draft boleh diganti selama soft file belum masuk.
4. **Dokumen fisik.** Setelah soft file masuk, status menjadi Menunggu Dokumen Fisik dan dokumen asli harus diserahkan dalam 7 hari kalender. Pengingat keterlambatan dikirim ke pengaju pada hari ke-8, ke-15, dan ke-22 sejak soft file masuk; tim legal ikut dikabari mulai hari ke-15 dan koordinator pada hari ke-22. Pengaju dapat menulis alasan keterlambatan, yang hanya dicatat dan tidak memperpanjang batas.
5. **Selesai.** **Fisik Diterima** memindahkan pengajuan ke Scanning, juga bila soft file belum diunggah. **Unggah Scan & Selesaikan** menyimpan scan, mengarsipkannya sebagai dokumen baru versi 1 lewat `Document::archive()`, dan menandai pengajuan Selesai. Kedua aksi butuh `Review:DocumentRequest` dan `Create:Document`.
6. **Batalkan.** Staff Legal dapat membatalkan pengajuan berstatus Proses Drafting, Perlu Revisi, Menunggu Tanda Tangan, atau Menunggu Dokumen Fisik dengan alasan wajib.

Setiap perubahan status memasukkan notifikasi WhatsApp ke tabel `document_request_notifications` untuk pengaju, PIC, atau tim legal sesuai tahapnya; tahap Scanning tidak mengirim pesan. Pesan dikirim segera setelah request selesai, dan yang belum diterima WagHub dicoba lagi oleh `lms:send-request-notifications` setiap menit, paling banyak 5 percobaan dengan jeda 5 menit.

Halaman status pengaju menampilkan tiga tahap (Diserahkan, Diproses, Selesai) dan riwayat tanpa nama staf. Di `/pengajuan/cek`, pengaju yang kehilangan tautan memasukkan nomor pengajuan dan nomor WhatsApp-nya; halaman itu hanya menampilkan status.

Rute publik dibatasi rate limit: kirim pengajuan 5 kali per 10 menit per IP; revisi, unggah soft file, dan alasan keterlambatan 5 kali per 10 menit per IP dan token; halaman status dan unduhan berkas 60 kali per menit per IP dan token; cek status 6 kali per menit per IP serta 10 kali per jam per nomor WhatsApp dan per nomor pengajuan.

### 4. Login

- Email dan kata sandi di `/admin/login`.
- Kode OTP WhatsApp di `/phone-login` dan kode OTP atau magic link email di `/email-login`. Aturan kode, batas percobaan, dan syarat user ada di [Login tanpa password (WhatsApp dan email)](#login-tanpa-password-whatsapp-dan-email).
- Semua cara login hanya menerima user yang lolos `User::canAccessPanel()`.
- Registrasi mandiri dan reset password panel dimatikan. Halaman profil dipakai untuk mengubah nama, email, nomor WhatsApp, dan kata sandi.
- Tamu yang membuka halaman terlindungi dialihkan ke halaman login panel.

### 5. Hapus, tempat sampah, dan nonaktifkan user

- Dokumen, badan usaha, jenis dokumen, user, dan pengajuan memakai soft delete. **Hapus** memindahkan data ke tempat sampah dan butuh permission `Delete:*` atau `DeleteAny:*`; **Pulihkan** dan **Hapus permanen** hanya untuk super admin. Semua jalur melewati `TrashManager`, dan setiap tindakan tercatat di **Riwayat Penghapusan** (tabel `trash_logs`).
- Dokumen yang dihapus menghentikan pengingat masa berlakunya dan filenya tidak ikut terhapus; setelah dipulihkan, pengingatnya berjalan lagi.
- Hapus permanen ditolak selama data masih dipakai data aktif.
- **Nonaktifkan** user (butuh `Update:User`) mengalihkan dokumen, pengajuan berjalan, dan pengaturan jenis dokumen miliknya ke pengganti yang dipilih, memutus sesinya, dan menolak loginnya. Role dan permission-nya tetap tersimpan sehingga user bisa diaktifkan kembali. Menghapus user aktif menjalankan alur yang sama sebelum user masuk tempat sampah.

> [!WARNING]
> **Hapus permanen** tidak bisa dibatalkan. Untuk dokumen, semua versi beserta filenya, riwayat aktivitas, dan log pengingat ikut dihapus. Untuk pengajuan, berkasnya (lampiran, draft, soft file, dan scan) ikut dihapus, sedangkan dokumen arsip hasil pengajuan tidak. Menghapus permanen badan usaha atau jenis dokumen ikut menghapus permanen dokumen dan pengajuan di tempat sampah yang memakainya.

## Arsitektur

```mermaid
flowchart LR
    Staf["Browser staf"] --> Panel["Panel Filament /admin"]
    Staf --> LoginOtp["Login OTP: /phone-login dan /email-login"]
    Pengaju["Browser pengaju"] --> FormPublik["Form publik /pengajuan"]
    Panel --> App["Aplikasi Laravel: policy, model, service"]
    LoginOtp --> App
    FormPublik --> App
    App --> Database[("SQLite: data, session, cache, antrean")]
    App --> DiskDokumen[("Disk dokumen sesuai FILESYSTEM_DISK")]
    App --> DiskLokal[("Disk local: berkas pengajuan, impor, ekspor")]
    Scheduler["Scheduler: schedule:run setiap menit"] --> Command["Command lms:send-reminders dan lainnya"]
    Command --> App
    Worker["Queue worker: queue:work"] --> Job["Job impor dan ekspor"]
    Job --> App
    App --> WagHub["WagHub: pesan WhatsApp"]
    App --> Mailer["Mailer: email login"]
```

- Panel dan halaman login OTP dirender Filament dan Livewire. Form pengajuan publik adalah Blade biasa dengan `public/css/request-form.css` dan `public/js/request-form.js`, di luar Vite.
- Pengingat masa berlaku dikirim langsung oleh `lms:send-reminders`. Notifikasi pengajuan dikirim setelah request selesai dan diulang oleh scheduler. Antrean hanya dipakai untuk pemeriksaan dan impor dokumen serta ekspor Excel yang besar.
- Dengan `.env.example`, satu database SQLite menyimpan data aplikasi, session, cache, lock, dan antrean.
- Email hanya dipakai untuk login (`EmailLoginMail`) dan dikirim langsung, tanpa antrean.

### Peta source code

| Lokasi | Tanggung jawab |
|---|---|
| `app/Filament/Resources` | Resource panel: `Documents` (termasuk halaman impor serta tab Riwayat Versi dan Riwayat Aktivitas), `DocumentRequests`, `Companies`, `DocumentTypes`, `Users`, `ReminderTemplates` (Pengaturan WhatsApp dan riwayat pengiriman), `ReminderLogs`, `TrashLogs` |
| `app/Filament/Pages` | `Panduan` |
| `app/Filament/Widgets` | Widget dasbor: peringatan pengingat, pengajuan menunggu tindakan, tempat sampah, status masa berlaku, dokumen yang segera berakhir, dan rekap per badan usaha |
| `app/Filament/Auth` | Halaman login OTP WhatsApp dan email (`Pages/PhoneLogin`, `Pages/EmailLogin`) serta `EditProfile` |
| `app/Filament/Concerns` | Aksi tempat sampah (`TrashActions`) dan helper halaman |
| `app/Http/Controllers` | Form dan status pengajuan publik, unduhan dokumen, lampiran dan berkas pengajuan, unduhan ekspor, video panduan |
| `app/Http/Middleware` | `EnsureImpersonatorMayReturn`, penjaga tombol Kembali ke akun saya |
| `app/Models` | Model Eloquent, termasuk aturan versi (`Document`), alur pengajuan (`DocumentRequest`), pengaturan pengingat (`ReminderTemplate`), dan trait `Concerns/Trashable` |
| `app/Policies` | Authorization per resource |
| `app/Services` | WagHub dan pengingat (`WaghubService`, `DocumentReminderSender`, `DocumentRequestNotifier`, `DocumentRequestReminderSender`, `HandoverReminderSender`), OTP login, impor dan ekspor, penamaan file (`StorageFileName`), `UserDeactivator`, dan `Trash/` (`TrashManager` beserta handler per jenis data) |
| `app/Jobs` | Job antrean: `CheckDocumentImport`, `ProcessDocumentImport`, `ExportDocuments` |
| `app/Console/Commands` | `lms:send-reminders`, `lms:send-request-notifications`, `lms:send-request-reminders`, `lms:check-production`, `lms:reorganize-files` |
| `app/Mail` | `EmailLoginMail` |
| `app/Support` | `ObservabilityAccess`, `AuditedImpersonateManager`, `ActiveReference`, `StorageFailure`, `FileSize` |
| `app/Providers` | `AdminPanelProvider` (panel dan navigasi), `AppServiceProvider` (rate limit, log impersonasi), `HorizonServiceProvider` |
| `config/lms.php` | Jam dan zona pengingat, batas unggah, impor, dan ekspor, masa berlaku signed URL, tipe file |
| `config/filament-shield.php`, `config/services.php`, `config/mekaya.php` | Custom permission, WagHub dan login email, logo dan favicon panel |
| `database/migrations` | Evolusi schema dan pemberian permission ke `super_admin` |
| `database/seeders`, `database/factories` | Seeder data awal dan factory model untuk test |
| `routes/web.php` | Redirect `/`, login tanpa password, unduhan, dan form pengajuan publik |
| `routes/console.php` | Jadwal scheduler serta command `lms:clean-import-files` dan `lms:clean-export-files` |
| `bootstrap/app.php` | Routing, health check `/up`, dan redirect tamu ke login panel |
| `resources/views` | Blade form publik (`requests/`), halaman Filament custom, email login, dan halaman error |
| `resources/css` | Tema panel (`app.css`) dan CSS dokumen (`documents-browser.css`) |
| `resources/videos/panduan` | Video dan poster halaman Panduan |
| `public/css`, `public/js` | `request-form.css` dan `request-form.js` untuk form publik |
| `public/css/filament`, `public/js/filament`, `public/fonts/filament` | Aset Filament terbitan `php artisan filament:assets` |
| `lang/` | Terjemahan Indonesia |
| `tests` | Test PHPUnit |
| `docs/superpowers` | Rancangan dan rencana implementasi alur tanda tangan serta tempat sampah, ditulis saat fitur dibuat |
| [`prd.md`](prd.md) | PRD dan riwayat pekerjaan; sebagian isinya tidak lagi sesuai kode |
| `.github/workflows/pr-to-main.yml` | Penjaga pull request `staging` ke `main` |
| [`AGENTS.md`](AGENTS.md), `CLAUDE.md`, `.claude/skills`, `.agents/skills`, `.mcp.json` | Panduan, skill, dan konfigurasi MCP untuk agen AI, dibuat Laravel Boost dari `boost.json`; perbarui dengan `php artisan boost:update` |

## Tech stack

| Komponen | Teknologi |
|---|---|
| Backend | PHP 8.3+ (`^8.3`), Laravel 13 |
| Admin UI | Filament 5, Livewire 4, Mekaya Theme (`kungfufafa/mekaya-theme`) |
| Plugin panel | Filament Shield, Impersonate |
| Frontend build | Vite 8, Tailwind CSS 4 |
| Database | SQLite (default `.env.example`); SQLite in-memory untuk test |
| Filesystem | Disk `s3` (default `.env.example`), `local`, atau `public`; lampiran pengajuan selalu di disk `local` |
| Authorization | Filament Shield 4, Spatie Permission 8 |
| Notifikasi | Mail + WhatsApp (WagHub `WAG_URL` / `WAG_TOKEN`) |
| Queue | Antrean `database` (default `.env.example`); Laravel Horizon 5 bila memakai Redis |
| Observability | Horizon di `/horizon`, [opcodesio/log-viewer](https://github.com/opcodesio/log-viewer) di `/log-viewer` |
| Test | PHPUnit 12 / `php artisan test` |
| Formatter | Laravel Pint |

## Persiapan development

### Prasyarat

- Git.
- PHP 8.3 atau lebih baru (`composer.json` menulis `^8.3`).
- Composer 2.
- Node.js 20.19+ atau 22.12+ (Vite 8).
- SQLite sebagai database (default `.env.example`).
- Bucket S3 privat bila `FILESYSTEM_DISK=s3`.
- Redis dengan extension `redis` (phpredis) diperlukan jika menjalankan Horizon.
- Queue worker: pengingat harian dikirim langsung oleh command, tanpa antrean. Impor dokumen dan ekspor Excel di atas 1000 baris (`LMS_EXPORT_DIRECT_MAX_ROWS`) berjalan di antrean, jadi worker harus hidup: `php artisan queue:work` untuk `QUEUE_CONNECTION=database` (default `.env.example`), sedangkan Horizon hanya memproses koneksi `redis`.
- Extension PHP: `dom`, `fileinfo`, `iconv`, `intl`, `mbstring`, `openssl`, `pcntl`, `pdo_sqlite`, `posix`, `simplexml`, `xmlreader`, dan `zip`; `pcntl` dan `posix` diminta Laravel Horizon.

WagHub, mailer, dan Redis bersifat opsional untuk menjalankan panel dasar. Tanpa bucket S3, set `FILESYSTEM_DISK=local` agar file dokumen disimpan di `storage/app/private`.

### Clone dan dependency

```bash
git clone https://github.com/oceanspacedev/lms-web.git
cd lms-web
git switch staging

composer install
npm install
cp .env.example .env
php artisan key:generate --no-interaction
npm run build
php artisan filament:assets --no-interaction
```

Salin `.env.example` ke `.env` (PowerShell: `Copy-Item .env.example .env`). `composer install` memasang versi yang dikunci `composer.lock`, termasuk tema `kungfufafa/mekaya-theme` dari repositori Git yang tercantum di `composer.json`. Jalankan `composer install` sebelum `npm run build`, karena Vite ikut membangun CSS dan JS tema dari folder `vendor/`.

### Konfigurasi database

`.env.example` memakai SQLite (`DB_CONNECTION=sqlite`) dengan file `database/database.sqlite`. Buat file kosong `database/database.sqlite` jika belum tersedia, lalu jalankan migrasi:

```bash
php artisan migrate --no-interaction
```

Dengan `.env.example`, session, cache, dan antrean juga disimpan di database ini: `SESSION_DRIVER`, `CACHE_STORE`, dan `QUEUE_CONNECTION` bernilai `database`.

> [!WARNING]
> Jangan menimpa `.env` atau database instalasi yang sudah berjalan. Jangan menjalankan `php artisan migrate:fresh`, `migrate:refresh`, atau `db:wipe` pada database yang berisi data: perintah itu menghapus tabel beserta isinya.

Setelah migrasi, isi data awal dan buat akun pertama dengan langkah di [Akun dan seeder](#akun-dan-seeder).

## Konfigurasi environment

Daftar berikut mengikuti [`.env.example`](.env.example). Kredensial hanya di `.env`, yang tidak ikut Git.

| Variabel | Wajib | Fungsi |
|---|:---:|---|
| `APP_KEY` | Ya | Kunci enkripsi Laravel; dibuat dengan `php artisan key:generate --no-interaction` |
| `APP_NAME` | Tidak | Nama aplikasi di form publik, pesan OTP, dan email login; default `LMS Legal`. Nama cookie session serta prefix cache, Redis, dan Horizon diturunkan dari nilai ini |
| `APP_ENV` / `APP_DEBUG` | Ya | Environment dan debug; `.env.example` berisi `local` dan `true` |
| `APP_URL` | Ya | Base URL, termasuk tautan di pesan WhatsApp dan magic link email; `.env.example` berisi `http://localhost:8000` |
| `APP_LOCALE` / `APP_FALLBACK_LOCALE` | Tidak | Bahasa aplikasi; `.env.example` berisi `id` dan `en` |
| `LOG_CHANNEL` / `LOG_STACK` / `LOG_LEVEL` | Tidak | `.env.example` memakai `stack` dengan channel `daily` dan level `info`; file log ada di `storage/logs` |
| `DB_CONNECTION` | Ya | Default `sqlite` dengan file `database/database.sqlite` |
| `SESSION_DRIVER` / `SESSION_LIFETIME` | Ya / Tidak | Session di database; masa berlaku `43200` menit (30 hari) |
| `SESSION_SECURE_COOKIE` / `SESSION_HTTP_ONLY` | Produksi | Harus `true` di produksi dan diperiksa `lms:check-production`; tidak ada di `.env.example`. `SESSION_HTTP_ONLY` bawaannya sudah `true` |
| `CACHE_STORE` | Ya | Default `database`; dipakai juga untuk lock scheduler, lock pengiriman, dan rate limit |
| `QUEUE_CONNECTION` | Ya | Default `database`; worker: `php artisan queue:work`. Horizon hanya memproses koneksi `redis` |
| `FILESYSTEM_DISK` | Ya | Disk file dokumen: `s3` (isi `.env.example`), `local`, atau `public`; lihat penjelasan di bawah tabel |
| `AWS_ACCESS_KEY_ID` / `AWS_SECRET_ACCESS_KEY` / `AWS_DEFAULT_REGION` / `AWS_BUCKET` | Untuk S3 | Kredensial, region, dan bucket disk `s3` |
| `AWS_ENDPOINT` / `AWS_URL` / `AWS_USE_PATH_STYLE_ENDPOINT` | Untuk S3-compatible | Endpoint, base URL bucket, dan path-style (`true` di `.env.example`) |
| `AWS_VERIFY_SSL` | Tidak | Verifikasi sertifikat storage; default `true`. Hanya dibaca saat `APP_ENV=local`; di environment lain verifikasi selalu aktif |
| `AWS_CONNECT_TIMEOUT` | Tidak | Batas waktu menyambung ke storage; default `10` detik |
| `LMS_MAX_UPLOAD_SIZE_KB` | Tidak | Batas ukuran satu file; default `20480` (20 MB) |
| `LMS_IMPORT_MAX_ROWS` | Tidak | Batas baris Excel per impor, juga batas jumlah file di dalam ZIP; default `200` |
| `LMS_IMPORT_MAX_ZIP_KB` | Tidak | Batas ukuran satu ZIP dan total isi ZIP setelah diekstrak; default `512000` |
| `LMS_EXPORT_DIRECT_MAX_ROWS` | Tidak | Batas baris ekspor Excel yang langsung diunduh; default `1000`; tidak ada di `.env.example` |
| `WAG_URL` / `WAG_TOKEN` | Untuk WhatsApp | Alamat dan token WagHub; `.env.example` mengosongkan token |
| `LMS_REMINDER_MAX_ATTEMPTS` | Tidak | Batas percobaan kirim satu pengingat masa berlaku; default `3` |
| `MAIL_*` | Untuk email | Mailer dan identitas pengirim; `.env.example` berisi `MAIL_MAILER=log` |
| `EMAIL_LOGIN_EXPIRES_IN` | Tidak | Masa berlaku kode dan magic link login email; default `600` detik, minimal `60` |
| `REDIS_CLIENT` / `REDIS_HOST` / `REDIS_PASSWORD` / `REDIS_PORT` | Untuk Horizon | Koneksi Redis; `.env.example` berisi `phpredis`, `127.0.0.1`, `null`, dan `6379` |
| `HORIZON_PATH` | Tidak | Path halaman Horizon; default `horizon` |
| `LOG_VIEWER_ENABLED` | Tidak | `false` mematikan Log Viewer; default `true` |
| `LOG_VIEWER_PATH` | Tidak | Ada di `.env.example` tetapi tidak dibaca; Log Viewer selalu di `/log-viewer` |
| `DEBUGBAR_ENABLED` | Produksi | Harus `false` di produksi dan diperiksa `lms:check-production`; tidak ada di `.env.example` |
| `LMS_DUMMY_PHONE` | Tidak | Nomor WhatsApp akun dummy `DummyAccountSeeder`; tidak ada di `.env.example` |

Isi `.env` untuk aplikasi dan storage:

```dotenv
APP_NAME="LMS Legal"
APP_URL=http://127.0.0.1:8000
APP_LOCALE=id
DB_CONNECTION=sqlite
FILESYSTEM_DISK=s3
AWS_ACCESS_KEY_ID=
AWS_SECRET_ACCESS_KEY=
AWS_DEFAULT_REGION=us-east-1
AWS_BUCKET=lms
AWS_ENDPOINT=https://storage.example.com
AWS_USE_PATH_STYLE_ENDPOINT=true
AWS_VERIFY_SSL=true
LMS_MAX_UPLOAD_SIZE_KB=20480
```

**Disk penyimpanan.** File dokumen disimpan ke disk yang dipilih lewat `FILESYSTEM_DISK`: `s3` (bucket S3, unduh lewat signed URL), `local` (`storage/app/private`, dikirim aplikasi setelah cek izin), atau `public` (`storage/app/public`, **dapat dibuka siapa saja tanpa login** lewat `/storage/...` setelah `php artisan storage:link`, jangan dipakai untuk dokumen legal). Setiap versi mencatat disk penyimpanannya, jadi mengganti `FILESYSTEM_DISK` hanya memengaruhi upload berikutnya dan file lama tetap diunduh dari disk asalnya. Bucket harus menolak akses publik. Signed URL berlaku lima menit.

**Penamaan file.** Di setiap disk, file disusun satu folder per jenis dokumen dengan nama `{badan-usaha}_{jenis-dokumen}_{nomor-dokumen}_{judul}_dok{id}-v{versi}_{yyyymmdd-hhmmss}.{ext}` (waktu upload WIB; bagian kosong dilewati, tiap bagian maksimal 50 karakter), misalnya `perjanjian-kerja-sama/pt-abc_perjanjian-kerja-sama_001-pks-2026_sewa-gudang_dok12-v2_20261012-091500.pdf`. Nama ini juga yang tampil di web dan dipakai saat file diunduh; nama asli dari komputer pengunggah tetap tersimpan sebagai "Nama File Asli". Lampiran pengajuan disimpan di disk `local` pada `lms/requests/{jenis-dokumen}/{badan-usaha}_{jenis-dokumen}_{nama-lampiran}_{yyyymmdd-hhmmss}.{ext}`, dengan akhiran `-2`, `-3` bila nama sudah dipakai. File dokumen dengan struktur atau nama lama dipindahkan dengan `php artisan lms:reorganize-files` (coba dulu dengan `--dry-run`).

**Batas unggah.** Batas unggah default 20 MB; tipe yang diterima PDF, DOC, DOCX, JPG, dan PNG. Sesuaikan pula batas upload PHP/server.

Variabel WagHub dan login email dijelaskan di [WhatsApp dan scheduler](#whatsapp-dan-scheduler); pengaturan produksi ada di [UAT dummy dan pemeriksaan produksi](#uat-dummy-dan-pemeriksaan-produksi).

## Menjalankan aplikasi

```bash
php artisan serve --host=127.0.0.1 --port=8000
```

Buka `http://127.0.0.1:8000/admin`. Untuk pengembangan frontend, jalankan `npm run dev` pada terminal terpisah. Setelah mengubah CSS dokumen, jalankan `php artisan filament:assets --no-interaction`.

Alamat lain:

- Form pengajuan publik: `http://127.0.0.1:8000/pengajuan`
- Cek status pengajuan: `http://127.0.0.1:8000/pengajuan/cek`
- Login WhatsApp dan email: `http://127.0.0.1:8000/phone-login` dan `http://127.0.0.1:8000/email-login`; keduanya dialihkan ke halaman login panel selama WagHub atau mailer belum diatur
- Health check: `http://127.0.0.1:8000/up`

Proses pendamping, masing-masing pada terminal terpisah:

| Proses | Perintah | Diperlukan untuk |
|---|---|---|
| Queue worker | `php artisan queue:work` | Pemeriksaan dan impor dokumen, ekspor Excel di atas 1000 baris |
| Scheduler | `php artisan schedule:work` | Pengingat harian, pengiriman ulang notifikasi pengajuan, pembersihan kode OTP dan file sementara |
| Horizon | `php artisan horizon` | Pengganti queue worker, hanya bila `QUEUE_CONNECTION=redis` |

Sebagai alternatif, `composer run dev` menjalankan server Laravel, Horizon, Pail (log di terminal), dan Vite bersama-sama. Perintah ini memanggil `php artisan dev`, yang di macOS dan Linux butuh Node.js 22.13+ (`@laravel/multiplex`). Karena yang dijalankan Horizon, antrean `database` bawaan tetap perlu `php artisan queue:work`.

## WhatsApp dan scheduler

Sama dengan dnd-web, gais-web, dan helpdesk-web, WagHub cukup diatur dengan URL dan token:

```dotenv
WAG_URL=https://waghub.mekayastudio.com
WAG_TOKEN=
LMS_REMINDER_MAX_ATTEMPTS=3
```

Pengingat dan notifikasi dikirim dengan purpose `notification`, kode login dengan purpose `otp`, mode `sync`, dan route key `default`; pastikan Routing Policy aplikasi LMS di WagHub mencakup keduanya (atau purpose dikosongkan). Nama variabel lama (`WAGHUB_URL`, `WAGHUB_TOKEN`, `WAGHUB_PURPOSE`, dan seterusnya) masih dibaca, jadi server yang sudah berjalan tidak wajib mengubah `.env`. Token tidak boleh masuk kode, README, log, atau Git.

### Login tanpa password (WhatsApp dan email)

Sama dengan dnd-web, gais-web, dan helpdesk-web: di bawah form email dan password ada "Atau masuk dengan" dengan tombol **WhatsApp** dan **Email**. Tombol WhatsApp (`/phone-login`) tampil bila `WAG_URL` dan `WAG_TOKEN` terisi; tombol Email (`/email-login`) tampil bila `MAIL_MAILER` benar-benar mengirim email (bukan `log`/`array`) dan `MAIL_FROM_ADDRESS` terisi.

```dotenv
EMAIL_LOGIN_EXPIRES_IN=600
```

- WhatsApp: isi nomor WhatsApp di profil, lalu masukkan kode 6 digit yang dikirim lewat WagHub. Kode berlaku 5 menit.
- Email: satu email berisi kode 6 digit dan tombol magic link. Tampilannya meniru kartu halaman login (tema Filament Mekaya): nama aplikasi di atas kartu, ikon, judul, kode dalam kotak seperti input, dan tombol hijau selebar kartu. Tema ada di `resources/views/vendor/mail` (`html/themes/lms.css` serta komponen `card-header` dan `code`) dan berlaku untuk semua email markdown. Keduanya berbagi satu kali pakai. Membuka URL link saja (mis. oleh pemindai email) tidak memakai token; token dipakai setelah halaman tampil di browser.
- Kode hanya dikirim bila nomor/email milik tepat satu user aktif yang berhak membuka panel, sehingga nomor WhatsApp harus unik per user (divalidasi di profil dan form User). Kode hangus setelah 5 kali salah, saat kode baru diminta, atau saat nomor/email user diganti. Permintaan dibatasi 3 per 5 menit dan 10 per jam per nomor/email, serta 20 per menit per IP.
- Hanya hash kode yang disimpan di tabel `whatsapp_otps` dan `email_otps`; record lebih dari 7 hari dihapus oleh `model:prune` harian.

### Jadwal scheduler

Scheduler mengirim pengingat dokumen dan pengingat pengajuan pukul 08.00 Asia/Jakarta, mengirim notifikasi pengajuan setiap menit, serta membersihkan kode OTP lama dan file sementara impor (harian) dan file ekspor (tiap jam). Pastikan scheduler Laravel dijalankan oleh server:

```bash
php artisan schedule:work
```

Pada produksi, jalankan `php artisan schedule:run` setiap menit melalui cron atau Task Scheduler Windows dengan direktori kerja aplikasi dan PHP yang benar. `php artisan schedule:list` menampilkan jadwal; waktu pada daftar dapat ditampilkan dalam zona aplikasi (UTC).

Jadwal yang terdaftar di `routes/console.php`:

| Command | Jadwal | Fungsi |
|---|---|---|
| `lms:send-reminders` | Harian 08.00 Asia/Jakarta | Mengirim pengingat masa berlaku dokumen |
| `lms:send-request-reminders` | Harian 08.00 Asia/Jakarta | Menjadwalkan pengingat pengajuan yang belum diperiksa, soft file yang belum diunggah, dan dokumen fisik yang terlambat |
| `lms:send-request-notifications` | Setiap menit | Mengirim notifikasi pengajuan yang belum diterima WagHub |
| `model:prune` | Harian | Menghapus record `whatsapp_otps` dan `email_otps` yang lebih dari 7 hari |
| `lms:clean-import-files` | Harian | Menghapus folder sementara impor yang lebih dari 24 jam |
| `lms:clean-export-files` | Tiap jam | Menghapus file ekspor Excel yang lebih dari 24 jam |

### Pengingat masa berlaku dokumen

```bash
php artisan lms:send-reminders --dry-run --no-interaction
```

Dry run memeriksa jumlah dokumen yang jatuh pada jadwal tanpa membuat log atau mengirim pesan.

> [!WARNING]
> `php artisan lms:send-reminders --no-interaction` benar-benar mengirim semua pengingat yang memenuhi syarat dan retry yang tersedia; gunakan hanya setelah penerima dan konfigurasi siap.

PIC menjadi penerima utama. Jika nomornya tidak valid, dipilih pengguna berizin `receive_reminder` dengan nomor valid, berdasarkan ID terkecil. Nomor `08...` dan `+62...` dinormalisasi menjadi `62...`. Setiap versi dan offset memiliki satu log serta Idempotency-Key tetap. Retry dilakukan pada hari berikutnya hingga batas percobaan; payload dan kunci tetap sama. Pengingat versi lama dibatalkan setelah pembaruan. Status `accepted` berarti permintaan diterima WagHub, bukan bukti pesan telah diterima di perangkat.

Contoh isi pesan:

```text
Pengingat masa berlaku dokumen
Dokumen: Perjanjian Kerja Sama
Perusahaan: PT Contoh
Berakhir: 2026-11-05
Sisa waktu: 30 hari
PIC: Budi
```

## Riwayat dan batas pencatatan

Riwayat aktivitas tersedia pada tab Riwayat Aktivitas di detail dokumen, mengikuti izin melihat dokumen. Pencatatan unggah/versi dan perubahan informasi melalui UI bersifat transaksional. Kegagalan penyimpanan tidak menghasilkan aktivitas sukses. Permintaan file yang ditolak atau file yang tidak ditemukan tidak dicatat sebagai unduhan.

`Unduhan diminta` mencatat bahwa pengguna telah memperoleh redirect ke signed URL. Transfer selesai di S3 tidak dapat dipastikan oleh aplikasi. Aktivitas sebelum fitur audit diaktifkan tidak direkonstruksi. Perubahan melalui SQL atau skrip di luar alur aplikasi tidak otomatis dicatat. Riwayat tidak memiliki aksi edit/hapus di UI dan model menolak mutasi melalui Eloquent.

## UAT dummy dan pemeriksaan produksi

UAT memakai database SQLite terisolasi, file dummy melalui storage fake, serta HTTP fake. Akun editor, viewer, dan pengguna tanpa izin hanya hidup di database tes. Nomor telepon dummy tidak dihubungi dan data aplikasi lokal tidak ditambahkan atau diganti.

```bash
php artisan test --compact tests/Feature/DummyAcceptanceTest.php tests/Feature/DummyBackupRestoreTest.php tests/Feature/ProductionReadinessTest.php
php artisan lms:check-production --no-interaction
```

Pemeriksaan produksi bersifat read-only dan tidak menampilkan secret. Exit code nonzero menandakan konfigurasi perlu diatur. Pada development, kegagalan pemeriksaan `APP_ENV`, debug, URL HTTPS, secure cookie, atau config cache adalah wajar. Simulasi konfigurasi produksi yang aman dan penolakan konfigurasi tidak aman dicakup tes.

Yang diperiksa `lms:check-production`:

- Aplikasi: `APP_ENV` production, debug nonaktif, `APP_KEY` terisi, `APP_URL` HTTPS, Debugbar nonaktif, dan config cache aktif.
- Session dan cache: cookie session secure dan HttpOnly, serta session dan cache yang persisten.
- Storage: disk dokumen privat (disk `public` ditolak). Bila disk dokumen memakai S3: kredensial dan bucket terisi, endpoint HTTPS, dan sertifikat diverifikasi.
- WagHub dan pengingat: URL HTTPS dan token terisi, zona pengingat Asia/Jakarta, dan batas retry positif.
- Server: direktori `storage` dan `bootstrap/cache` bisa ditulis.

Di server produksi, gunakan pengaturan berikut dengan domain dan kredensial server yang benar; aplikasi dilayani lewat HTTPS dan sertifikat storage harus valid:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://lms.example.com
APP_LOCALE=id
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_DRIVER=database
CACHE_STORE=database
AWS_VERIFY_SSL=true
DEBUGBAR_ENABLED=false
```

Jalankan migrasi dengan `--force --no-interaction`, `npm ci` (lockfile telah tersedia), `npm run build`, `php artisan filament:assets --no-interaction`, dan `php artisan config:cache`. Jalankan pemeriksaan produksi lagi.

Tes scheduler mengevaluasi bahwa command jatuh pada 08.00 WIB, bukan 07.59, dan pengiriman command memakai HTTP fake. Aktivasi cron/Task Scheduler, koneksi bucket privat, sertifikat/domain, serta penerimaan WhatsApp pada perangkat harus diverifikasi pada server tujuan. UAT dummy tidak menyatakan layanan produksi tersebut telah diuji nyata.

### Prosedur backup dan restore

Cadangkan database SQLite, bucket, dan folder `storage/app/private` (lampiran pengajuan di `lms/requests`, serta file dokumen bila `FILESYSTEM_DISK=local`) bersama-sama; file histori versi harus dipertahankan.

Rehearsal otomatis memulihkan snapshot database dummy, dua versi file, audit, dan log pengingat. Pemeriksaan mencakup referensi versi aktif, `integrity_check`, `foreign_key_check`, serta kecocokan SHA-256 setiap file. Storage S3 disimulasikan; tes tidak mengakses bucket nyata.

Untuk backup operasional, hentikan sementara penulisan aplikasi, scheduler, dan worker agar database serta file di bucket dan disk lokal memiliki titik pemulihan yang sama. Buat snapshot SQLite di luar transaksi dengan target baru atau kosong:

```sql
VACUUM INTO '/direktori-backup/lms-snapshot.sqlite';
```

`VACUUM INTO` menghasilkan snapshot konsisten tanpa mengganti database sumber; target tidak boleh berisi database lama. Lihat [dokumentasi SQLite](https://www.sqlite.org/lang_vacuum.html). Salin seluruh objek di bucket dokumen, termasuk versi arsip, dengan path utuh. Salin juga isi `storage/app/private/lms/requests` (dan seluruh `storage/app/private` bila dokumen disimpan di disk `local`). Buat manifest path, ukuran, dan SHA-256; simpan bersama snapshot. Kredensial dan APP_KEY dicadangkan secara terpisah di penyimpanan terbatas, bukan di Git. Tetapkan jadwal, retensi, kapasitas, dan lokasi backup terpisah sesuai kebutuhan operasional.

Untuk restore, gunakan lingkungan terisolasi terlebih dahulu. Pulihkan snapshot database dan file ke path asal dari backup yang sama, kemudian jalankan:

```sql
PRAGMA integrity_check;
PRAGMA foreign_key_check;
```

Hasil integrity harus `ok`, dan foreign key check harus kosong. Cocokkan jumlah versi, referensi versi aktif, dan hash setiap file dengan manifest. Uji login role, detail, serta unduhan versi aktif dan arsip. Aktifkan penulisan dan scheduler setelah validasi; jangan menjalankan scheduler pada salinan UAT dengan token WhatsApp produksi.

## Workflow development

Konvensi branch (sama seperti dnd-web dan helpdesk-web):

- `staging`: branch integrasi. Semua perubahan masuk ke sini dulu dan diuji di staging.
- `main`: branch release untuk production. `main` diproteksi: tidak menerima push langsung, dan hanya menerima pull request **dari `staging`** (check GitHub Actions `PR dari staging` di [`.github/workflows/pr-to-main.yml`](.github/workflows/pr-to-main.yml) wajib hijau, berlaku juga untuk admin). Tidak ada perubahan yang masuk `main` tanpa lewat staging dulu.
- Branch pekerjaan (termasuk `ahtar-dev`): buat dari `staging` dengan pola `feat/<scope>`, `fix/<scope>`, atau `docs/<scope>`; PR ke `staging`, bukan ke `main`.

Alurnya: branch pekerjaan → PR ke `staging` → uji di staging → PR `staging` → `main`.

### Memulai pekerjaan

```bash
git switch staging
git pull --ff-only origin staging
git switch -c feat/<nama-fitur>
```

### Lokasi perubahan berdasarkan jenis fitur

| Kebutuhan | Lokasi umum |
|---|---|
| Tambah atau ubah tabel | `database/migrations`, `app/Models`, dan `database/factories` |
| Menu atau halaman panel | `app/Filament/Resources`, `app/Filament/Pages`, atau `app/Filament/Widgets`; grup navigasi di `app/Providers/Filament/AdminPanelProvider.php` dan dijaga `tests/Feature/NavigationGroupsTest.php` |
| Hak akses | `app/Policies`, `database/seeders/PermissionSeeder.php`, dan `custom_permissions` di `config/filament-shield.php` |
| Aturan dokumen dan versi | `app/Models/Document.php`, `app/Models/DocumentVersion.php`, dan `app/Services/StorageFileName.php` |
| Alur pengajuan | `app/Models/DocumentRequest.php`, `app/Policies/DocumentRequestPolicy.php`, dan `app/Filament/Resources/DocumentRequests` |
| Form pengajuan publik | `app/Http/Controllers/PublicDocumentRequestController.php`, `resources/views/requests`, `public/css/request-form.css`, dan `public/js/request-form.js` |
| Pengingat dan notifikasi WhatsApp | `app/Services` (`WaghubService`, `DocumentReminderSender`, `DocumentRequestNotifier`, `DocumentRequestReminderSender`, `HandoverReminderSender`) dan `app/Models/ReminderTemplate.php` |
| Login tanpa password | `app/Filament/Auth`, `app/Services/WhatsAppOtpService.php`, `app/Services/EmailOtpService.php`, dan `resources/views/vendor/mail` |
| Impor dan ekspor | `app/Services/DocumentImporter.php`, `app/Services/DocumentSpreadsheetExporter.php`, dan `app/Jobs` |
| Hapus dan tempat sampah | `app/Services/Trash`, `app/Filament/Concerns/TrashActions.php`, dan `app/Models/Concerns/Trashable.php` |
| Command dan jadwal | `app/Console/Commands` dan `routes/console.php` |
| Konfigurasi | `config/lms.php` dan `.env.example` |
| Panduan pengguna | `app/Filament/Pages/Panduan.php` dan `resources/videos/panduan` |
| Verifikasi | `tests/Feature` |

### Aturan implementasi

Aturan umum dari [`AGENTS.md`](AGENTS.md):

- Ikuti struktur direktori yang ada. Jangan menambah folder dasar baru atau mengubah dependency tanpa persetujuan.
- Buat file baru dengan `php artisan make:*` dan beri `--no-interaction` pada setiap perintah Artisan. Model baru disertai factory dan seeder.
- Gaya PHP: kurung kurawal pada semua struktur kontrol, constructor property promotion, return type dan type hint eksplisit, serta PHPDoc alih-alih komentar inline.
- Tautan ke halaman lain memakai named route dan fungsi `route()`.
- Test ditulis dengan PHPUnit, sebagian besar sebagai feature test, dan model di dalam test dibuat lewat factory.

Aturan khusus aplikasi, mengikuti kode dan test repositori ini:

- File dokumen hanya masuk lewat `Document::archive()` dan `Document::appendVersion()`; versi dan riwayat aktivitas tidak diubah atau dihapus.
- Hapus, pulihkan, dan hapus permanen hanya lewat `TrashManager`.
- Permission baru yang dicek policy ditambahkan ke `PermissionSeeder`, atau ke `custom_permissions` bila bukan aksi resource; `tests/Feature/PermissionSeederTest.php` membandingkan keduanya.
- Nama file penyimpanan dibentuk `App\Services\StorageFileName`, dan perhitungan hari memakai `config('lms.reminder_timezone')`, bukan zona aplikasi.
- Teks UI memakai istilah baku yang dijaga `tests/Feature/UiGlossaryTest.php`: Badan Usaha, Peran, dan Tanpa Masa Berlaku.
- Kredensial dan token hanya di `.env`; test memakai HTTP fake dan storage fake, bukan WagHub atau bucket nyata.

### Definition of Done

Sebelum membuka PR ke `staging`, pastikan:

- Test terkait ditambahkan atau diperbarui, dan `php artisan test --compact --exclude-group=s3-live` berhasil.
- `php vendor/bin/pint --dirty --format agent` sudah dijalankan setelah mengubah file PHP.
- `npm run build` berhasil bila ada perubahan CSS atau tema, dan `php artisan filament:assets --no-interaction` dijalankan bila CSS dokumen berubah.
- Permission baru sudah masuk `PermissionSeeder`.
- Tidak ada `.env`, token, atau kredensial di commit.

## Testing dan quality check

```bash
php artisan test --compact --exclude-group=s3-live
php vendor/bin/pint --dirty --format agent
```

Tes memakai database terpisah dan HTTP/storage fake. Uji S3 nyata bersifat opt-in dengan `LMS_TEST_REAL_S3=1` dan grup `s3-live`; uji ini menulis lalu membersihkan file uji pada bucket terkonfigurasi. Tidak ada pengiriman WhatsApp nyata pada suite otomatis.

[`phpunit.xml`](phpunit.xml) mengunci test ke SQLite in-memory (`DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`), `CACHE_STORE=array`, `SESSION_DRIVER=array`, `QUEUE_CONNECTION=sync`, `MAIL_MAILER=array`, `FILESYSTEM_DISK=s3`, dan `DEBUGBAR_ENABLED=false`, dengan `memory_limit` 512M. Untuk satu file atau satu test, beri path file atau `--filter=testName` pada `php artisan test --compact`. `composer test` menjalankan `php artisan config:clear` lalu `php artisan test`.

`tests/TestCase.php` menghentikan test yang me-reset database bila tidak berjalan dengan `APP_ENV=testing` dan database `:memory:`. Tanpa penjaga itu, PHPUnit yang dijalankan tanpa `phpunit.xml` akan memakai `.env` dan mengosongkan `database/database.sqlite`. Selalu jalankan test lewat `php artisan test` atau PHPUnit dengan `phpunit.xml`.

## Batasan dan technical debt

Daftar ini adalah batas perilaku aktual, bukan fitur yang dijanjikan:

1. **Tautan status adalah satu-satunya otorisasi pengaju.** Token dibuat sekali saat pengajuan masuk dan tidak punya masa berlaku. Form publik juga tidak memverifikasi kepemilikan nomor WhatsApp: nomor yang diisi langsung dipakai sebagai tujuan notifikasi.
2. **`accepted` bukan bukti pesan sampai.** Aplikasi hanya mencatat sampai permintaan diterima WagHub. Pengingat masa berlaku juga hanya dikirim ke satu nomor, yaitu PIC atau satu penerima cadangan.
3. **Riwayat aktivitas punya batas pencatatan.** Rinciannya ada di [Riwayat dan batas pencatatan](#riwayat-dan-batas-pencatatan).
4. **Berkas pengajuan selalu di disk `local`.** Lampiran, draft, soft file, dan scan pengajuan, juga file sementara impor dan file ekspor, tidak mengikuti `FILESYSTEM_DISK`. Semuanya ada di `storage/app/private` pada server aplikasi, dan berkas pengajuan harus ikut dicadangkan.
5. **Horizon tidak memproses antrean default.** `config/horizon.php` hanya memproses koneksi `redis` dan hanya mendefinisikan supervisor untuk environment `production` dan `local`, sedangkan `.env.example` memakai `QUEUE_CONNECTION=database`. `horizon:snapshot` juga tidak dijadwalkan, sehingga metrik Horizon tidak terisi.
6. **`LOG_VIEWER_PATH` tidak dibaca.** Variabel itu ada di `.env.example`, tetapi repositori ini tidak punya `config/log-viewer.php`, sehingga Log Viewer selalu di `/log-viewer`.
7. **Zona waktu dan jam pengingat ditulis langsung di config.** Zona aplikasi `UTC` ada di `config/app.php` tanpa `APP_TIMEZONE`, sedangkan `Asia/Jakarta` dan pukul `08:00` ada di `config/lms.php`. `DocumentRequest::lateBoundary()` mengasumsikan timestamp tersimpan dalam UTC.
8. **Satu database SQLite untuk semuanya.** Dengan `.env.example`, data, session, cache, lock, dan antrean berada di satu file SQLite. Test dan prosedur backup di README ini hanya mencakup SQLite.
9. **Sisa tahap persetujuan lama.** Permission `Approve:DocumentRequest`, role dummy `dummy_penyetuju`, serta kolom `approver_id` dan `request_approver_id` masih ada, tetapi tidak ada alur yang memakainya.
10. **`document_types.reminder_days` tidak dipakai lagi.** Kolom itu masih diisi `DocumentTypeSeeder`, tetapi jadwal efektif hanya dibaca dari pengaturan global di Pengaturan WhatsApp.
11. **Registrasi dan reset password dimatikan.** User yang lupa kata sandi masuk lewat OTP WhatsApp atau email bila tersedia, atau kata sandinya diganti admin di menu User.
12. **Tidak ada CI untuk test dan formatter.** Satu-satunya workflow GitHub hanya memeriksa branch sumber pull request ke `main`; test dan Pint dijalankan manual.
13. **`lms:check-production` tidak membuktikan layanan nyata.** Koneksi S3 dan WagHub, pengiriman WhatsApp, cron, dan backup tetap harus diverifikasi di server tujuan.
14. **`prd.md` tidak sepenuhnya mengikuti kode.** Contohnya, PRD menyebut zona waktu aplikasi `Asia/Jakarta` dan tahap persetujuan pengajuan; kode memakai `UTC` dan sudah menghapus tahap itu.

## Troubleshooting

### Vite manifest not found

Folder `public/build` tidak ikut Git, jadi asset harus dibangun di setiap instalasi. Pastikan `composer install` sudah dijalankan, lalu:

```bash
npm install
npm run build
```

Saat development, `npm run dev` pada terminal terpisah juga cukup.

### Tampilan belum berubah setelah mengubah CSS

Jika tampilan asset belum diperbarui, bangun kembali Vite dan asset Filament:

```bash
npm run build
php artisan filament:assets --no-interaction
```

CSS dokumen (`resources/css/documents-browser.css`) diterbitkan `filament:assets` ke `public/css/filament/documents-browser.css`. Salinan itu tidak ikut Git; aset Filament lain di `public/css/filament`, `public/js/filament`, dan `public/fonts/filament` ikut Git, jadi commit perubahannya setelah menaikkan versi Filament.

### Perubahan `.env` tidak terbaca

Setelah mengganti `.env` pada development, jalankan `php artisan config:clear`. Di produksi konfigurasi di-cache, jadi jalankan lagi `php artisan config:cache` setiap kali `.env` berubah.

### Tombol WhatsApp atau Email tidak muncul di halaman login

- Tombol WhatsApp butuh `WAG_URL` dan `WAG_TOKEN`; `.env.example` mengosongkan `WAG_TOKEN`.
- Tombol Email butuh `MAIL_MAILER` yang benar-benar mengirim email (bukan `log`/`array`) dan `MAIL_FROM_ADDRESS`; `.env.example` memakai `MAIL_MAILER=log`.
- Selama belum diatur, `/phone-login` dan `/email-login` mengalihkan ke halaman login panel.

### Kode login tidak terkirim atau ditolak

- Kode hanya dikirim bila nomor atau email milik tepat satu user aktif yang berhak membuka panel. Selain itu form menampilkan "Nomor WhatsApp belum terdaftar untuk login." atau "Email belum terdaftar untuk login."
- Kegagalan pengiriman tercatat di log aplikasi sebagai `Gagal mengirim OTP WhatsApp` atau `Gagal mengirim OTP email`.
- Batas permintaan dan percobaan ada di [Login tanpa password (WhatsApp dan email)](#login-tanpa-password-whatsapp-dan-email).

### Login panel ditolak

User harus aktif, tidak berada di tempat sampah, dan punya minimal satu role atau permission. User yang dinonaktifkan dibuka lagi dengan tombol **Aktifkan kembali** di menu User; user yang dipulihkan dari tempat sampah kembali dalam keadaan nonaktif.

### Impor atau ekspor besar tidak berjalan

Pemeriksaan dan impor dokumen serta ekspor Excel di atas 1000 baris menunggu queue worker. Dengan `QUEUE_CONNECTION=database`, jalankan:

```bash
php artisan queue:work
```

Horizon tidak memproses antrean `database`. Impor yang berhenti di tengah dilanjutkan dengan tombol **Lanjutkan impor**, yang muncul setelah beberapa menit tanpa kemajuan; baris yang sudah masuk tidak diimpor dua kali. Batch yang tidak selesai dalam 24 jam ditandai kedaluwarsa dan file sementaranya dihapus.

### Pengingat WhatsApp tidak terkirim

1. Jalankan `php artisan lms:send-reminders --dry-run --no-interaction` untuk melihat jumlah dokumen yang jatuh pada jadwal.
2. Pastikan scheduler berjalan (lihat [Jadwal scheduler](#jadwal-scheduler)).
3. Buka Dasbor: peringatan **Perlu Perhatian: Pengingat WhatsApp** menyebut jadwal yang belum aktif, PIC tanpa nomor WhatsApp valid, dan pengingat yang gagal.
4. Pastikan `WAG_URL` dan `WAG_TOKEN` terisi. Tanpa keduanya command berhenti dengan pesan `Konfigurasi WAG_URL belum diisi.` atau `Konfigurasi WAG_TOKEN belum diisi.`
5. Periksa **Log Pengingat** dan **Riwayat pengiriman** di Pengaturan WhatsApp. Pesan berstatus Gagal bisa dikirim ulang oleh user yang boleh mengubah Pengaturan WhatsApp.

### Unduhan menampilkan "Penyimpanan file sedang tidak dapat dihubungi"

Aplikasi tidak bisa menghubungi storage dan membalas HTTP 503. Periksa `AWS_*`, endpoint, sertifikat, dan jaringan ke storage. `lms:check-production` hanya memeriksa konfigurasinya, bukan koneksinya; koneksi nyata diuji dengan test grup `s3-live`.

### Unggahan file ditolak

- Tipe yang diterima PDF, DOC, DOCX, JPG, dan PNG, dengan ukuran sampai `LMS_MAX_UPLOAD_SIZE_KB`.
- Excel impor dibatasi 5 MB dan tiap ZIP dibatasi `LMS_IMPORT_MAX_ZIP_KB`.
- Batas upload PHP (`upload_max_filesize`, `post_max_size`) dan web server harus menampung ukuran tersebut.

### `/horizon` atau `/log-viewer` menolak akses

Kedua halaman hanya terbuka untuk akun aktif yang memegang `View:Horizon` atau `View:LogViewer` (lihat [Horizon dan Log Laravel](#horizon-dan-log-laravel)). Log Viewer juga mati bila `LOG_VIEWER_ENABLED=false`. Horizon membutuhkan Redis dan hanya menampilkan job pada koneksi `redis`.

### Test berhenti dengan pesan reset database

Pesan "reset database hanya boleh di database memori" berasal dari `tests/TestCase.php`: test tidak sedang berjalan dengan `APP_ENV=testing` dan database `:memory:`. Jalankan lewat `php artisan test`, dan bila konfigurasi pernah di-cache, jalankan `php artisan config:clear` lebih dulu.
