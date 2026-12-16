# Skenario Tugas User Acceptance Test (UAT)

## 1. Tujuan

UAT memastikan EDMS dapat dipakai oleh calon pengguna nyata untuk menyelesaikan pekerjaan
sehari-hari sesuai perannya. Data yang dikumpulkan:

- **Tingkat keberhasilan** (*task completion rate*)
- **Waktu penyelesaian** (*time on task*, dalam detik)
- **Kemandirian**: apakah tugas selesai tanpa bantuan fasilitator

Setelah semua tugas selesai, responden langsung mengisi kuesioner SUS (`04_kuesioner_sus.md`
atau menu **Kuesioner** di EDMS).

## 2. Protokol pelaksanaan

1. **Persiapan (fasilitator).**
   - Import database bersih (`database/edms_full.sql`) atau gunakan data uji yang sama untuk semua responden.
   - Siapkan file `laporan_pengadaan.pdf` (berisi kata unik `pengadaan`) dan `laporan_pengadaan_revisi.pdf` di Desktop komputer responden.
   - Untuk tugas Admin A2, kunci dulu satu akun (login 5 kali dengan password salah).
2. **Pembukaan.** Jelaskan bahwa yang diuji adalah **sistemnya, bukan respondennya**. Minta
   responden menyuarakan apa yang dipikirkan (*think aloud*).
3. **Pelaksanaan.** Bacakan atau berikan kartu tugas satu per satu. Mulai stopwatch saat
   responden selesai membaca tugas, dan hentikan saat kriteria berhasil tercapai.
4. **Bantuan.** Jangan membantu kecuali responden menyerah atau macet lebih dari **3 menit**.
   Jika dibantu, isi kolom "Berhasil tanpa bantuan" dengan **Tidak**.
5. **Batas waktu.** Jika tugas tidak selesai dalam **5 menit**, hentikan dan catat **Gagal**.
6. **Penutup.** Responden mengisi kuesioner SUS, lalu tanyakan kesan dan saran secara singkat.

Satu sesi memakan waktu sekitar 20–30 menit per responden.

## 3. Urutan tugas

Tugas saling bergantung, jadi jalankan dengan urutan berikut (bisa memakai 2–4 responden
sekaligus dalam satu skenario, atau fasilitator memerankan role lain):

```
Admin A1 → Staff S1 → Staff S2 → Manager M1 → Staff S3 → Staff S4 → Manager M2
         → Viewer V1 → Viewer V2 → Admin A2 → Admin A3
```

---

## 4. Kartu tugas

### 4.1 Role Admin (akun: admin@edms.local)

#### Tugas A1 – Membuat user baru

| Komponen | Isi |
|---|---|
| Kalimat tugas untuk responden | "Ada pegawai baru bernama **Rina Putri** di bagian Keuangan yang akan bertugas sebagai Staff. Buatkan akun EDMS untuknya dengan email `rina@edms.local` dan password sementara `Sementara1`." |
| Tujuan | Menguji kemudahan mengelola user (FR-02) |
| Langkah singkat (untuk fasilitator) | Menu **Admin → Kelola user** → **Tambah user** → isi nama, email, departemen Finance, role Staff, password → **Tambah user** |
| Kriteria berhasil | Muncul pesan "User rina@edms.local ditambahkan." dan user tampil di daftar dengan role Staff, departemen Finance |
| Waktu penyelesaian (detik) | |
| Berhasil tanpa bantuan (Ya/Tidak) | |
| Catatan | |

#### Tugas A2 – Membuka akun yang terkunci

| Komponen | Isi |
|---|---|
| Kalimat tugas untuk responden | "Pegawai bernama **Demo Viewer** melapor tidak bisa login karena salah memasukkan password berkali-kali. Bukalah kunci akunnya." |
| Tujuan | Menguji penanganan akun terkunci (FR-01, FR-02) |
| Langkah singkat | **Admin → Kelola user** → (opsional: filter status Terkunci) → klik ikon gembok **Buka kunci** pada Demo Viewer |
| Kriteria berhasil | Muncul "Akun viewer@edms.local dibuka kembali." |
| Waktu penyelesaian (detik) | |
| Berhasil tanpa bantuan (Ya/Tidak) | |
| Catatan | |

#### Tugas A3 – Melihat audit log

