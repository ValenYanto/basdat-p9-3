# TEH SARI — Point of Sale & Operasional Takeaway

Aplikasi pencatatan penjualan minuman **takeaway** dengan PHP native dan PostgreSQL, tanpa Docker. Kasir memasukkan pesanan, menyimpan draft, lalu mencatat pembayaran CASH atau QRIS yang dikonfirmasi manual. Owner memantau transaksi, persediaan, dan biaya operasional.

Data bawaan merupakan **simulasi akademik**, bukan transaksi atau gaji klien nyata.

## Mulai cepat

Jalankan semua perintah dari root folder `teh-sari-clean/`, yaitu folder yang berisi `teh_sari.sql` dan `public/`.

Langkah berikut untuk **database baru yang masih kosong**, sudah dibuat pada PostgreSQL Anda. Untuk database aplikasi yang sudah digunakan, pertahankan datanya: cukup periksa konfigurasi dan jalankan server, tanpa import atau reset akun.

```bash
psql -h 127.0.0.1 -p 5432 -U NAMA_USER_PG -d teh_sari -v ON_ERROR_STOP=1 -f teh_sari.sql

# Salin contoh hanya jika konfigurasi lokal belum ada.
test -f .env || cp .env.example .env
# Edit .env dengan koneksi PostgreSQL Anda sebelum melanjutkan.

php app/console.php db:check
```

`NAMA_USER_PG` adalah placeholder akun PostgreSQL existing Anda. Ganti sesuai akun yang dipakai; `psql` akan meminta password jika autentikasi server memerlukannya. Jangan menaruh password pada command line.

Untuk akun default yang passwordnya Anda tentukan sendiri, isi konfigurasi berikut pada `.env`. Password pada contoh sengaja kosong: **isi masing-masing secara privat, minimal 12 karakter**, sebelum membuka situs.

```ini
APP_ENV=local
DEMO_ACCOUNTS_ENABLED=true
DEFAULT_OWNER_USERNAME=owner_sim_01
DEFAULT_OWNER_PASSWORD=
DEFAULT_CASHIER_USERNAME=kasir_sim_01
DEFAULT_CASHIER_PASSWORD=
```

Saat halaman aplikasi pertama dibuka, dua akun tersebut dibuat atau password akun impor dengan username yang sama disinkronkan **sekali**. Tidak perlu menjalankan command reset untuk demo normal. Pada database existing, pahami bahwa pengaktifan pertama fitur ini mengganti password dua akun yang dipilih. Gunakan database demo yang tepat.

Jalankan situs:

```bash
php -S 127.0.0.1:8000 -t public public/router.php
```

Buka **http://127.0.0.1:8000**. Panduan lengkap dari database belum tersedia ada di bagian setup berikut.

## Persyaratan sistem

| Kebutuhan        | Keterangan                                                                                                                                                    |
| ---------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| PHP CLI          | Target proyek PHP **8.3+**. Runtime yang benar-benar telah dipakai pada verifikasi pengembangan sebelumnya adalah **8.5.4**; binary 8.3 belum diuji terpisah. |
| Extension PHP    | `PDO`, `pdo_pgsql`, dan `mbstring`; modul standar `session`, `json`, `ctype`, `hash`, dan PCRE juga harus tersedia.                                           |
| PostgreSQL       | Target **14+**; dump dibuat dengan PostgreSQL **16.15** dan telah digunakan pada versi tersebut dalam verifikasi sebelumnya.                                  |
| Alat import      | `psql` atau pgAdmin Query Tool. `psql` tidak diperlukan untuk request web setelah database siap.                                                              |
| Browser          | Browser modern dengan JavaScript dan cookie aktif untuk keranjang, dialog, drawer, dan navigasi interaktif.                                                   |
| Izin penyimpanan | Akun OS yang menjalankan PHP harus dapat membuat direktori temporary privat untuk session dan log.                                                            |

Periksa PHP yang benar-benar digunakan oleh terminal:

```bash
php -v
php -m
```

