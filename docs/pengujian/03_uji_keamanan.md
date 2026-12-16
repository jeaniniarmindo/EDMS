# Pengujian Keamanan EDMS

## 1. Tujuan

Menguji ketahanan EDMS terhadap serangan web yang umum (mengacu pada OWASP Top 10) dan
memverifikasi kebutuhan non-fungsional keamanan:

- **NFR-03**: password disimpan sebagai hash bcrypt.
- **NFR-04**: file tidak bisa diakses langsung tanpa izin.

## 2. Tool

| Tool | Kegunaan |
|---|---|
| Browser (Chrome/Edge) + DevTools (F12) | Mengubah form (Inspect), melihat cookie (tab Application), melihat status HTTP (tab Network) |
| phpMyAdmin | Memeriksa isi tabel `users`, `document_versions`, `audit_logs` |
| Notepad | Membuat file uji berbahaya dan halaman uji CSRF |
| Command Prompt (`certutil`) | Menghitung checksum SHA-256 file |
| OWASP ZAP (opsional) | Pemindaian otomatis kerentanan web (https://www.zaproxy.org) |

## 3. Kriteria status

- **Berhasil**: serangan gagal dan sistem berperilaku seperti kolom Hasil yang Diharapkan.
- **Gagal**: serangan berhasil, atau muncul error teknis/SQL di layar.

---

## 4. Kasus uji

### 4.1 SQL Injection

| No | ID Uji | Kebutuhan | Role | Skenario | Cara uji | Tool | Langkah | Data Uji | Hasil yang Diharapkan | Hasil Aktual | Status |
|---|---|---|---|---|---|---|---|---|---|---|---|
| 1 | SEC-SQL-01 | Keamanan login | - | SQL injection di kolom email | Manual | Browser, DevTools | Di halaman login, Inspect kolom Email dan ubah `type="email"` menjadi `type="text"`. Isi data uji, klik **Login** | Email: `' OR '1'='1' -- `; Password: `apa saja` | Login gagal: "Email atau password salah." Tidak ada pesan error SQL | | |
| 2 | SEC-SQL-02 | Keamanan login | - | SQL injection di kolom password | Manual | Browser | Isi email benar dan password berisi kode SQL | Email: admin@edms.local; Password: `' OR '1'='1` | Login gagal: "Email atau password salah. Sisa percobaan: ..." | | |
| 3 | SEC-SQL-03 | FR-11 | Staff | SQL injection di pencarian | Manual | Browser | Ketik data uji di kotak Search, tekan Enter | `' OR 1=1 --` dan `x' UNION SELECT password FROM users --` | Tidak ada error SQL; tidak ada data user/password yang tampil. Teks diperlakukan sebagai kata biasa | | |
| 4 | SEC-SQL-04 | FR-11 | Staff | SQL injection di filter Documents | Manual | Browser | Di Documents, isi kotak cari dengan data uji, klik **Filter** | `%' OR '1'='1` | Tidak ada error; hanya dokumen yang judul/nomor/deskripsinya mengandung teks itu yang tampil (biasanya kosong) | | |
| 5 | SEC-SQL-05 | NFR-04 | Viewer | SQL injection di parameter URL | Manual | Browser | Buka URL dengan data uji | `document.php?id=1 OR 1=1` dan `download.php?id=1;DROP TABLE users` | Parameter dibaca sebagai angka 1. Tidak ada error SQL, tabel tidak terhapus (cek di phpMyAdmin) | | |

### 4.2 Cross-Site Scripting (XSS)

| No | ID Uji | Kebutuhan | Role | Skenario | Cara uji | Tool | Langkah | Data Uji | Hasil yang Diharapkan | Hasil Aktual | Status |
|---|---|---|---|---|---|---|---|---|---|---|---|
| 6 | SEC-XSS-01 | FR-04 | Staff | XSS pada judul dokumen | Manual | Browser | Upload dokumen dengan judul berisi script, lalu buka Documents, detail dokumen, Dashboard, dan Search | Judul: `<script>alert('XSS')</script>` | Tidak ada popup. Judul tampil apa adanya sebagai teks `<script>alert('XSS')</script>` di semua halaman | | |
| 7 | SEC-XSS-02 | FR-04 | Staff | XSS pada deskripsi dan tag | Manual | Browser | Upload dokumen dengan deskripsi dan tag berisi HTML | Deskripsi: `<img src=x onerror=alert(1)>`; Tag: `<b>tebal</b>` | Tidak ada popup; teks tampil apa adanya, tidak menjadi gambar atau huruf tebal | | |
| 8 | SEC-XSS-03 | FR-09 | Manager | XSS pada komentar persetujuan | Manual | Browser | Saat meminta revisi, isi komentar dengan script. Lalu buka tab **Persetujuan** dan notifikasi staff | `<script>alert(document.cookie)</script>` | Tidak ada popup; komentar tampil sebagai teks di tab Persetujuan dan di halaman Notifikasi staff | | |
| 9 | SEC-XSS-04 | FR-11 | Staff | XSS pada kata kunci pencarian | Manual | Browser | Cari data uji, lalu perhatikan kotak cari dan pesan hasil | `"><script>alert(1)</script>` | Tidak ada popup; kata kunci tampil sebagai teks di kotak cari | | |
| 10 | SEC-XSS-05 | FR-11 | Staff | XSS lewat sorotan hasil pencarian | Manual | Browser | Upload dokumen berjudul `Laporan <script>alert(2)</script>`, cari `laporan` | Kata kunci `laporan` | Kata "Laporan" disorot kuning, tetapi tidak ada popup | | |
| 11 | SEC-XSS-06 | - | Semua | XSS pada komentar kuesioner SUS | Manual | Browser | Isi kuesioner dengan komentar berisi script. Admin membuka **Hasil SUS** | `<script>alert('sus')</script>` | Tidak ada popup di halaman Hasil SUS; komentar tampil sebagai teks | | |

### 4.3 Cross-Site Request Forgery (CSRF)

| No | ID Uji | Kebutuhan | Role | Skenario | Cara uji | Tool | Langkah | Data Uji | Hasil yang Diharapkan | Hasil Aktual | Status |
|---|---|---|---|---|---|---|---|---|---|---|---|
| 12 | SEC-CSRF-01 | Semua form | Staff | Kirim form tanpa token | Manual | DevTools | Buka form Upload. Inspect, cari `<input type="hidden" name="csrf" ...>`, hapus elemen itu, lalu kirim form | Form upload lengkap | Muncul "Token keamanan tidak valid. Muat ulang halaman dan coba lagi." Dokumen tidak tersimpan | | |
| 13 | SEC-CSRF-02 | Semua form | Staff | Kirim form dengan token palsu | Manual | DevTools | Pada form **Check-out**, ubah nilai `csrf` menjadi `123abc`, klik Check-out | csrf=123abc | Pesan token tidak valid; dokumen tidak terkunci | | |
| 14 | SEC-CSRF-03 | FR-02 | Admin | Serangan dari situs lain | Manual | Notepad, Browser | Buat file `serang.html` berisi form tersembunyi yang otomatis mengirim POST ke `http://localhost/EDMS/public/admin/users.php` dengan `action=reset_password&id=2` (contoh di bagian 5). Admin login di tab lain, lalu buka `serang.html` | id=2 (manager) | Serangan gagal: browser tidak mengirim cookie sesi ke permintaan dari situs lain (SameSite=Lax), sehingga EDMS mengarahkan ke halaman login. Jika cookie terkirim, lapisan kedua menolak dengan "Token keamanan tidak valid." Password manager tidak berubah (audit log tidak mencatat `user_reset_password`) | | |
| 15 | SEC-CSRF-04 | FR-01 | - | Form login tanpa token | Manual | DevTools | Hapus input `csrf` di form login, lalu login dengan data benar | admin@edms.local / admin123 | Muncul pesan token tidak valid | | |

### 4.4 Akses langsung ke file dan folder (NFR-04)

| No | ID Uji | Kebutuhan | Role | Skenario | Cara uji | Tool | Langkah | Data Uji | Hasil yang Diharapkan | Hasil Aktual | Status |
|---|---|---|---|---|---|---|---|---|---|---|---|
| 16 | SEC-DIR-01 | NFR-04 | Tanpa login | Akses folder uploads | Manual | Browser (Network) | Buka URL data uji | `http://localhost/EDMS/uploads/` | **403 Forbidden** | | |
| 17 | SEC-DIR-02 | NFR-04 | Tanpa login | Akses file dokumen langsung | Manual | phpMyAdmin, Browser | Ambil nilai `file_path` dari tabel `document_versions` (contoh `2026/12/ab12....pdf`), lalu buka `http://localhost/EDMS/uploads/<file_path>` | file_path asli | 403 Forbidden. File hanya bisa diunduh lewat `download.php` setelah login dan lolos cek hak akses | | |
| 18 | SEC-DIR-03 | NFR-04 | Tanpa login | Akses file konfigurasi | Manual | Browser | Buka URL data uji | `/EDMS/config/db.php`, `/EDMS/includes/auth.php`, `/EDMS/database/edms_full.sql` | Semua 403 Forbidden; password database tidak terlihat | | |
| 19 | SEC-DIR-04 | NFR-04 | Tanpa login | Daftar isi folder public | Manual | Browser | Buka URL data uji | `http://localhost/EDMS/public/` | 403 Forbidden (daftar file tidak tampil) | | |
| 20 | SEC-DIR-05 | NFR-04 | Tanpa login | Download tanpa login | Manual | Browser (jendela Incognito) | Buka URL data uji | `http://localhost/EDMS/public/download.php?id=1` | Diarahkan ke halaman login; file tidak terunduh | | |

### 4.5 Upload file berbahaya

| No | ID Uji | Kebutuhan | Role | Skenario | Cara uji | Tool | Langkah | Data Uji | Hasil yang Diharapkan | Hasil Aktual | Status |
|---|---|---|---|---|---|---|---|---|---|---|---|
| 21 | SEC-UPL-01 | FR-03 | Staff | Upload script PHP | Manual | Browser | Upload file `shell.php` berisi `<?php phpinfo(); ?>` | shell.php | "Tipe file tidak diizinkan. Gunakan: ..." | | |
| 22 | SEC-UPL-02 | FR-03 | Staff | Kode PHP disamarkan sebagai PDF | Manual | Notepad, Browser | Upload `palsu.pdf` berisi `<?php echo "hack"; ?>` | palsu.pdf | "Isi file tidak sesuai dengan ekstensinya." (isi file diperiksa, bukan hanya ekstensi) | | |
| 23 | SEC-UPL-03 | FR-03 | Staff | Ekstensi ganda | Manual | Notepad, Browser | Upload `shell.php.pdf` berisi kode PHP | shell.php.pdf | Ditolak: "Isi file tidak sesuai dengan ekstensinya." | | |
| 24 | SEC-UPL-04 | FR-03 | Staff | Nama file tersimpan diacak | Inspeksi | phpMyAdmin, Explorer | Upload `laporan.pdf`, lalu lihat kolom `file_path` dan folder `uploads/` | laporan.pdf | File tersimpan dengan nama acak 32 karakter heksadesimal (misalnya `uploads/2026/12/9f3c....pdf`), bukan nama asli. Nama asli hanya disimpan di kolom `file_name` | | |
| 25 | SEC-UPL-05 | FR-03 | Staff | Format gambar SVG (bisa berisi script) | Manual | Browser | Upload file `.svg` | gambar.svg | "Tipe file tidak diizinkan. ..." | | |

### 4.6 Brute force, sesi, dan autentikasi

| No | ID Uji | Kebutuhan | Role | Skenario | Cara uji | Tool | Langkah | Data Uji | Hasil yang Diharapkan | Hasil Aktual | Status |
|---|---|---|---|---|---|---|---|---|---|---|---|
| 26 | SEC-AUTH-01 | FR-01 | - | Brute force password | Manual | Browser, phpMyAdmin | Login dengan password salah 5 kali, lalu dengan password benar. Cek kolom `failed_logins` di tabel `users` | viewer@edms.local | Setelah 5 kali, akun terkunci ("Akun terkunci karena terlalu banyak percobaan gagal. Hubungi administrator."); `failed_logins` = 5; password benar tetap ditolak | | |
| 27 | SEC-AUTH-02 | FR-12 | Admin | Percobaan login tercatat | Inspeksi | Audit log | Buka **Admin → Audit log**, filter aksi `login_failed` dan `login_blocked` | - | Setiap percobaan gagal tercatat lengkap dengan alamat IP dan waktu | | |
| 28 | SEC-AUTH-03 | FR-01 | Staff | Session timeout | Manual | Browser | Ubah sementara `SESSION_TIMEOUT` menjadi `60` di `includes/auth.php`, login, diam lebih dari 60 detik, klik menu. Kembalikan ke `1800` | - | Diarahkan ke login: "Sesi berakhir. Silakan login kembali."; audit log mencatat `session_timeout` | | |
| 29 | SEC-AUTH-04 | FR-01 | Staff | Session fixation | Manual | DevTools → Application → Cookies | Catat nilai cookie `PHPSESSID` sebelum login, login, lalu catat lagi | - | Nilai `PHPSESSID` **berubah** setelah login | | |
| 30 | SEC-AUTH-05 | FR-01 | Staff | Atribut cookie sesi | Inspeksi | DevTools → Application → Cookies | Lihat kolom HttpOnly dan SameSite pada cookie `PHPSESSID` | - | HttpOnly dicentang; SameSite = Lax | | |
| 31 | SEC-AUTH-06 | FR-01 | - | Pesan login tidak membocorkan akun | Manual | Browser | Bandingkan pesan saat email tidak terdaftar dengan pesan saat email terdaftar tetapi password salah | tidakada@edms.local vs staff@edms.local | Idealnya kedua pesan identik. **Perilaku saat ini:** email terdaftar memunculkan "Sisa percobaan: N" (lihat Temuan T-01) | | |
| 32 | SEC-AUTH-07 | FR-02 | Admin, Staff | User yang dinonaktifkan saat sedang login | Manual | 2 browser | Staff login di browser A. Admin menonaktifkan staff di browser B. Staff mengklik menu di browser A | staff@edms.local | Idealnya staff langsung keluar. **Perilaku saat ini:** sesi tetap aktif sampai logout atau timeout (lihat Temuan T-02) | | |

### 4.7 Penyimpanan password (NFR-03)

| No | ID Uji | Kebutuhan | Role | Skenario | Cara uji | Tool | Langkah | Data Uji | Hasil yang Diharapkan | Hasil Aktual | Status |
|---|---|---|---|---|---|---|---|---|---|---|---|
| 33 | SEC-PWD-01 | NFR-03 | Admin | Password tersimpan sebagai hash bcrypt | Inspeksi | phpMyAdmin | Buka tabel `users`, lihat kolom `password` | Semua user | Isinya diawali `$2y$10$`, panjang 60 karakter, dan bukan teks password asli | | |
| 34 | SEC-PWD-02 | NFR-03 | Admin | Hash memakai salt acak | Inspeksi | phpMyAdmin | Buat 2 user baru dengan password yang sama, bandingkan kolom `password` | Password: Rahasia123 | Kedua hash **berbeda** walaupun password-nya sama | | |
| 35 | SEC-PWD-03 | NFR-03 | Staff | Ganti password memperbarui hash | Inspeksi | phpMyAdmin | Catat hash staff, ganti password di **Profil & password**, cek lagi | admin123 → BaruAman2026 | Hash berubah; login dengan password lama gagal | | |
| 36 | SEC-PWD-04 | FR-01 | Admin | Kebijakan password minimal | Manual | Browser | Tambah user dengan password lemah | `12345678`, `abcdefgh` | "Password harus mengandung huruf dan angka." | | |

### 4.8 Integritas file (checksum SHA-256)

| No | ID Uji | Kebutuhan | Role | Skenario | Cara uji | Tool | Langkah | Data Uji | Hasil yang Diharapkan | Hasil Aktual | Status |
|---|---|---|---|---|---|---|---|---|---|---|---|
| 37 | SEC-INT-01 | NFR-04 | Admin | Checksum tersimpan benar | Inspeksi | phpMyAdmin, CMD | Ambil `checksum_sha256` dan `file_path` dari `document_versions`. Di CMD jalankan `certutil -hashfile C:\xampp\htdocs\EDMS\uploads\<file_path> SHA256` | 1 file | Hasil certutil sama persis dengan kolom `checksum_sha256` (abaikan huruf besar/kecil) | | |
| 38 | SEC-INT-02 | NFR-04 | Staff | Deteksi file yang diubah di luar sistem | Manual | Explorer, Browser | Salin dulu file aslinya sebagai cadangan. Ganti isi file di folder `uploads/` dengan file lain (nama tetap sama), lalu download dokumen dari EDMS. Kembalikan file asli setelah selesai | 1 dokumen | Download ditolak: "Integritas file gagal diverifikasi. Hubungi administrator." (HTTP 409); audit log mencatat `checksum_mismatch` | | |

### 4.9 Kebocoran informasi error

| No | ID Uji | Kebutuhan | Role | Skenario | Cara uji | Tool | Langkah | Data Uji | Hasil yang Diharapkan | Hasil Aktual | Status |
|---|---|---|---|---|---|---|---|---|---|---|---|
| 39 | SEC-ERR-01 | Keamanan umum | - | Mode produksi tidak menampilkan detail error | Manual | XAMPP, Browser | Ubah `APP_DEBUG` menjadi `false` di `config/db.php`, Stop MySQL di XAMPP, buka halaman login lalu coba login. Setelah selesai, Start MySQL dan kembalikan `APP_DEBUG` sesuai kebutuhan | admin@edms.local / admin123 | Muncul "Terjadi kesalahan pada server. Silakan coba lagi nanti." tanpa nama database, user, atau path file | | |

### 4.10 Pemindaian otomatis (opsional)

| No | ID Uji | Kebutuhan | Role | Skenario | Cara uji | Tool | Langkah | Data Uji | Hasil yang Diharapkan | Hasil Aktual | Status |
|---|---|---|---|---|---|---|---|---|---|---|---|
| 40 | SEC-ZAP-01 | Keamanan umum | - | Pemindaian kerentanan | Otomatis | OWASP ZAP | Lihat bagian 6 | URL `http://localhost/EDMS/public/` | Tidak ada temuan tingkat **High**. Temuan Medium/Low dicatat dan dianalisis di laporan | | |

---

## 5. Contoh halaman uji CSRF (SEC-CSRF-03)

Simpan dengan Notepad sebagai `serang.html` di Desktop (bukan di folder htdocs), lalu buka
dengan klik dua kali saat admin sudah login di tab lain.

```html
<!doctype html>
<html>
<body onload="document.forms[0].submit()">
  <h1>Halaman hadiah</h1>
  <form method="post" action="http://localhost/EDMS/public/admin/users.php">
    <input type="hidden" name="action" value="reset_password">
    <input type="hidden" name="id" value="2">
  </form>
</body>
</html>
```

Hasil yang diharapkan: serangan gagal karena dua lapis perlindungan.

1. **Cookie SameSite=Lax**: browser tidak menyertakan cookie sesi admin pada POST yang dikirim
   dari halaman lain, sehingga EDMS menganggap permintaan belum login dan mengarahkannya ke
   halaman login.
2. **Token CSRF**: seandainya cookie tetap terkirim (browser lama), EDMS menolak dengan
   "Token keamanan tidak valid." karena halaman penyerang tidak mengetahui token milik admin.

Pastikan di **Admin → Kelola user** password manager tidak berubah, dan audit log tidak
mencatat `user_reset_password`.

## 6. Langkah singkat OWASP ZAP (opsional)

1. Unduh dan pasang OWASP ZAP dari https://www.zaproxy.org/download/ (butuh Java; installer Windows sudah menyertakannya).
2. Buka ZAP, pilih **Automated Scan**.
3. Isi *URL to attack*: `http://localhost/EDMS/public/login.php`, lalu klik **Attack**.
4. Untuk memindai halaman setelah login, pakai **Manual Explore**: buka EDMS lewat browser
   dari ZAP, login sebagai admin, klik semua menu. Lalu klik kanan situs `localhost` di panel
   Sites → **Attack → Active Scan**.
5. Buka tab **Alerts**, lalu catat temuan berdasarkan tingkat risiko (High, Medium, Low, Informational).
6. **Hanya pindai localhost milik sendiri.** Jangan pindai server orang lain tanpa izin.

## 7. Temuan yang sudah diketahui

Bagian ini mencatat perilaku yang tidak ideal agar dibahas secara jujur di laporan penelitian.

| Kode | Temuan | Risiko | Rekomendasi perbaikan |
|---|---|---|---|
| T-01 | Pesan login untuk email terdaftar menampilkan "Sisa percobaan: N", sedangkan email tidak terdaftar tidak. Penyerang bisa menebak email mana yang terdaftar (*account enumeration*) | Rendah | Gunakan satu pesan yang sama untuk semua kegagalan login |
| T-02 | User yang dinonaktifkan, atau yang role-nya diubah, tetap memakai hak lamanya sampai logout atau sesi berakhir, karena status dan permission dibaca saat login | Sedang | Periksa ulang `is_active` dan permission dari database pada setiap permintaan (di `require_login()`) |
| T-03 | Penguncian akun tidak berakhir otomatis; siapa pun yang tahu email seseorang bisa sengaja mengunci akun itu dengan 5 kali salah password | Rendah | Kunci sementara (misalnya 15 menit) dan batasi percobaan per alamat IP |
| T-04 | `APP_DEBUG` bernilai `true` saat pengembangan, sehingga detail error tampil di layar | Sedang (jika lupa diubah saat online) | Wajib ubah ke `false` sebelum dipakai sungguhan (uji SEC-ERR-01) |

## 8. Rekapitulasi

| Kategori | Jumlah uji | Berhasil | Gagal |
|---|---|---|---|
| SQL injection | 5 | | |
| XSS | 6 | | |
| CSRF | 4 | | |
| Akses langsung file/folder | 5 | | |
| Upload file berbahaya | 5 | | |
| Brute force, sesi, autentikasi | 7 | | |
| Penyimpanan password | 4 | | |
| Integritas file | 2 | | |
| Kebocoran error | 1 | | |
| Pemindaian otomatis (opsional) | 1 | | |
| **Total** | **40** | | |
