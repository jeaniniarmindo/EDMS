# Panduan Instalasi EDMS

EDMS (Electronic Document Management System) berjalan di XAMPP untuk Windows.
Ikuti langkah di bawah secara berurutan.

---

## 1. Kebutuhan

| Komponen | Versi |
|---|---|
| XAMPP | dengan PHP 8.0 atau lebih baru dan MariaDB 10.4 atau lebih baru |
| Browser | Chrome, Edge, atau Firefox versi terbaru |

### Ekstensi PHP yang wajib aktif

`pdo_mysql`, `fileinfo`, `zip`, `mbstring`

**Cara mengecek:** buka Command Prompt, lalu jalankan:

```
C:\xampp\php\php.exe -m
```

Keempat nama di atas harus muncul di daftar.

**Jika ada yang belum aktif:**

1. Buka XAMPP Control Panel, klik tombol **Config** di baris Apache, lalu pilih **PHP (php.ini)**.
2. Cari baris berikut (tekan Ctrl+F), lalu hapus tanda titik koma `;` di depannya:
   ```
   extension=fileinfo
   extension=mbstring
   extension=pdo_mysql
   extension=zip
   ```
   Di XAMPP, `zip` biasanya sudah aktif bawaan dan tidak punya baris sendiri.
   Tambahkan `extension=zip` hanya jika `zip` tidak muncul di `php -m`.
3. Simpan file, lalu di XAMPP Control Panel klik **Stop** dan **Start** pada Apache.

---

## 2. Langkah instalasi

### a. Copy folder aplikasi

Copy seluruh folder aplikasi ke:

```
C:\xampp\htdocs\edms
```

### b. Jalankan XAMPP

Di XAMPP Control Panel, klik **Start** pada **Apache** dan **MySQL**.

### c. Import database

1. Buka `http://localhost/phpmyadmin`.
2. Klik tab **Import**.
3. Klik **Choose File**, lalu pilih `C:\xampp\htdocs\edms\database\edms_full.sql`.
4. Klik **Import** (atau **Go**) di bagian bawah.
5. Jika berhasil, database **edms** muncul di kiri dengan 18 tabel.

> ⚠️ `edms_full.sql` **menghapus database `edms` yang sudah ada**. Pakai hanya untuk
> instalasi baru. Untuk database yang sudah berisi data, baca bagian 7.

### d. Cek pengaturan koneksi: `config/db.php`

> Jika Anda mengambil proyek dari GitHub, file `config/db.php` tidak ikut (karena berisi
> password). Salin `config/db.example.php` menjadi `config/db.php`, lalu sesuaikan isinya.

```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'edms');
define('DB_USER', 'root');
define('DB_PASS', '');        // XAMPP: password root biasanya kosong
```

### e. Cek alamat aplikasi: `includes/auth.php`

```php
define('BASE_URL', '/edms/public');
```

Nama folder di sini **harus sama persis** dengan nama folder di `htdocs`.
Jika foldernya `C:\xampp\htdocs\EDMS`, isi `'/EDMS/public'`.

### f. Folder `uploads/`

1. Pastikan folder `C:\xampp\htdocs\edms\uploads` ada. Jika belum, buat folder baru bernama `uploads`.
2. File dokumen disimpan di sini, jadi folder ini harus bisa ditulis. Di Windows dengan XAMPP biasanya sudah otomatis bisa.

### g. Pastikan file pengaman `.htaccess` ada

File-file ini mencegah orang membuka file rahasia lewat browser.

| Lokasi | Isi file |
|---|---|
| `.htaccess` (folder utama) | `Require all denied` |
| `public/.htaccess` | `Require all granted` dan `Options -Indexes` |
| `uploads/.htaccess` | `Require all denied` |
| `config/.htaccess` | `Require all denied` |
| `includes/.htaccess` | `Require all denied` |
| `database/.htaccess` | `Require all denied` |

**Cara mengecek:** buka `http://localhost/edms/uploads/` di browser.
Harus muncul **403 Forbidden**. Jika isi folder terlihat, file `.htaccess` belum benar.

### h. Buka aplikasi

```
http://localhost/edms/public/login.php
```

---

## 3. Pengaturan upload di php.ini

Agar file sampai 20 MB bisa diupload, buka **php.ini** (lihat langkah 1) lalu ubah:

```
upload_max_filesize = 25M
post_max_size = 25M
```

Nilai yang lebih besar (misalnya 40M) juga boleh.
Simpan, lalu **Stop** dan **Start** Apache.

### Disarankan: batas data MySQL

Supaya teks pencarian dari dokumen besar bisa disimpan penuh:

1. Di XAMPP Control Panel, klik **Config** di baris MySQL, lalu pilih **my.ini**.
2. Di bagian `[mysqld]`, ubah `max_allowed_packet=1M` menjadi `max_allowed_packet=16M`.
3. Simpan, lalu **Stop** dan **Start** MySQL.