Composer dan vendor tidak diperlukan: `config/bootstrap.php` menyediakan autoloader lokal. Aset CSS, JavaScript, dan SVG sudah tersedia; tidak ada build frontend atau layanan CDN yang harus dijalankan.

Lingkungan yang telah diverifikasi adalah Ubuntu. Paket tidak menyediakan installer OS tertentu; pada sistem lain, pastikan extension serta mekanisme izin direktori/file privat dapat bekerja.

## Struktur folder

```text
teh-sari-clean/
├── app/
│   ├── Controllers/
│   ├── Middleware/
│   ├── Repositories/
│   ├── Services/
│   ├── Support/
│   ├── Validation/
│   ├── Views/
│   └── console.php
├── config/
│   ├── bootstrap.php
│   └── database.php
├── public/
│   ├── assets/
│   ├── .htaccess
│   ├── index.php
│   └── router.php
├── .env                 # Privat; dibuat lokal jika belum ada
├── .env.example
├── teh_sari.sql
└── README.md
```

Tidak ada `composer.json` atau folder vendor dalam versi clean ini. Session, log, dan hasil reset demo berada di temporary sistem, bukan di `public/` atau folder paket. `.htaccess` tidak diperlukan oleh PHP built-in server; routing lokal ditangani `public/router.php`.

## Setup dari nol

### 1. Siapkan PostgreSQL milik Anda

Nyalakan server PostgreSQL melalui pengelola layanan OS atau alat yang biasa Anda gunakan. Jika server berada di komputer lain, pastikan host dan port dapat diakses. Tidak perlu memasang server PostgreSQL kedua.

Siapkan akun PostgreSQL existing yang berhak terhubung dan membuat objek pada database tujuan. Aplikasi tidak membuat role atau mengganti password PostgreSQL secara otomatis.

### 2. Buat database kosong

Jika akun Anda mempunyai hak membuat database:

```bash
createdb -h 127.0.0.1 -p 5432 -U NAMA_USER_PG teh_sari
```

Alternatif: lewat pgAdmin, buat database baru bernama `teh_sari` dengan owner akun existing yang akan mengimpor SQL. Jika tidak mempunyai izin, minta pengelola PostgreSQL menyiapkannya.

**Jangan menghapus database yang sudah ada untuk mengikuti panduan ini.** Jika nama sudah digunakan, pilih database kosong lain dan sesuaikan nama pada import serta `DB_NAME`. Backup database existing sebelum pekerjaan administrasi apa pun.

### 3. Import satu file SQL

Dari root folder clean:

```bash
psql -h 127.0.0.1 -p 5432 -U NAMA_USER_PG -d teh_sari -v ON_ERROR_STOP=1 -f teh_sari.sql
```

Untuk pgAdmin: pilih **database kosong tujuan** → buka **Query Tool** → buka `teh_sari.sql` → jalankan seluruh isi file.

File tersebut adalah SQL murni dengan INSERT berdaftar kolom. Isinya mencakup schema `teh_sari`, **15 tabel**, data simulasi dan hash akun, PK/FK/UNIQUE/CHECK, index, **9 identity sequence beserta posisi nilainya**, serta **3 fungsi PL/pgSQL dan 3 trigger**. Fungsi/trigger menjaga transaksi PAID dan pembayaran tetap immutable.

Import tidak membuat database atau login role, tidak mengubah owner ke akun tertentu, dan tidak meminta pemasangan extension tambahan. PL/pgSQL bawaan PostgreSQL harus tersedia. Akun pengimpor memerlukan izin membuat schema/objek; objek baru dimiliki akun yang mengimpornya.

File ditujukan untuk database kosong, **bukan migrasi atau import berulang ke database hidup**. Jika import terhenti, sebagian objek mungkin sudah terbentuk. Periksa error terlebih dahulu; jangan menghapus schema atau mengulang import secara membabi buta. Gunakan database kosong terpisah untuk percobaan berikutnya.

Saldo stok dalam dump merupakan baseline simulasi. Pembayaran historis yang diimpor tidak memotong stok lagi; checkout baru melalui aplikasi akan menulis mutasi baru.

