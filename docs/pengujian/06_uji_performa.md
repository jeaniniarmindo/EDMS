# Rencana Pengujian Performa EDMS

## 1. Tujuan

Mengukur apakah EDMS memenuhi kebutuhan non-fungsional:

- **NFR-01**: pencarian dokumen selesai dalam **kurang dari 2 detik**.
- Waktu muat halaman utama tetap wajar saat jumlah dokumen dan jumlah pengguna bertambah.

## 2. Lingkungan uji

Catat spesifikasi komputer, karena hasil sangat bergantung pada perangkat.

| Item | Keterangan |
|---|---|
| Prosesor | |
| RAM | |
| Media penyimpanan (HDD/SSD) | |
| Sistem operasi | |
| Versi XAMPP / PHP / MariaDB | |
| Browser | |
| `PDFTOTEXT_PATH` diisi? | Ya / Tidak |

Tutup aplikasi berat lain selama pengujian.

## 3. Menyiapkan data uji (100 / 1.000 / 10.000 dokumen)

> ⚠️ Lakukan di **database uji terpisah**, bukan database `edms` yang berisi data asli.

1. Agar data asli aman, **ubah sementara** `DB_NAME` di `config/db.php` menjadi `edms_perf`.
2. Di phpMyAdmin, buat database uji: buka `database/edms_full.sql` dengan Notepad, ganti tiga
   baris berikut, lalu simpan sebagai file baru `edms_perf.sql` dan import:
   ```sql
   DROP DATABASE IF EXISTS edms_perf;
   CREATE DATABASE edms_perf CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   USE edms_perf;
   ```
3. Pilih database **edms_perf** → tab **SQL**, tempel isi `docs/pengujian/seed_performa.sql`,
   lalu klik **Go** (sekali saja, untuk membuat prosedur).
4. Isi data bertahap dan ukur setiap tahap:

   | Tahap | Perintah di tab SQL | Total dokumen |
   |---|---|---|
   | 1 | `CALL seed_documents(100);` | 100 |
   | 2 | `CALL seed_documents(900);` | 1.000 |
   | 3 | `CALL seed_documents(9000);` | 10.000 (sekitar 10–60 detik) |

5. Setelah selesai, kembalikan `DB_NAME` menjadi `edms`.

Setiap dokumen tiruan berisi kata **`anggaran`** dan **`pengadaan`** (cocok dengan hampir
semua dokumen, sehingga menghasilkan jumlah hasil terbanyak) dan satu kata unik
**`kodeunik<nomor>`**, misalnya `kodeunik50` (cocok dengan 1 dokumen saja).

## 4. Cara mengukur dengan DevTools browser

1. Login sebagai **admin@edms.local** (melihat semua dokumen = beban terberat).
2. Tekan **F12** → tab **Network**. Centang **Disable cache**.
3. Buka URL pencarian, misalnya
   `http://localhost/EDMS/public/search.php?q=anggaran`.
4. Klik baris pertama (`search.php?...`) → tab **Timing**, lalu catat
   **Waiting for server response** (waktu server memproses pencarian).
5. Catat juga angka di bawah status bar Network: **Load** (waktu halaman selesai dimuat).
6. Halaman Search juga menampilkan sendiri waktu proses query, misalnya
   "10.000 dokumen ditemukan **(1.401 ms)**".
7. Ulangi **5 kali** untuk setiap skenario, lalu hitung rata-ratanya. Abaikan percobaan
   pertama jika jauh lebih lambat (*cold cache*).

### Skenario pencarian

| Kode | Skenario | URL (setelah `search.php?`) |
|---|---|---|
| P1 | Kata unik (1 hasil) | `q=kodeunik50` |
| P2 | Kata umum (hasil sangat banyak) | `q=anggaran` |
| P3 | Dua kata umum | `q=laporan+pengadaan` |
| P4 | Kata 2 huruf (fallback LIKE) | `q=ab` |
| P5 | Filter saja tanpa kata kunci | `q=&type=pdf&status=approved` |
| P6 | Kata umum + versi lama | `q=anggaran&all_versions=1` |

## 5. Tabel hasil: waktu pencarian

Isi dengan rata-rata 5 kali pengukuran **Waiting for server response** (ms).

| Skenario | 100 dokumen (ms) | 1.000 dokumen (ms) | 10.000 dokumen (ms) | Memenuhi NFR-01 (< 2.000 ms)? |
|---|---|---|---|---|
| P1 Kata unik | | | | |
| P2 Kata umum | | | | |
| P3 Dua kata umum | | | | |
| P4 Kata 2 huruf | | | | |
| P5 Filter saja | | | | |
| P6 Kata umum + versi lama | | | | |

## 6. Tabel hasil: waktu muat halaman

Isi dengan nilai **Load** dari DevTools (ms), rata-rata 5 kali.

| Halaman | 100 dokumen (ms) | 1.000 dokumen (ms) | 10.000 dokumen (ms) |
|---|---|---|---|
| `login.php` | | | |
| `dashboard.php` | | | |
| `documents.php` | | | |
| `document.php?id=...` | | | |
| `search.php?q=anggaran` | | | |
| `admin/audit.php` | | | |