| Komponen | Isi |
|---|---|
| Kalimat tugas untuk responden | "Atasan ingin tahu siapa saja yang mengupload dokumen hari ini. Tampilkan catatan aktivitas upload hari ini, lalu simpan sebagai file Excel/CSV." |
| Tujuan | Menguji fitur audit trail (FR-12) |
| Langkah singkat | **Admin → Audit log** → pilih aksi `upload`, tanggal hari ini → **Filter** → **Export CSV** |
| Kriteria berhasil | Daftar hanya berisi aksi upload hari ini, dan file CSV terunduh |
| Waktu penyelesaian (detik) | |
| Berhasil tanpa bantuan (Ya/Tidak) | |
| Catatan | |

### 4.2 Role Staff (akun: staff@edms.local)

#### Tugas S1 – Mengupload dokumen

| Komponen | Isi |
|---|---|
| Kalimat tugas untuk responden | "Upload file `laporan_pengadaan.pdf` dari Desktop dengan judul **Laporan Pengadaan Desember**, nomor **FIN-2026-12**, folder **Finance / Reports**, kategori **Report**, kerahasiaan **Internal**, dan tag **pengadaan, 2026**." |
| Tujuan | Menguji upload dan pengisian metadata (FR-03, FR-04, FR-05) |
| Langkah singkat | Menu **Upload** → pilih file → isi metadata → tombol upload |
| Kriteria berhasil | Muncul pesan "Dokumen "Laporan Pengadaan Desember" berhasil diupload." dan dokumen tampil di Documents dengan status Draft |
| Waktu penyelesaian (detik) | |
| Berhasil tanpa bantuan (Ya/Tidak) | |
| Catatan | |

#### Tugas S2 – Mengajukan dokumen untuk direview

| Komponen | Isi |
|---|---|
| Kalimat tugas untuk responden | "Ajukan dokumen **Laporan Pengadaan Desember** agar diperiksa dan disetujui atasan." |
| Tujuan | Menguji pengajuan workflow (FR-09) |
| Langkah singkat | Buka dokumen → **Submit for review** → OK |
| Kriteria berhasil | Muncul "Dokumen diajukan untuk direview (Standard approval)." dan status menjadi In review |
| Waktu penyelesaian (detik) | |
| Berhasil tanpa bantuan (Ya/Tidak) | |
| Catatan | |

#### Tugas S3 – Membaca permintaan revisi

| Komponen | Isi |
|---|---|
| Kalimat tugas untuk responden | "Atasan Anda sudah memeriksa dokumen tadi. Cari tahu apa keputusan atasan dan apa yang harus diperbaiki." |
| Tujuan | Menguji notifikasi dan keterbacaan komentar (FR-09, FR-10) |
| Langkah singkat | Klik ikon lonceng (Notifikasi) **atau** buka dokumen → tab **Persetujuan** |
| Kriteria berhasil | Responden dapat menyebutkan isi komentar revisi dari manager dengan benar |
| Waktu penyelesaian (detik) | |
| Berhasil tanpa bantuan (Ya/Tidak) | |
| Catatan | |

#### Tugas S4 – Merevisi dan mengajukan ulang

| Komponen | Isi |
|---|---|
| Kalimat tugas untuk responden | "Perbaiki dokumen dengan mengupload file `laporan_pengadaan_revisi.pdf` sebagai versi baru, dengan catatan perubahan **Perbaikan sesuai komentar atasan**, lalu ajukan kembali untuk direview." |
| Tujuan | Menguji versi dokumen dan pengajuan ulang (FR-06, FR-07, FR-09) |
| Langkah singkat | Buka dokumen → **Versi baru** → pilih file, isi catatan → upload → **Submit for review** → OK |
| Kriteria berhasil | Dokumen menampilkan v2 di Riwayat versi, dan status kembali In review |
| Waktu penyelesaian (detik) | |
| Berhasil tanpa bantuan (Ya/Tidak) | |
| Catatan | |

### 4.3 Role Manager (akun: manager@edms.local)

#### Tugas M1 – Meminta revisi