### 4. Isi konfigurasi lokal

Jika `.env` belum ada:

```bash
test -f .env || cp .env.example .env
```

Edit `.env` memakai editor lokal. Contoh berikut hanya berisi placeholder, **bukan akun atau password yang bisa langsung digunakan**:

```ini
DB_HOST=127.0.0.1
DB_PORT=5432
DB_NAME=teh_sari
DB_USER=NAMA_USER_PG_ANDA
DB_PASSWORD=ISI_PASSWORD_POSTGRESQL_ANDA
DB_SCHEMA=teh_sari
APP_URL=http://127.0.0.1:8000
```

- Sesuaikan host/port dengan server Anda, dan `DB_NAME` dengan database yang benar-benar diimpor.
- Untuk SQL bawaan ini, gunakan **`DB_SCHEMA=teh_sari`**; tabel tidak ditempatkan di schema public.
- `APP_URL` disamakan dengan alamat akses, termasuk HTTP/HTTPS. Port layanan web tetap ditentukan oleh perintah `php -S`.
- `APP_NAME` mengatur nama pada layout. Pertahankan `APP_TIMEZONE=Asia/Jakarta` agar tanggal sesuai WIB. `APP_DEBUG` mengatur rincian diagnostik koneksi pada log, bukan membuka password atau stack trace ke halaman.
- `SESSION_TIMEOUT` opsional dengan default 1800 detik. `APP_ENV=local` adalah syarat inisialisasi akun default. Pada `production` maupun nilai lain, fitur otomatis selalu nonaktif, sekalipun flag demo bernilai true.
- Nilai environment proses yang sudah diset mengungguli `.env`. Gunakan kutip berpasangan untuk nilai yang memerlukan kutip; berkas ini dibaca aplikasi dan tidak perlu dijalankan sebagai shell script.

Periksa koneksi tanpa mengubah data:

```bash
php app/console.php db:check
```

CLI melaporkan database, schema, jumlah tabel, kolom operasional dan keberadaan empat akun demo utama. Jumlah yang diharapkan adalah 15 tabel. Pemeriksaan ini tidak membuktikan Anda mengetahui password login aplikasi.

### 5. Jika akun aplikasi PostgreSQL berbeda dari pengimpor

Cara paling sederhana untuk demo lokal adalah memakai akun pengimpor yang sama sebagai `DB_USER`. Runtime tidak memerlukan superuser.

Jika memakai role existing yang berbeda, pemilik objek atau pengelola yang berwenang dapat memberi izin berikut. **`NAMA_ROLE_APLIKASI` adalah placeholder role yang sudah ada**, bukan instruksi membuat akun baru. Jalankan pada database tujuan; sesuaikan nama database bila berbeda.

```sql
GRANT CONNECT ON DATABASE teh_sari TO NAMA_ROLE_APLIKASI;
GRANT USAGE ON SCHEMA teh_sari TO NAMA_ROLE_APLIKASI;
GRANT SELECT, INSERT, UPDATE, DELETE
    ON ALL TABLES IN SCHEMA teh_sari TO NAMA_ROLE_APLIKASI;
GRANT USAGE, SELECT
    ON ALL SEQUENCES IN SCHEMA teh_sari TO NAMA_ROLE_APLIKASI;
```

Fungsi trigger memakai hak pemanggil. Bila kebijakan server telah mencabut izin eksekusi bawaan fungsi, pengelola perlu memastikan izin EXECUTE pada fungsi terkait tersedia. Runtime tidak memerlukan hak membuat schema, membuat role, atau mengubah struktur tabel.

### 6. Akun default dari .env: inisialisasi satu kali

Dump menyimpan hash, bukan password plaintext. Gunakan lima konfigurasi berikut agar password login demo diketahui tanpa menebak hash atau menjalankan reset setiap startup:

| Key                        | Nilai/penggunaan                                                             |
| -------------------------- | ---------------------------------------------------------------------------- |
| `DEMO_ACCOUNTS_ENABLED`    | Default false pada contoh. Set true secara eksplisit hanya untuk demo lokal. |
| `DEFAULT_OWNER_USERNAME`   | Username owner; contoh menggunakan owner_sim_01 yang tersedia dalam SQL.     |
| `DEFAULT_OWNER_PASSWORD`   | Isi password pribadi, 12–128 karakter tanpa spasi awal/akhir.                |
| `DEFAULT_CASHIER_USERNAME` | Username kasir yang berbeda dari owner; contoh kasir_sim_01.                 |
| `DEFAULT_CASHIER_PASSWORD` | Isi password pribadi, 12–128 karakter tanpa spasi awal/akhir.                |

Bila hashing memakai fallback Bcrypt, password maksimal 72 byte. Username maksimal 50 karakter. Jangan menyalin secret ke `.env.example`, Git, ZIP, HTML atau log. `.env.example` sengaja tidak membawa password siap pakai.

Dengan `APP_ENV=local` dan flag true, **request halaman aplikasi pertama** memulai transaksi inisialisasi. Username baru dibuat di tabel pengguna; akun hasil import dengan username yang sama memakai ID/nama yang lama dan menerima hash password dari konfigurasi. Owner memperoleh keanggotaan owner sekaligus kasir; kasir hanya kasir. Akun lama/transaksi tidak dihapus.

Penanda selesai disimpan pada `audit_log`, sehingga jumlah tabel tetap 15 dan SQL bawaan tidak perlu diubah atau dimigrasikan. Advisory lock PostgreSQL dan row lock membuat request pertama yang bersamaan tetap menghasilkan satu inisialisasi. Penanda hanya mencatat ID/username, tidak password atau hash. Request sesudahnya membaca penanda tanpa menghitung hash atau menyinkronkan password lagi.

**Restart server tidak mereset password.** Password yang diubah melalui halaman Pengguna tetap berlaku. Mengganti username/password pada `.env` sesudah inisialisasi juga tidak langsung mengubah akun. Jika penanda ikut dalam backup/restore database, status sudah diinisialisasi ikut dipertahankan.

Jika konfigurasi awal kosong/tidak valid, proses ditolak tanpa membuat akun kosong atau menulis penanda. Akun existing yang nonaktif tidak otomatis diaktifkan. Username kasir yang sudah menjadi owner juga ditolak; pilih username lain agar hak owner lama tidak dihapus.

#### Menerapkan ulang konfigurasi secara sengaja

Hanya jika benar-benar ingin menerapkan ulang dua akun dari `.env`, periksa `DB_NAME`, isi konfigurasi lengkap, dan jalankan pada lingkungan local/demo:

```bash
php app/console.php demo:reinitialize --confirm
```

Setelah mengedit konfigurasi, mulai ulang server PHP agar memakai konfigurasi terbaru. Restart biasa tetap tidak melakukan reset. Tanpa `--confirm`, operasi ditolak. Perintah juga ditolak pada production atau ketika demo accounts dinonaktifkan. Ini mengganti password dua akun yang sedang dikonfigurasi dan mencatat audit. Bila username diganti, akun baru dibuat; akun lama serta transaksi tetap ada. Tidak ada password yang dicetak ke terminal.

Untuk penggunaan sehari-hari cukup jalankan server lalu login memakai kredensial yang sudah diinisialisasi. Anda dapat menonaktifkan flag setelah inisialisasi; akun tetap berada di database. Jika fitur otomatis dinonaktifkan sejak awal dan password akun simulasi belum diketahui, CLI lama `php app/console.php demo:reset` tetap tersedia sebagai alternatif eksplisit: ia merotasi semua akun berpola owner_sim_XX/kasir_sim_XX dan hanya menampilkan lokasi file privat hasilnya. Operasi alternatif ini tidak dibutuhkan pada workflow akun default dari `.env`.

### 7. Jalankan web

```bash
php -S 127.0.0.1:8000 -t public public/router.php
```

Buka **http://127.0.0.1:8000** dan login. Hentikan server dengan Ctrl+C pada terminalnya.

Untuk port 8080, ubah `APP_URL=http://127.0.0.1:8080`, lalu:

```bash
php -S 127.0.0.1:8080 -t public public/router.php
```

Pada Linux, untuk demo request serentak beberapa kasir, worker dapat diaktifkan secara **opsional**:

```bash
PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8000 -t public public/router.php
```

Perintah biasa tanpa worker tetap dapat digunakan. Untuk tiga akun kasir sekaligus, gunakan profil browser atau context cookie terpisah, bukan tiga tab dengan session login yang sama.

## Akun dan hak akses

| Jenis akun          | Fungsi                                                                                                                                 |
| ------------------- | -------------------------------------------------------------------------------------------------------------------------------------- |
| Akun PostgreSQL     | Nilai `DB_USER` dan `DB_PASSWORD`; dipakai PHP/alat import untuk mengakses database.                                                   |
| Akun Owner aplikasi | Login web, POS dan pesanan, dashboard, seluruh modul manajemen, laporan/CSV, serta reset password pengguna.                            |
| Akun Kasir aplikasi | Login web, POS, serta baca/edit/cancel/checkout pesanan miliknya sesuai status. Tidak dapat membuka modul owner atau draft kasir lain. |

Contoh username dalam SQL bawaan yang dapat digunakan pada konfigurasi akun default:

- Owner: **`owner_sim_01`**.
- Tiga kasir: **`kasir_sim_01`**, **`kasir_sim_02`**, **`kasir_sim_03`**.

Default dari `.env` hanya menginisialisasi dua akun yang dipilih, bukan seluruh akun seed. Kasir kedua/ketiga pada dump tetap memerlukan password yang sudah diketahui atau diatur ulang oleh owner. Dump juga memuat akun simulasi tambahan sampai nomor 05. Hak akses dibaca dari tabel owner dan kasir, bukan role string pada browser; satu akun boleh menjadi keduanya. Owner utama memiliki keanggotaan yang overlap. Akun harus aktif agar dapat login.

## Panduan pemakaian

### Pemesanan dan pembayaran

1. Login lalu buka **Kasir / POS** (`/pos`). Cari minuman, pilih item dan atur jumlah. Shortcut `/` atau Ctrl+K memfokuskan pencarian.
2. Pilih **Simpan draft**. Order mendapat ID dan tersimpan di PostgreSQL; stok belum dikurangi.
3. Buka **Pesanan** (`/pesanan`) untuk melihat detail atau melanjutkan edit draft. Filter tersedia untuk tanggal, status, metode, pencarian ID/nama pencatat, dan kasir bagi owner.
4. **Batalkan draft** melalui konfirmasi bila tidak diteruskan. Ini **soft cancel**, bukan penghapusan permanen. Order PAID tidak dapat diedit/dibatalkan.
5. Pilih **Lanjut pembayaran**. CASH memerlukan uang diterima yang cukup dan menampilkan kembalian. QRIS memerlukan konfirmasi eksplisit kasir bahwa dana telah diterima.
6. Setelah sukses, detail menampilkan PAID dan pembayaran. Buka/cetak struk 80 mm dari order tersebut melalui dialog cetak browser.

Checkout menghitung tagihan dari snapshot harga detail, mengunci order dan bahan, memeriksa stok/resep, lalu menyimpan payment, pengurangan stok, ledger, status dan audit dalam satu transaksi. Jika stok kurang, seluruh perubahan checkout dibatalkan. Retry checkout PAID mengembalikan order yang sama tanpa pembayaran/pengurangan stok kedua. Nominal pembayaran CASH adalah nilai tagihan, bukan seluruh uang tunai yang diterima.

Jika draft berubah pada tab lain, server menolak versi lama. Muat ulang draft dan tinjau ulang sebelum menyimpan. Simpan draft sebelum menutup tab; pemulihan keranjang tab bukan pengganti penyimpanan PostgreSQL.

### Modul owner

