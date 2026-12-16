# Pengujian Black Box EDMS

## 1. Tujuan

Pengujian *black box* memastikan setiap kebutuhan fungsional (FR-01 sampai FR-14) berjalan
sesuai dokumen desain, dilihat dari sisi pengguna tanpa memeriksa kode program. Setiap FR diuji
dengan skenario **positif** (input benar, sistem harus berhasil) dan **negatif** (input salah
atau aksi tidak diizinkan, sistem harus menolak dengan pesan yang jelas).

## 2. Lingkungan pengujian

| Item | Keterangan |
|---|---|
| Server | XAMPP (Apache, PHP 8.x, MariaDB 10.4) di Windows |
| Browser | Google Chrome / Microsoft Edge versi terbaru |
| URL | `http://localhost/EDMS/public/login.php` |
| Database awal | Hasil import `database/edms_full.sql` (bersih, 4 akun demo) |
| Tanggal uji | ........................ |
| Penguji | ........................ |

**Akun demo** (password semua `admin123`):

| Email | Role | Departemen |
|---|---|---|
| admin@edms.local | Admin | Information Technology |
| manager@edms.local | Manager | Finance |
| staff@edms.local | Staff | Finance |
| viewer@edms.local | Viewer | Finance |

**File uji yang perlu disiapkan** (simpan dalam satu folder, misalnya `D:\file_uji\`):

| File | Cara membuat |
|---|---|
| `laporan.pdf` | PDF berisi teks biasa, berisi kata unik `zebrakuning` |
| `memo.docx`, `anggaran.xlsx`, `presentasi.pptx` | Dibuat di Microsoft Office, masing-masing berisi teks |
| `foto.jpg`, `scan.png` | Gambar biasa |
| `palsu.pdf` | Buka Notepad, tulis `<?php echo "hack"; ?>`, simpan dengan nama `palsu.pdf` (pilih *Save as type: All Files*) |
| `program.exe` atau `catatan.txt` | File apa saja dengan ekstensi yang tidak diizinkan |
| `besar.pdf` | PDF berukuran antara 21 MB dan 39 MB |

**Melewati validasi browser.** Beberapa uji negatif memerlukan pengiriman form kosong yang
biasanya dicegah browser (atribut `required`). Caranya: klik kanan kolom → **Inspect** →
pada kode yang tersorot, klik dua kali kata `required` → hapus → Enter. Tujuannya membuktikan
bahwa server juga memvalidasi, bukan hanya browser.

## 3. Kriteria status

- **Berhasil**: hasil aktual sama dengan hasil yang diharapkan.
- **Gagal**: hasil aktual berbeda; catat perbedaannya di kolom Hasil Aktual.

Jalankan kasus uji **berurutan**, karena beberapa kasus memakai data dari kasus sebelumnya.

---

## 4. Kasus uji

### 4.1 Modul Login dan Sesi (FR-01, NFR-03)

| No | ID Uji | FR | Role | Skenario | Langkah | Data Uji | Hasil yang Diharapkan | Hasil Aktual | Status |
|---|---|---|---|---|---|---|---|---|---|
| 1 | BB-LOG-01 | FR-01 | Admin | Login dengan data benar | Buka halaman login, isi email dan password, klik **Login** | admin@edms.local / admin123 | Masuk ke Dashboard dengan judul "Selamat datang, System Administrator" | | |
| 2 | BB-LOG-02 | FR-01 | Staff | Login dengan password salah | Isi email benar dan password salah, klik **Login** | staff@edms.local / salah123 | Tetap di halaman login, muncul pesan "Email atau password salah. Sisa percobaan: 4." | | |
| 3 | BB-LOG-03 | FR-01 | - | Login dengan email tidak terdaftar | Isi email yang tidak ada, klik **Login** | tidakada@edms.local / admin123 | Muncul pesan "Email atau password salah." | | |
| 4 | BB-LOG-04 | FR-01 | - | Login dengan kolom kosong | Hapus atribut `required` (lihat bagian 2), kosongkan kedua kolom, klik **Login** | (kosong) | Muncul pesan "Email dan password wajib diisi." | | |
| 5 | BB-LOG-05 | FR-01 | Viewer | Akun terkunci setelah 5 kali gagal | Login dengan password salah 5 kali berturut-turut, lalu coba password yang benar | viewer@edms.local / salah (5×), lalu admin123 | Percobaan ke-5 memunculkan "Akun terkunci karena terlalu banyak percobaan gagal. Hubungi administrator." Password benar pun tetap ditolak dengan pesan yang sama | | |
| 6 | BB-LOG-06 | FR-01 | Viewer | Login dengan akun nonaktif | Admin menonaktifkan akun (BB-USR-07), lalu login sebagai akun tersebut | viewer@edms.local / admin123 | Muncul pesan "Akun Anda dinonaktifkan. Hubungi administrator." | | |
| 7 | BB-LOG-07 | FR-01 | Staff | Sesi berakhir karena tidak aktif | Untuk mempercepat uji, ubah sementara `SESSION_TIMEOUT` di `includes/auth.php` menjadi `60`. Login, diamkan lebih dari 1 menit, lalu klik menu apa saja. Kembalikan nilai ke `1800` setelah selesai | staff@edms.local | Diarahkan ke halaman login dengan pesan "Sesi berakhir. Silakan login kembali." | | |
| 8 | BB-LOG-08 | FR-01 | Staff | Logout | Klik nama user (kanan atas) → **Logout**, lalu tekan tombol Back browser dan buka `dashboard.php` | - | Muncul pesan "Anda telah logout." Membuka dashboard kembali diarahkan ke halaman login | | |
| 9 | BB-LOG-09 | FR-01 | - | Akses halaman tanpa login | Tanpa login, buka langsung `http://localhost/EDMS/public/documents.php` | - | Diarahkan ke halaman login | | |
| 10 | BB-LOG-10 | FR-01 | User baru | Wajib ganti password saat login pertama | Login dengan user baru dari BB-USR-01, lalu coba buka `documents.php` lewat URL | uji.staff@edms.local / Sementara1 | Langsung diarahkan ke halaman "Ganti password". Membuka halaman lain tetap dikembalikan ke halaman ganti password | | |
| 11 | BB-LOG-11 | FR-01 | User baru | Ganti password dengan password lemah | Di halaman Ganti password, isi password baru yang terlalu pendek, lalu yang tanpa angka | `abc`, lalu `passwordsaja` | Muncul "Password minimal 8 karakter." lalu "Password harus mengandung huruf dan angka." | | |
| 12 | BB-LOG-12 | FR-01 | User baru | Ganti password dengan benar | Isi password sementara, password baru, dan ulangi password baru, lalu klik **Simpan dan lanjutkan** | Sementara1 → BaruAman2026 | Muncul "Password berhasil diganti. Selamat datang di EDMS!" dan masuk ke Dashboard | | |

### 4.2 Modul Kelola User dan Departemen (FR-02)

| No | ID Uji | FR | Role | Skenario | Langkah | Data Uji | Hasil yang Diharapkan | Hasil Aktual | Status |
|---|---|---|---|---|---|---|---|---|---|
| 13 | BB-USR-01 | FR-02 | Admin | Tambah user baru | Menu **Admin → Kelola user** → **Tambah user**, isi form, klik **Tambah user** | Nama: Uji Staff; Email: uji.staff@edms.local; Departemen: Human Resources; Role: Staff; Password: Sementara1 | Muncul "User uji.staff@edms.local ditambahkan." User tampil di daftar dengan role Staff dan departemen Human Resources | | |
| 14 | BB-USR-02 | FR-02 | Admin | Tambah user dengan email yang sudah dipakai | Tambah user baru dengan email milik user lain | Email: staff@edms.local | Muncul "Email sudah dipakai user lain." User tidak tersimpan | | |
| 15 | BB-USR-03 | FR-02 | Admin | Tambah user dengan password lemah | Tambah user dengan password pendek | Password: `abc12` | Muncul "Password minimal 8 karakter." | | |
| 16 | BB-USR-04 | FR-02 | Admin | Tambah user tanpa memilih departemen | Hapus atribut `required` pada pilihan Departemen, biarkan kosong, kirim form | Departemen: (kosong) | Muncul "Pilih departemen." | | |
| 17 | BB-USR-05 | FR-02 | Admin | Buka kunci akun | Setelah BB-LOG-05, buka **Kelola user**, filter status Terkunci, klik ikon gembok (**Buka kunci**) pada viewer | viewer@edms.local | Muncul "Akun viewer@edms.local dibuka kembali." Viewer dapat login lagi dengan admin123 | | |
| 18 | BB-USR-06 | FR-02 | Admin | Reset password user | Klik ikon kunci (**Reset password**) pada user Uji Staff | uji.staff@edms.local | Muncul pesan berisi password sementara. Saat login, user tersebut wajib mengganti password | | |
| 19 | BB-USR-07 | FR-02 | Admin | Nonaktifkan user lain | Klik tombol aktif/nonaktif pada viewer | viewer@edms.local | Muncul "Akun viewer@edms.local dinonaktifkan." (aktifkan kembali setelah BB-LOG-06) | | |
| 20 | BB-USR-08 | FR-02 | Admin | Admin menonaktifkan akunnya sendiri | Klik tombol nonaktif pada baris akun admin sendiri | admin@edms.local | Muncul "Anda tidak bisa menonaktifkan akun Anda sendiri." Akun tetap aktif | | |
| 21 | BB-USR-09 | FR-02 | Admin | Tambah departemen | Menu **Admin → Departemen**, isi nama dan kode, simpan | Legal / LGL | Muncul "Departemen Legal ditambahkan." | | |
| 22 | BB-USR-10 | FR-02 | Admin | Hapus departemen yang masih dipakai | Klik hapus pada departemen Finance | Finance | Tombol hapus tidak aktif (keterangan "Masih dipakai"), atau muncul pesan "Departemen Finance tidak bisa dihapus karena masih dipakai oleh ..." | | |
| 23 | BB-USR-11 | FR-02 | Manager | Manager membuka halaman Kelola user | Login sebagai manager, buka `admin/users.php` lewat URL | manager@edms.local | Muncul "403 - Anda tidak memiliki akses ke halaman ini." Menu Kelola user tidak tampil | | |

> **Catatan:** perubahan role atau departemen seorang user baru berlaku setelah user itu
> **logout dan login kembali**, karena hak akses dibaca saat login.

### 4.3 Modul Upload dan Metadata (FR-03, FR-04)

| No | ID Uji | FR | Role | Skenario | Langkah | Data Uji | Hasil yang Diharapkan | Hasil Aktual | Status |
|---|---|---|---|---|---|---|---|---|---|
| 24 | BB-UPL-01 | FR-03, FR-04 | Staff | Upload PDF dengan metadata lengkap | Menu **Upload**, pilih file, isi metadata, klik tombol upload | File: laporan.pdf; Judul: Laporan Keuangan Q1; Nomor: FIN-001; Folder: Finance / Reports; Kategori: Report; Kerahasiaan: Internal; Tag: keuangan, 2026 | Muncul "Dokumen "Laporan Keuangan Q1" berhasil diupload." Dokumen tampil di Documents dengan status Draft, versi v1 | | |
| 25 | BB-UPL-02 | FR-03 | Staff | Upload DOCX | Upload seperti BB-UPL-01 | memo.docx; Judul: Memo Internal; Kategori: General | Upload berhasil, status Draft, v1 | | |
| 26 | BB-UPL-03 | FR-03 | Staff | Upload XLSX dan PPTX | Upload dua dokumen terpisah | anggaran.xlsx, presentasi.pptx | Keduanya berhasil diupload | | |
| 27 | BB-UPL-04 | FR-03 | Staff | Upload gambar JPG dan PNG | Upload dua dokumen terpisah, lalu buka detailnya | foto.jpg, scan.png | Upload berhasil. Di halaman detail, gambar tampil sebagai preview | | |
| 28 | BB-UPL-05 | FR-03 | Staff | Upload tipe file tidak diizinkan | Upload file berekstensi .exe atau .txt (hapus filter tipe di dialog pilih file: *All files*) | program.exe / catatan.txt | Muncul "Tipe file tidak diizinkan. Gunakan: pdf, doc, docx, xls, xlsx, pptx, jpg, jpeg, png." | | |
| 29 | BB-UPL-06 | FR-03 | Staff | Upload file palsu (kode PHP berekstensi .pdf) | Upload palsu.pdf | palsu.pdf | Muncul "Isi file tidak sesuai dengan ekstensinya." File tidak tersimpan | | |
| 30 | BB-UPL-07 | FR-03 | Staff | Upload file terlalu besar | Upload file 21–39 MB | besar.pdf | Muncul "Ukuran file maksimal 20 MB." | | |
| 31 | BB-UPL-08 | FR-04 | Staff | Upload tanpa judul | Hapus atribut `required` pada Judul, kosongkan, kirim | Judul: (kosong) | Muncul "Judul wajib diisi." | | |
| 32 | BB-UPL-09 | FR-04 | Staff | Nomor dokumen dobel | Upload dokumen baru dengan nomor yang sudah dipakai di BB-UPL-01 | Nomor: FIN-001 | Muncul "Nomor dokumen sudah dipakai." Isian lain tetap terisi di form | | |
| 33 | BB-UPL-10 | FR-04 | Staff | Tag dirapikan otomatis | Upload dengan tag berhuruf besar, berspasi, dan dobel | Tag: `Urgent, 2026 ,urgent` | Di detail dokumen tag tampil `2026` dan `urgent` (huruf kecil, tanpa duplikat) | | |
| 34 | BB-UPL-11 | FR-04 | Staff | Metadata tampil di halaman detail | Buka dokumen dari BB-UPL-01 | Laporan Keuangan Q1 | Panel Informasi menampilkan Nomor FIN-001, Kategori Report, Folder Reports, Departemen Finance (otomatis dari departemen pengunggah), Pemilik Demo Staff, Tag, dan badge Internal | | |
| 35 | BB-UPL-12 | FR-03 | Viewer | Viewer mencoba upload | Login sebagai viewer, perhatikan menu, lalu buka `upload.php` lewat URL | viewer@edms.local | Menu Upload tidak tampil. Halaman menampilkan "403 - Anda tidak memiliki akses ke halaman ini." | | |

### 4.4 Modul Folder dan Kategori (FR-05)

| No | ID Uji | FR | Role | Skenario | Langkah | Data Uji | Hasil yang Diharapkan | Hasil Aktual | Status |
|---|---|---|---|---|---|---|---|---|---|
| 36 | BB-FLD-01 | FR-05 | Admin | Buat subfolder bertingkat | Menu **Admin → Folder**, tambah folder dengan induk Finance / Invoices | Nama: 2026; Induk: Finance / Invoices | Folder tersimpan dan tampil dengan path "Finance / Invoices / 2026" | | |
| 37 | BB-FLD-02 | FR-05 | Admin | Nama folder mengandung "/" | Tambah folder dengan garis miring | Nama: `A/B` | Muncul "Nama folder tidak boleh mengandung tanda "/"." | | |
| 38 | BB-FLD-03 | FR-05 | Admin | Nama folder kembar di lokasi yang sama | Tambah folder Reports dengan induk Finance | Nama: Reports; Induk: Finance | Muncul "Sudah ada folder dengan nama yang sama di lokasi ini." | | |
| 39 | BB-FLD-04 | FR-05 | Admin | Memindahkan folder ke dalam subfoldernya sendiri | Edit folder Finance, pilih induk Finance / Invoices | Finance → induk Invoices | Muncul "Folder tidak bisa dipindah ke dalam dirinya sendiri atau subfoldernya." | | |
| 40 | BB-FLD-05 | FR-05 | Admin | Hapus folder yang berisi dokumen | Hapus folder Reports (berisi dokumen dari BB-UPL-01) | Reports | Tombol hapus tidak aktif dengan keterangan "Masih berisi dokumen atau subfolder"; folder tidak terhapus | | |
| 41 | BB-FLD-06 | FR-05 | Staff | Filter folder induk menampilkan isi subfolder | Di **Documents**, pilih folder Finance, klik **Filter** | Folder: Finance | Dokumen di Finance / Reports dan Finance / Invoices ikut tampil | | |
| 42 | BB-FLD-07 | FR-05 | Staff | Filter berdasarkan kategori | Di **Documents**, pilih kategori Report, klik **Filter** | Kategori: Report | Hanya dokumen berkategori Report yang tampil | | |

### 4.5 Modul Versi Dokumen (FR-06, FR-07)

| No | ID Uji | FR | Role | Skenario | Langkah | Data Uji | Hasil yang Diharapkan | Hasil Aktual | Status |
|---|---|---|---|---|---|---|---|---|---|
| 43 | BB-VER-01 | FR-06 | Staff | Upload versi baru | Buka dokumen Laporan Keuangan Q1 → **Versi baru**, pilih file, isi catatan, upload | File: laporan.pdf (sudah diubah); Catatan: Revisi angka tabel 2 | Muncul "Versi 2 berhasil diupload." Judul menampilkan v2; Riwayat versi berisi 2 baris, v2 bertanda "aktif" | | |
| 44 | BB-VER-02 | FR-06 | Staff | Versi baru tanpa catatan perubahan | Hapus atribut `required` pada Catatan perubahan, kosongkan, upload | Catatan: (kosong) | Muncul "Catatan perubahan wajib diisi." Versi tidak bertambah | | |
| 45 | BB-VER-03 | FR-06 | Staff | Versi baru saat dokumen sedang direview | Setelah dokumen di-submit (BB-WF-01), buka detail dokumen | Dokumen berstatus In review | Tombol **Versi baru** tidak tampil; muncul info "Dokumen sedang direview dan tidak bisa diubah." | | |
| 46 | BB-VER-04 | FR-06 | Staff | Versi baru pada dokumen milik orang lain | Login sebagai uji.staff (departemen HR), buka dokumen Public milik Demo Staff | Dokumen Public | Tombol **Versi baru**, **Check-out**, dan **Submit for review** tidak tampil | | |
| 47 | BB-VER-05 | FR-07 | Staff | Download versi lama | Di tab **Riwayat versi**, klik ikon download pada v1 | v1 | File versi 1 terunduh (isinya versi lama) | | |
| 48 | BB-VER-06 | FR-07 | Staff | Restore versi lama | Klik ikon restore (panah melingkar) pada v1, klik OK di dialog konfirmasi | v1 | Muncul "v1 dipulihkan sebagai v3." Riwayat berisi 3 baris; v3 aktif dengan catatan "Restore dari v1"; status kembali Draft | | |
| 49 | BB-VER-07 | FR-07 | Staff | Restore saat dokumen sedang direview | Buka tab Riwayat versi pada dokumen berstatus In review | Dokumen In review | Ikon restore tidak tampil | | |

### 4.6 Modul Check-out / Check-in (FR-08)

| No | ID Uji | FR | Role | Skenario | Langkah | Data Uji | Hasil yang Diharapkan | Hasil Aktual | Status |
|---|---|---|---|---|---|---|---|---|---|
| 50 | BB-CHK-01 | FR-08 | Staff | Check-out dokumen milik sendiri | Buka dokumen Memo Internal (Draft) → **Check-out** | Memo Internal | Muncul "Dokumen di-check-out. User lain tidak bisa mengubahnya sampai Anda check-in." Badge "Check-out: Demo Staff" tampil | | |
| 51 | BB-CHK-02 | FR-08 | Manager | User lain membuka dokumen yang di-check-out | Login sebagai manager (departemen sama), buka Memo Internal | manager@edms.local | Badge "Check-out: Demo Staff" tampil, tombol **Versi baru** tidak tampil, dan muncul info "Dokumen sedang di-check-out oleh user lain." | | |
| 52 | BB-CHK-03 | FR-08 | Staff | Check-in | Login kembali sebagai staff, buka Memo Internal → **Check-in** | Memo Internal | Muncul "Dokumen di-check-in." Badge hilang | | |
| 53 | BB-CHK-04 | FR-08 | Admin | Admin membuka lock milik user lain | Staff check-out lagi, lalu admin membuka dokumen → **Buka lock** | Memo Internal | Muncul "Lock dokumen dibuka." Audit log mencatat aksi `force_unlock` | | |

### 4.7 Modul Workflow Persetujuan (FR-09)

| No | ID Uji | FR | Role | Skenario | Langkah | Data Uji | Hasil yang Diharapkan | Hasil Aktual | Status |
|---|---|---|---|---|---|---|---|---|---|
| 54 | BB-WF-01 | FR-09 | Staff | Submit dokumen untuk direview | Buka Laporan Keuangan Q1 (Draft) → **Submit for review** → OK | Kategori Report (memakai template Standard approval) | Muncul "Dokumen diajukan untuk direview (Standard approval)." Status menjadi In review | | |
| 55 | BB-WF-02 | FR-09 | Manager | Menyetujui dokumen | Login manager → **My tasks** → **Review** → **Setujui** | Komentar boleh kosong | Muncul "Disetujui. Dokumen kini berstatus Approved." Status dokumen Approved | | |
| 56 | BB-WF-03 | FR-09 | Manager | Menolak tanpa komentar | Staff submit Memo Internal. Manager membuka tugas, kosongkan komentar, klik **Tolak** → OK | Komentar: (kosong) | Muncul "Komentar wajib diisi saat menolak atau meminta revisi." Status tetap In review | | |
| 57 | BB-WF-04 | FR-09 | Manager | Meminta revisi dengan komentar | Isi komentar, klik **Minta revisi** | Komentar: Angka di tabel 2 belum sesuai | Muncul "Dokumen diminta revisi." Status kembali Draft; tab Persetujuan menampilkan komentar | | |
| 58 | BB-WF-05 | FR-09 | Manager | Menolak dengan komentar | Staff submit ulang Memo Internal. Manager mengisi komentar, klik **Tolak** → OK | Komentar: Tidak relevan | Muncul "Dokumen ditolak." Status Rejected | | |
| 59 | BB-WF-06 | FR-09 | Manager, Admin | Workflow multi-langkah (kategori Policy) | Staff upload dokumen kategori Policy lalu submit. Manager menyetujui. Admin membuka **My tasks** dan menyetujui | Kategori: Policy | Setelah Manager: "Disetujui. Dokumen diteruskan ke langkah "Admin final sign"." Setelah Admin: status Approved | | |
| 60 | BB-WF-07 | FR-09 | Manager | Pemilik tidak bisa menyetujui dokumennya sendiri | Manager upload dokumen lalu submit; buka **My tasks** milik manager | Dokumen milik manager | Dokumen tidak muncul di My tasks manager; tugas dialihkan ke Admin | | |
| 61 | BB-WF-08 | FR-09 | Staff | Submit dokumen yang tidak berstatus Draft | Buka dokumen berstatus Approved | Laporan Keuangan Q1 | Tombol **Submit for review** tidak tampil | | |
| 62 | BB-WF-09 | FR-09 | Manager | Memutuskan tugas yang sudah diputuskan | Buka halaman Review tugas yang sama di dua tab. Setujui di tab 1, lalu klik **Setujui** di tab 2 | Satu tugas, dua tab | Tab 2 menampilkan "Tugas ini sudah diputuskan atau tidak lagi aktif." | | |

### 4.8 Modul Notifikasi (FR-10)

| No | ID Uji | FR | Role | Skenario | Langkah | Data Uji | Hasil yang Diharapkan | Hasil Aktual | Status |
|---|---|---|---|---|---|---|---|---|---|
| 63 | BB-NTF-01 | FR-10 | Manager | Notifikasi tugas persetujuan | Setelah staff submit, login sebagai manager | - | Ikon lonceng menampilkan angka merah; menu **My tasks** menampilkan badge jumlah tugas. Halaman Notifikasi berisi "Perlu persetujuan Anda (Manager review): <judul>" | | |
| 64 | BB-NTF-02 | FR-10 | Staff | Notifikasi hasil keputusan | Setelah manager menyetujui atau meminta revisi, login sebagai staff, klik lonceng | - | Muncul notifikasi "Dokumen Anda disetujui: ..." atau "Demo Manager meminta revisi: ..." beserta komentarnya. Setelah halaman dibuka, angka di lonceng hilang | | |
| 65 | BB-NTF-03 | FR-10 | Viewer | Tidak ada notifikasi | Login sebagai viewer, klik lonceng | - | Muncul "Belum ada notifikasi." | | |

### 4.9 Modul Pencarian (FR-11, NFR-01)

> Prasyarat: jika dokumen diupload sebelum fitur pencarian aktif, jalankan dulu
> **Admin → Reindex pencarian**.

| No | ID Uji | FR | Role | Skenario | Langkah | Data Uji | Hasil yang Diharapkan | Hasil Aktual | Status |
|---|---|---|---|---|---|---|---|---|---|
| 66 | BB-SRC-01 | FR-11 | Staff | Cari kata di judul | Ketik kata di kotak cari navbar, tekan Enter | `keuangan` | Laporan Keuangan Q1 tampil; label "Cocok di: judul"; kata disorot kuning | | |
| 67 | BB-SRC-02 | FR-11 | Staff | Cari kata di isi file (full-text) | Cari kata yang hanya ada di dalam isi file | `zebrakuning` | Dokumen laporan.pdf tampil dengan potongan teks berisi kata yang disorot, label "Cocok di: isi dokumen" | | |
| 68 | BB-SRC-03 | FR-11 | Staff | Filter tanpa kata kunci | Buka **Search**, kosongkan kata kunci, pilih Tipe file Word (DOCX), klik **Cari** | Tipe: DOCX | Hanya dokumen DOCX yang tampil | | |
| 69 | BB-SRC-04 | FR-11 | Staff | Cari kata 2 huruf | Cari kata dua huruf yang ada di judul atau isi | `Q1` | Dokumen yang mengandung kata tersebut tampil | | |
| 70 | BB-SRC-05 | FR-11 | Staff | Kata kunci tidak ditemukan | Cari kata acak | `xyzqwerty` | Muncul "Tidak ada dokumen yang cocok." beserta saran (periksa ejaan, kurangi filter) | | |
| 71 | BB-SRC-06 | FR-11 | Staff | Kata kunci 1 huruf | Cari satu huruf | `a` | Muncul "Kata kunci terlalu pendek. Gunakan kata minimal 2 huruf." | | |
| 72 | BB-SRC-07 | FR-11 | Viewer | Hasil pencarian mengikuti hak akses | Staff upload dokumen Confidential berjudul `Rahasia Gaji`. Login sebagai viewer, cari `gaji` | `gaji` | Dokumen Confidential tidak tampil di hasil viewer | | |
| 73 | BB-SRC-08 | FR-11, NFR-01 | Staff | Waktu pencarian | Lakukan pencarian apa saja, lihat angka di samping jumlah hasil | `laporan` | Waktu proses yang ditampilkan (ms) kurang dari 2.000 ms | | |

### 4.10 Modul Audit Log (FR-12)

| No | ID Uji | FR | Role | Skenario | Langkah | Data Uji | Hasil yang Diharapkan | Hasil Aktual | Status |
|---|---|---|---|---|---|---|---|---|---|
| 74 | BB-AUD-01 | FR-12 | Admin | Aksi tercatat di audit log | Menu **Admin → Audit log**, periksa aksi dari kasus sebelumnya | - | Tercatat aksi `login`, `login_failed`, `upload`, `new_version`, `restore`, `checkout`, `submit`, `approve`, `request_changes`, `download`, `search`, beserta user dan waktunya | | |
| 75 | BB-AUD-02 | FR-12 | Admin | Filter audit log | Pilih aksi `upload` dan rentang tanggal hari ini, klik **Filter** | Aksi: upload | Hanya baris aksi upload pada tanggal tersebut yang tampil | | |
| 76 | BB-AUD-03 | FR-12 | Admin | Export CSV | Klik **Export CSV**, buka file di Excel | - | File `audit_log_<tanggal>.csv` terunduh, berisi kolom Waktu, Nama, Email, Aksi, dan seterusnya; huruf tampil benar | | |
| 77 | BB-AUD-04 | FR-12 | Manager | Manager hanya melihat departemennya | Login manager → **Admin → Audit log** | manager@edms.local | Hanya aktivitas user atau dokumen departemen Finance yang tampil | | |
| 78 | BB-AUD-05 | FR-12 | Staff | Staff membuka audit log | Buka `admin/audit.php` lewat URL | staff@edms.local | Muncul "403 - Anda tidak memiliki akses ke halaman ini." dan percobaan tercatat sebagai `access_denied` | | |

### 4.11 Modul Dashboard (FR-14)

| No | ID Uji | FR | Role | Skenario | Langkah | Data Uji | Hasil yang Diharapkan | Hasil Aktual | Status |
|---|---|---|---|---|---|---|---|---|---|
| 79 | BB-DSH-01 | FR-14 | Staff | Ringkasan sesuai data | Login staff, bandingkan kartu dengan isi halaman Documents | - | Kartu "Semua dokumen", "Dokumen saya", "Dalam review", dan "Disetujui" sesuai jumlah sebenarnya; daftar 5 dokumen terbaru tampil | | |
| 80 | BB-DSH-02 | FR-14 | Viewer | Ringkasan mengikuti hak akses | Login viewer, lihat kartu "Semua dokumen" | - | Jumlah hanya menghitung dokumen yang boleh dilihat viewer (tidak termasuk Confidential/Restricted orang lain) | | |
| 82 | BB-DSH-03 | FR-14 | Staff | Grafik aktivitas per bulan | Buka Dashboard, lihat kartu "Aktivitas dokumen per bulan", pilih tahun berjalan | Komputer terhubung internet | Grafik garis dengan 2 garis (Upload biru, Update oranye) untuk Jan–Des tampil; arahkan kursor ke titik bulan → muncul jumlah Upload dan Update; total setahun sesuai jumlah upload/versi baru | | |
| 83 | BB-DSH-04 | FR-14 | Staff | Daftar dokumen per bulan | Klik titik pada bulan yang ada aktivitasnya (atau pilih bulan di dropdown) | - | Tabel di bawah grafik hanya berisi dokumen yang diupload/diupdate pada bulan itu; judul dokumen bisa diklik ke halaman detail | | |
| 84 | BB-DSH-05 | FR-14 | Staff | Export CSV aktivitas | Klik **Export CSV**, buka di Excel | Tahun berjalan, semua bulan | File `aktivitas-dokumen-<tahun>.csv` terunduh berisi kolom waktu, tahun, bulan, jenis, judul, versi, catatan, oleh; huruf tampil benar; aksi `activity_export` tercatat di audit log | | |

### 4.12 Retensi dan Arsip (FR-13)

| No | ID Uji | FR | Role | Skenario | Langkah | Data Uji | Hasil yang Diharapkan | Hasil Aktual | Status |
|---|---|---|---|---|---|---|---|---|---|
| 81 | BB-RET-01 | FR-13 | - | Retensi dan arsip dokumen | - | - | **Tidak diuji**: fitur belum diimplementasikan (kolom `retention_until` sudah tersedia di database untuk pengembangan berikutnya) | Tidak diuji | - |

### 4.13 Modul Edit dan Hapus Dokumen (CRUD, FR-03, FR-04)

Prasyarat: migration `database/migrations/2026_12_document_crud.sql` sudah dijalankan dan
semua user sudah logout-login ulang.

| No | ID Uji | FR | Role | Skenario | Langkah | Data Uji | Hasil yang Diharapkan | Hasil Aktual | Status |
|---|---|---|---|---|---|---|---|---|---|
| 85 | BB-CRUD-01 | FR-04 | Staff | Edit data dokumen sendiri | Buka dokumen milik sendiri (Draft) → **Edit**, ubah judul dan tag → **Simpan perubahan** | Judul baru: "Laporan Revisi" | Muncul "Data dokumen berhasil diperbarui."; judul dan tag berubah; status tidak berubah; aksi `document_edit` tercatat beserta isi sebelum/sesudah | | |
| 86 | BB-CRUD-02 | FR-04 | Staff | Edit dengan nomor dokumen yang sudah dipakai | Edit dokumen, isi Nomor dokumen milik dokumen lain | Nomor dokumen lain | Muncul "Nomor dokumen sudah dipakai dokumen lain."; data tidak berubah | | |
| 87 | BB-CRUD-03 | FR-04 | Staff | Edit dokumen yang sedang In review | Buka `document_edit.php?id=<id dokumen In review>` lewat URL | - | Diarahkan ke detail dokumen dengan pesan "Dokumen sedang direview dan tidak bisa diubah." | | |
| 88 | BB-CRUD-04 | FR-04 | Staff | Edit dokumen milik orang lain | Buka `document_edit.php?id=<dokumen Public milik user lain>` | - | Diarahkan dengan pesan "Anda tidak memiliki izin mengubah dokumen ini." | | |
| 89 | BB-CRUD-05 | FR-04 | Manager | Manager mengedit dokumen departemennya | Login manager, buka dokumen staff di departemen yang sama → **Edit** → simpan | - | Berhasil diperbarui | | |
| 90 | BB-CRUD-06 | FR-03 | Staff | Hapus dokumen Draft milik sendiri | Buka dokumen Draft milik sendiri → **Hapus** → OK pada konfirmasi | - | Muncul "Dokumen "…" berhasil dihapus."; dokumen hilang dari daftar; file di folder `uploads/` ikut terhapus; aksi `document_delete` tercatat (judul, nomor, nama file) | | |
| 91 | BB-CRUD-07 | FR-03 | Staff | Staff tidak bisa menghapus dokumen Approved | Buka dokumen Approved milik sendiri | - | Tombol **Hapus** tidak tampil; jika dipaksa lewat form, muncul "Staff hanya bisa menghapus dokumen berstatus Draft atau Rejected." | | |
| 92 | BB-CRUD-08 | FR-03 | Manager | Manager menghapus dokumen Approved departemennya | Login manager → buka dokumen Approved departemennya → **Hapus** | - | Dokumen terhapus beserta semua versinya | | |
| 93 | BB-CRUD-09 | FR-03 | Viewer | Viewer tidak punya Edit/Hapus | Login viewer, buka dokumen apa saja | - | Tombol **Edit** dan **Hapus** tidak tampil; membuka `document_edit.php` lewat URL → 403 | | |

### 4.14 Modul Pilihan Bahasa (English, Tetun, Português, Indonesia)

| No | ID Uji | FR | Role | Skenario | Langkah | Data Uji | Hasil yang Diharapkan | Hasil Aktual | Status |
|---|---|---|---|---|---|---|---|---|---|
| 94 | BB-LANG-01 | NFR | - | Bahasa awal | Hapus cookie browser, buka halaman login | - | Halaman login tampil dalam **English** (tombol "Log in"); tombol English aktif | | |
| 95 | BB-LANG-02 | NFR | - | Ganti bahasa di halaman login | Klik **Tetun**, lalu **Português** | - | Semua teks login berubah (Tetun: tombol "Tama"; Português: "Entrar"); pilihan tetap diingat setelah browser ditutup dan dibuka lagi | | |
| 96 | BB-LANG-03 | NFR | Staff | Ganti bahasa setelah login | Klik ikon 🌐 di navbar → pilih bahasa; buka Dashboard, Documents, detail dokumen, Upload | - | Menu, tombol, pesan, label status/kategori, nama bulan di grafik, dan judul kolom CSV ikut berganti; user tetap di halaman yang sama setelah ganti bahasa | | |

---

## 5. Rekapitulasi

| Modul | FR | Jumlah kasus | Berhasil | Gagal |
|---|---|---|---|---|
| Login dan sesi | FR-01 | 12 | | |
| Kelola user dan departemen | FR-02 | 11 | | |
| Upload dan metadata | FR-03, FR-04 | 12 | | |
| Folder dan kategori | FR-05 | 7 | | |
| Versi dokumen | FR-06, FR-07 | 7 | | |
| Check-out / check-in | FR-08 | 4 | | |
| Workflow persetujuan | FR-09 | 9 | | |
| Notifikasi | FR-10 | 3 | | |
| Pencarian | FR-11 | 8 | | |
| Audit log | FR-12 | 5 | | |
| Dashboard (termasuk grafik dan export CSV) | FR-14 | 5 | | |
| Retensi dan arsip | FR-13 | 1 (tidak diuji) | - | - |
| Edit dan hapus dokumen (CRUD) | FR-03, FR-04 | 9 | | |
| Pilihan bahasa | NFR | 3 | | |
| **Total** | | **96** (95 diuji) | | |

**Persentase keberhasilan** = (jumlah Berhasil ÷ jumlah kasus yang diuji) × 100%