| Komponen | Isi |
|---|---|
| Kalimat tugas untuk responden | "Ada dokumen yang menunggu persetujuan Anda. Periksa dokumen tersebut, lalu minta staf memperbaikinya dengan komentar: **Lengkapi rincian anggaran pada tabel 2**." |
| Tujuan | Menguji penemuan tugas dan pemberian komentar (FR-09, FR-10) |
| Langkah singkat | **My tasks** (atau lonceng) → **Review** → isi Komentar → **Minta revisi** |
| Kriteria berhasil | Muncul "Dokumen diminta revisi." dan status dokumen kembali Draft |
| Waktu penyelesaian (detik) | |
| Berhasil tanpa bantuan (Ya/Tidak) | |
| Catatan | |

#### Tugas M2 – Menyetujui dokumen

| Komponen | Isi |
|---|---|
| Kalimat tugas untuk responden | "Staf sudah memperbaiki dokumen. Periksa versi terbarunya, lalu setujui." |
| Tujuan | Menguji persetujuan dokumen (FR-09) |
| Langkah singkat | **My tasks** → **Review** → (opsional: lihat preview v2) → **Setujui** |
| Kriteria berhasil | Muncul "Disetujui. Dokumen kini berstatus Approved." |
| Waktu penyelesaian (detik) | |
| Berhasil tanpa bantuan (Ya/Tidak) | |
| Catatan | |

### 4.4 Role Viewer (akun: viewer@edms.local)

#### Tugas V1 – Mencari dokumen

| Komponen | Isi |
|---|---|
| Kalimat tugas untuk responden | "Anda perlu dokumen yang membahas **pengadaan**, tetapi tidak tahu judulnya. Temukan dokumen tersebut." |
| Tujuan | Menguji pencarian kata kunci dan full-text (FR-11) |
| Langkah singkat | Ketik `pengadaan` di kotak cari navbar → Enter (atau menu **Search**) |
| Kriteria berhasil | Dokumen Laporan Pengadaan Desember tampil di hasil, dan responden membukanya |
| Waktu penyelesaian (detik) | |
| Berhasil tanpa bantuan (Ya/Tidak) | |
| Catatan | |

#### Tugas V2 – Mengunduh dokumen

| Komponen | Isi |
|---|---|
| Kalimat tugas untuk responden | "Unduh dokumen yang baru Anda temukan ke komputer, lalu buka filenya." |
| Tujuan | Menguji akses dan unduh dokumen (FR-03, NFR-04) |
| Langkah singkat | Di halaman dokumen klik **Download** |
| Kriteria berhasil | File PDF terunduh dan dapat dibuka |
| Waktu penyelesaian (detik) | |
| Berhasil tanpa bantuan (Ya/Tidak) | |
| Catatan | |

---

## 5. Lembar rekap per responden

Kode responden: **R____**  Role: ............  Tanggal: ............  Fasilitator: ............

| Tugas | Berhasil / Gagal | Waktu (detik) | Tanpa bantuan (Ya/Tidak) | Jumlah kesalahan klik | Catatan |
|---|---|---|---|---|---|
| A1 | | | | | |
| A2 | | | | | |
| A3 | | | | | |
| S1 | | | | | |
| S2 | | | | | |
| S3 | | | | | |
| S4 | | | | | |
| M1 | | | | | |
| M2 | | | | | |
| V1 | | | | | |
| V2 | | | | | |

## 6. Rekap seluruh responden

| Tugas | Jumlah responden | Berhasil | Completion rate (%) | Rata-rata waktu (detik) | Berhasil tanpa bantuan (%) |
|---|---|---|---|---|---|
| A1 | | | | | |
| A2 | | | | | |
| A3 | | | | | |
| S1 | | | | | |
| S2 | | | | | |
| S3 | | | | | |
| S4 | | | | | |
| M1 | | | | | |
| M2 | | | | | |
| V1 | | | | | |
| V2 | | | | | |
| **Total** | | | | | |

**Rumus:**

- Completion rate = (jumlah responden yang berhasil ÷ jumlah responden yang mencoba) × 100%
- Rata-rata waktu = jumlah waktu responden yang berhasil ÷ jumlah responden yang berhasil
- Berhasil tanpa bantuan = (jumlah "Ya" ÷ jumlah responden yang mencoba) × 100%

**Kriteria penerimaan (diusulkan):** sistem dinyatakan **diterima** jika completion rate
setiap tugas ≥ 78% (rata-rata *completion rate* tugas pada studi kegunaan, Sauro, 2011)
dan rata-rata skor SUS ≥ 68.