| Halaman        | Operasi yang tersedia dan batasnya                                                                                                                                                                                                                                                                |
| -------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `/dashboard`   | Ringkasan PAID, jumlah transaksi/item, biaya, menu terjual, grafik aktual, transaksi terbaru dan stok perlu perhatian. Periode hari ini/7/30 hari atau tanggal; indikator stok menunjukkan saldo terkini.                                                                                         |
| `/menu`        | Tambah, baca/cari, edit nama/harga/status, dan hapus bila belum direferensikan serta lolos FK. Menu yang sudah pernah dipesan **dinonaktifkan**, bukan dihapus. Harga baru tidak mengubah snapshot order lama.                                                                                    |
| `/bahan`       | Tambah/edit bahan dan stok minimum, baca saldo/ledger, hapus jika tidak dipakai resep/ledger. Bahan baru bersaldo nol. RESTOCK menambah saldo; PENYESUAIAN menetapkan saldo akhir hasil opname. Alasan wajib. Stok minimum hanya penanda, bukan saldo awal. Satuan bersejarah tidak bebas diubah. |
| `/resep`       | Pilih menu, tambah/hapus baris bahan dan simpan komposisi atomik. Takaran harus positif dan bahan tidak duplikat. Checkout menu tanpa resep diblokir.                                                                                                                                             |
| `/pengeluaran` | Tambah, baca/cari, edit dan hapus biaya dengan konfirmasi/audit. Total mengikuti rentang tanggal; daftar catatan menggunakan pencarian dan pagination tersendiri.                                                                                                                                 |
| `/karyawan`    | Tambah, baca/cari, edit dan hapus aman. Karyawan dengan riwayat gaji **dinonaktifkan**, bukan dihapus permanen.                                                                                                                                                                                   |
| `/gaji`        | Tambah, baca/cari, edit nominal/tanggal pembayaran dan hapus entri simulasi. Key adalah pasangan karyawan dan periode; periode wajib tanggal 1. Edit tidak mengganti pasangan key tersebut.                                                                                                       |
| `/laporan`     | Filter tanggal, omzet PAID, CASH/QRIS, menu terjual, penjualan per kasir, biaya, gaji dan estimasi bahan. Tombol ekspor mengunduh CSV sesuai periode.                                                                                                                                             |
| `/pengguna`    | **Daftar akun/peran/status dan reset password saja**, bukan CRUD akun penuh. Reset oleh owner memerlukan password baru minimal 12 karakter dan konfirmasi.                                                                                                                                        |

Gunakan mutasi stok melalui aplikasi agar perubahan memiliki ledger. Estimasi pemakaian bahan historis pada laporan memakai **resep saat ini**, sedangkan ledger mencatat mutasi aktual sejak operasional aplikasi. Gaji mengikuti bulan periode, bukan selalu tanggal pembayaran. **Omzet dikurangi pengeluaran belum dapat disebut laba**, karena HPP belum dihitung.

## Troubleshooting