---

## 7. Uji beban dengan Apache JMeter (opsional, 50 pengguna bersamaan)

### 7.1 Persiapan

1. Pasang Java (JDK 17 atau lebih baru), lalu unduh Apache JMeter dari
   https://jmeter.apache.org/download_jmeter.cgi (file `.zip`). Ekstrak, lalu jalankan
   `bin\jmeter.bat`.
2. Buat test plan:
   - Klik kanan **Test Plan → Add → Config Element → HTTP Cookie Manager** (agar setiap pengguna virtual punya sesi sendiri).
   - Klik kanan **Test Plan → Add → Config Element → HTTP Request Defaults**: Server Name `localhost`, Port `80`.
   - Klik kanan **Test Plan → Add → Threads → Thread Group**: Number of Threads **50**, Ramp-up **10** detik, Loop Count **5**.

### 7.2 Langkah di dalam Thread Group

| Urutan | Elemen | Pengaturan |
|---|---|---|
| 1 | HTTP Request "Buka login" | GET `/EDMS/public/login.php` |
| 1a | Di bawahnya: Post Processor → **Regular Expression Extractor** | Name: `csrf`; Regular Expression: `name="csrf" value="(.+?)"`; Template: `$1$`; Match No: `1` |
| 2 | HTTP Request "Login" | POST `/EDMS/public/login.php`; Parameters: `csrf` = `${csrf}`, `email` = `admin@edms.local`, `password` = `admin123` |
| 3 | HTTP Request "Cari" | GET `/EDMS/public/search.php`; Parameters: `q` = `anggaran` |
| 4 | HTTP Request "Dashboard" | GET `/EDMS/public/dashboard.php` |

3. Tambahkan **Listener → Summary Report** dan **Listener → Aggregate Report**.
4. Jalankan dengan tombol ▶. Catat **Average**, **90% Line**, **Error %**, dan **Throughput**.

> Gunakan password yang benar. Login gagal berulang akan mengunci akun (maksimal 5 kali).
> Setelah selesai, hapus baris audit log dari uji beban jika tidak ingin tercampur
> dengan data penelitian, atau lakukan uji beban di database `edms_perf`.

### 7.3 Tabel hasil uji beban

| Request | Jumlah sampel | Average (ms) | 90% Line (ms) | Error (%) | Throughput (req/detik) |
|---|---|---|---|---|---|
| Buka login | | | | | |
| Login | | | | | |
| Cari (`q=anggaran`) | | | | | |
| Dashboard | | | | | |

---

## 8. Hasil uji awal pengembang (sebagai pembanding)

Pengukuran awal ini dilakukan pengembang pada laptop pengembangan (XAMPP, PHP 8.0, MariaDB
10.4) dengan **10.000 dokumen tiruan** dari `seed_performa.sql`, sebagai **Admin**. Angka
adalah waktu query yang ditampilkan halaman Search, dari satu kali pengukuran.

| Skenario | Jumlah hasil | Waktu query | Memenuhi NFR-01? |
|---|---|---|---|
| P1 Kata unik | 1 | ± 540 ms | Ya |
| P2 Kata umum `anggaran` | 10.000 | ± 1.400 ms | Ya (mendekati batas) |
| P3 Dua kata umum | 10.000 | ± 2.200 ms | **Tidak** |
| P4 Kata 2 huruf `ab` | 0 | ± 3.300 ms | **Tidak** |
| P5 Filter saja | 3.277 | ± 400 ms | Ya |

**Analisis awal:**

- Pencarian kata spesifik dan filter tetap jauh di bawah 2 detik pada 10.000 dokumen.
- Kasus terburuk (kata yang muncul di **semua** dokumen, dan kata pendek yang memakai LIKE)
  melewati 2 detik. Pada LIKE, MariaDB harus membaca seluruh isi teks semua dokumen tanpa
  bantuan index.
- Data tiruan sengaja dibuat ekstrem (setiap dokumen mengandung kata yang sama). Pada data
  nyata, satu kata biasanya hanya cocok dengan sebagian kecil dokumen.
- Hasil di komputer lain bisa berbeda. Gunakan angka dari pengukuran Anda sendiri (bagian 5)
  untuk laporan.

**Kemungkinan perbaikan** (untuk dibahas di laporan atau dikerjakan berikutnya):

1. Batasi pencarian LIKE untuk kata < 3 huruf hanya pada judul, nomor, dan tag (bukan isi file).
2. Hitung skor relevansi hanya untuk dokumen yang lolos filter, lewat subquery atau tabel turunan.
3. Turunkan `innodb_ft_min_token_size` menjadi 2 di `my.ini`, lalu bangun ulang index,
   agar kata 2 huruf masuk index FULLTEXT dan tidak perlu LIKE.

## 9. Kesimpulan (diisi setelah pengujian)

| Kebutuhan | Target | Hasil | Status |
|---|---|---|---|
| NFR-01 pencarian (1.000 dokumen) | < 2.000 ms | | |
| NFR-01 pencarian (10.000 dokumen) | < 2.000 ms | | |
| Uji beban 50 pengguna, Error % | 0% | | |