---

## 4. Opsional: pdftotext (pembacaan PDF lebih akurat)

Tanpa langkah ini, pencarian tetap jalan karena aplikasi punya pembaca PDF bawaan,
tetapi hasilnya kurang akurat untuk sebagian PDF.

1. Unduh Poppler untuk Windows: https://github.com/oschwartz10612/poppler-windows/releases
   (file `Release-xx.x.x-0.zip`).
2. Ekstrak ke `C:\poppler`, sehingga ada file `C:\poppler\Library\bin\pdftotext.exe`.
3. Buka `config/db.php`, lalu ubah barisnya menjadi:
   ```php
   define('PDFTOTEXT_PATH', 'C:\\poppler\\Library\\bin\\pdftotext.exe');
   ```
4. Login sebagai admin, buka **Admin → Reindex pencarian**, lalu klik **Ulangi yang gagal**
   dan **Proses 20 berikutnya**.

---

## 5. Akun demo

Password semua akun: **admin123**

| Email | Role | Departemen |
|---|---|---|
| admin@edms.local | Admin | Information Technology |
| manager@edms.local | Manager | Finance |
| staff@edms.local | Staff | Finance |
| viewer@edms.local | Viewer | Finance |

> ⚠️ **Segera ganti password** semua akun demo setelah login pertama
> (menu nama user di kanan atas → **Profil & password**). Jika aplikasi akan dipakai
> orang lain, nonaktifkan atau hapus akun demo yang tidak dipakai.
>
> Saat aplikasi sudah dipakai sungguhan, ubah `define('APP_DEBUG', true);` menjadi
> `false` di `config/db.php` agar pesan error teknis tidak terlihat oleh pengguna.

---

## 6. Troubleshooting

### "Koneksi database gagal"

- Pastikan **MySQL** di XAMPP Control Panel berstatus hijau (Running).
- Cek `config/db.php`: `DB_NAME` harus `edms`, `DB_USER` biasanya `root`, dan `DB_PASS` kosong
  kecuali Anda pernah memberi password pada root.
- Pastikan database `edms` sudah ada di phpMyAdmin (langkah 2c).
- Jika MySQL tidak mau start, biasanya port 3306 dipakai program lain. Tutup program
  database lain, atau lihat tombol **Logs** di XAMPP.

### "Folder uploads tidak bisa dibuat" atau "File gagal disimpan"

- Pastikan folder `uploads` ada di dalam folder aplikasi (langkah 2f).
- Klik kanan folder `uploads`, pilih **Properties**, lalu buka tab **General**. Pastikan **Read-only** tidak dicentang.
- Jika folder aplikasi ada di dalam OneDrive atau folder yang dilindungi, pindahkan ke `C:\xampp\htdocs`.
- Cek `upload_max_filesize` dan `post_max_size` di php.ini (bagian 3).

### Akun terkunci ("terlalu banyak percobaan gagal")

Akun dikunci otomatis setelah 5 kali salah password. Untuk membukanya:
phpMyAdmin → database **edms** → tab **SQL** → jalankan (ganti emailnya):

```sql
UPDATE users SET failed_logins = 0, is_active = 1 WHERE email = 'staff@edms.local';
```

### Lupa password admin

phpMyAdmin → database **edms** → tab **SQL** → jalankan:

```sql
UPDATE users
SET password = '$2y$10$4cohBbavxkWg.d.ZGaQYne2zos9S/TpG/QCT31Fv3uQ3hbTf.TtV.',
    failed_logins = 0,
    is_active = 1,
    must_change_password = 1
WHERE email = 'admin@edms.local';
```

Password menjadi **admin123**, dan aplikasi akan meminta Anda menggantinya saat login.

### Halaman `http://localhost/edms/public/` menampilkan 403

Ini normal. Buka langsung `http://localhost/edms/public/login.php`.

---

## 7. Database yang sudah berisi data (upgrade)

Jika Anda **sudah memakai EDMS** dan hanya memperbarui aplikasinya,
**jangan** import `edms_full.sql`. Pakai `database/upgrade_existing.sql`:

1. Backup dulu: phpMyAdmin → klik **edms** → tab **Export** → **Go**.
2. Klik database **edms** di kiri, buka tab **Import**, pilih `database/upgrade_existing.sql`, lalu klik **Go**.
3. File ini hanya menambah tabel, kolom, dan index yang belum ada. Tidak ada data yang dihapus,
   dan file ini aman dijalankan lebih dari sekali.
4. Setelah itu buka **Admin → Reindex pencarian** dan klik **Proses 20 berikutnya**
   sampai angka "Menunggu" menjadi 0.