| Kendala                                            | Langkah pemeriksaan                                                                                                                                                                                                                                                                              |
| -------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `could not find driver` / pdo_pgsql tidak tersedia | Periksa `php -m`. Pasang/aktifkan extension PostgreSQL untuk versi PHP CLI yang benar, lalu mulai ulang proses PHP. `mbstring` juga harus tersedia.                                                                                                                                              |
| Koneksi PostgreSQL gagal                           | Periksa host, port, nama DB, akun, password, layanan PostgreSQL dan kebijakan autentikasinya. Jalankan `php app/console.php db:check`. Jangan membagikan isi `.env` atau DSN yang mengandung secret.                                                                                             |
| Tabel tidak ditemukan / bukan 15 tabel             | Pastikan import dilakukan pada DB yang sama dengan `DB_NAME`, dengan schema `teh_sari`. Jangan mengubah schema ke public atau mengimpor ulang ke DB berisi data untuk mencoba memperbaikinya.                                                                                                    |
| `permission denied` pada schema/tabel/sequence     | Gunakan akun pengimpor atau minta pemilik objek memberikan izin yang sesuai pada role existing, seperti contoh di atas. Menjadikan akun superuser bukan langkah perbaikan runtime yang diperlukan.                                                                                               |
| Import menyebut objek sudah ada                    | Database/schema tujuan kemungkinan tidak kosong atau import sebelumnya terhenti. Backup dan periksa isinya; gunakan database kosong terpisah, bukan perintah penghapusan otomatis.                                                                                                               |
| Port 8000 sudah dipakai                            | Hentikan server demo yang Anda miliki atau pilih port lain. Ubah angka pada `php -S` dan sesuaikan `APP_URL`; `DB_PORT` adalah port PostgreSQL, bukan port web.                                                                                                                                  |
| Login gagal setelah import                         | Pastikan APP_ENV=local, flag demo true dan kedua konfigurasi akun lengkap. Setelah penanda pertama tersimpan, perubahan `.env` diabaikan sampai `demo:reinitialize --confirm` dijalankan secara sengaja. DB_USER bukan username login web. Jika percobaan gagal berulang, tunggu cooldown login. |
| Session/CSRF kedaluwarsa atau kembali ke login     | Pakai host yang konsisten, izinkan cookie dan login kembali setelah timeout. Untuk demo HTTP, gunakan APP_URL berawalan HTTP; pengaturan HTTPS mengaktifkan cookie Secure. Muat ulang form sebelum mencoba lagi.                                                                                 |
| Direktori runtime tidak bisa dibuat/ditulis        | Jalankan PHP dengan akun OS yang mempunyai akses ke temporary sistem. Direktori aplikasi harus privat; jangan membuka izinnya menjadi 777 atau menaruh session/kredensial di public.                                                                                                             |
| CSS/JS 404 atau tampilan tidak interaktif          | Jalankan perintah dari root clean dengan `-t public public/router.php`. Buka URL root, bukan menambahkan nama folder atau public pada URL. Pastikan `public/assets/` lengkap, JavaScript aktif, lalu muat ulang cache browser.                                                                   |
| Dashboard/laporan kosong                           | Periksa rentang tanggal. Transaksi pada dump ini mencakup **1 November–1 Desember 2026**. Hari ini mengikuti waktu server; draft/canceled tidak masuk omzet.                                                                                                                                     |
| Checkout stok/resep ditolak                        | Owner melengkapi resep atau mencatat restock/opname, kemudian kasir meninjau draft dan mengulangi checkout. Jangan mengubah stok langsung lewat SQL untuk melewati ledger.                                                                                                                       |

## Keamanan, batasan, dan status verifikasi

- `.env`, password, file hasil reset demo, session dan log bersifat privat. **Jangan masukkan ke Git, ZIP pengumpulan, atau folder public.** `.env.example` hanya contoh aman; jangan mengisinya dengan secret nyata.
- Query memakai PDO prepared statements/bound parameters; tabel/kolom dinamis berasal dari allowlist. Output tak tepercaya di-escape, mutasi POST memakai CSRF, dan akses owner/kepemilikan order diperiksa server. Login memakai hash password, regenerasi session dan pembatasan percobaan gagal.
- QRIS hanya **pencatatan pembayaran yang dikonfirmasi manual**. Tidak ada gateway atau verifikasi otomatis provider. Aplikasi tidak dapat mengetahui pesanan fisik yang tidak pernah diinput operator; rekonsiliasi stok tetap memerlukan opname.
- `php -S` hanya untuk development/demo lokal. Untuk akses publik, gunakan web server production ber-HTTPS dengan **document root `public/`**, akun OS/DB berizin sesuai kebutuhan, dan konfigurasi session yang sesuai HTTPS.
- Fitur akun default telah diuji pada fixture PostgreSQL terpisah: akun impor dan baru, request pertama paralel, password pengguna setelah restart, mode production/disabled, rollback, serta penerapan ulang eksplisit. Regresi login, checkout, stok dan transaksi lama juga dijalankan. Database pribadi tidak diakses atau diubah; koneksi PostgreSQL Anda tetap perlu dikonfigurasi sendiri.

Inisialisasi akun default terintegrasi melalui bootstrap request web; command CLI hanya untuk penerapan ulang yang disengaja atau pemeliharaan. Koneksi PostgreSQL, hak akses, dan informasi login lokal tetap perlu disiapkan pemilik instalasi.
