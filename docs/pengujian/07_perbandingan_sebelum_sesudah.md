# Pengukuran Kontribusi: Sebelum (Manual) vs Sesudah (EDMS)

## 1. Tujuan

Mengukur dampak EDMS terhadap pengelolaan dokumen di organisasi, dengan membandingkan proses
**sebelum** (manual: kertas, map, folder bersama, email, flashdisk) dan **sesudah** memakai
EDMS. Hasilnya menjadi bukti kontribusi penelitian.

## 2. Indikator yang diukur

| Kode | Indikator | Satuan | Lebih baik jika | Sumber data sebelum | Sumber data sesudah |
|---|---|---|---|---|---|
| K1 | Waktu mencari satu dokumen | detik | lebih kecil | Observasi dengan stopwatch | Observasi dengan stopwatch (EDMS) |
| K2 | Waktu dari pengajuan sampai disetujui | jam | lebih kecil | Buku agenda/disposisi, email, wawancara | Tabel `workflow_instances` (query bagian 5) |
| K3 | Jumlah dokumen hilang / tidak ditemukan | dokumen | lebih kecil | Daftar dokumen yang dicari tetapi tidak ketemu | Pencarian gagal dan `checksum_mismatch` di audit log |
| K4 | Jumlah dokumen duplikat | dokumen | lebih kecil | Pemeriksaan folder bersama (nama/isi sama) | Query duplikat (bagian 5) |
| K5 | Jumlah versi yang tertimpa / tidak jelas versi terakhirnya | kejadian | lebih kecil | Wawancara / catatan | Riwayat versi EDMS (seharusnya 0) |
| K6 | Jejak siapa mengakses/mengubah dokumen | ada/tidak | ada | Wawancara | Audit log |

> Indikator K1 dan K2 paling kuat untuk analisis statistik. K3–K6 cukup disajikan sebagai
> perbandingan jumlah.

## 3. Rancangan pengukuran

- **Responden**: orang yang sama mengerjakan tugas yang sama pada kedua kondisi
  (*within-subject*), minimal 10 orang, idealnya sama dengan responden UAT/SUS.
- **Periode**: misalnya 2 minggu proses manual, lalu 2 minggu memakai EDMS.
- **Dokumen target K1**: siapkan **10 dokumen** yang sama di kedua kondisi (di lemari/folder
  bersama dan di EDMS). Beri responden petunjuk yang sama, misalnya
  *"Temukan kontrak vendor kebersihan tahun 2025"*.
- **Urutan**: separuh responden mulai dari kondisi manual, separuh dari EDMS
  (*counterbalancing*), agar hasil tidak dipengaruhi efek belajar.
- **Batas waktu** K1: 5 menit per dokumen. Jika tidak ketemu, catat 300 detik dan hitung
  sebagai "tidak ditemukan" (K3).

## 4. Lembar pengukuran

### 4.1 K1 – Waktu mencari dokumen (detik)

| Responden | Dokumen | Sebelum (manual) | Sesudah (EDMS) | Selisih | Catatan |
|---|---|---|---|---|---|
| R01 | D01 | | | | |
| R01 | D02 | | | | |
| ... | ... | | | | |
| **Rata-rata** | | | | | |

### 4.2 K2 – Waktu pengajuan sampai disetujui (jam)

| No | Jenis dokumen | Sebelum: tanggal/jam diajukan | Sebelum: tanggal/jam disetujui | Sebelum: durasi (jam) | Sesudah: durasi (jam) |
|---|---|---|---|---|---|
| 1 | | | | | |
| 2 | | | | | |
| ... | | | | | |
| **Rata-rata** | | | | | |

### 4.3 K3–K6 – Rekap periode

| Indikator | Sebelum (periode: ........) | Sesudah (periode: ........) | Persentase perbaikan |
|---|---|---|---|
| K3 Dokumen hilang / tidak ditemukan | | | |
| K4 Dokumen duplikat | | | |
| K5 Versi tertimpa | | | |
| K6 Jejak akses tersedia | Tidak / Sebagian | Ya | - |

## 5. Mengambil data "sesudah" dari EDMS

Jalankan query berikut di phpMyAdmin (database `edms` → tab SQL). Query hanya **membaca** data.

**K2 – rata-rata waktu dari pengajuan pertama sampai disetujui (termasuk revisi):**

```sql
SELECT COUNT(*) AS jumlah_dokumen,
       ROUND(AVG(TIMESTAMPDIFF(MINUTE, pertama_diajukan, disetujui)) / 60, 2) AS rata_rata_jam,
       ROUND(MIN(TIMESTAMPDIFF(MINUTE, pertama_diajukan, disetujui)) / 60, 2) AS tercepat_jam,
       ROUND(MAX(TIMESTAMPDIFF(MINUTE, pertama_diajukan, disetujui)) / 60, 2) AS terlama_jam
FROM (
    SELECT document_id,
           MIN(started_at) AS pertama_diajukan,
           MAX(CASE WHEN status = 'approved' THEN finished_at END) AS disetujui
    FROM workflow_instances
    GROUP BY document_id
) x
WHERE disetujui IS NOT NULL;
```

**K2 – rincian per dokumen (untuk lampiran):**

```sql
SELECT d.title,
       MIN(wi.started_at) AS pertama_diajukan,
       MAX(CASE WHEN wi.status = 'approved' THEN wi.finished_at END) AS disetujui,
       COUNT(*) AS jumlah_pengajuan
FROM workflow_instances wi JOIN documents d ON d.id = wi.document_id
GROUP BY wi.document_id, d.title
ORDER BY pertama_diajukan;
```

**K4 – dokumen dengan isi file identik (checksum sama, berbeda dokumen):**

```sql
SELECT v.checksum_sha256, COUNT(DISTINCT v.document_id) AS jumlah_dokumen,
       GROUP_CONCAT(DISTINCT d.title SEPARATOR ' | ') AS judul
FROM document_versions v JOIN documents d ON d.id = v.document_id
GROUP BY v.checksum_sha256
HAVING COUNT(DISTINCT v.document_id) > 1;
```

**K4 – dokumen dengan judul sama:**

```sql
SELECT title, COUNT(*) AS jumlah FROM documents GROUP BY title HAVING COUNT(*) > 1;
```

**K3 – file yang terdeteksi rusak/berubah:**

```sql
SELECT COUNT(*) AS file_bermasalah FROM audit_logs WHERE action = 'checksum_mismatch';
```

**K6 – contoh jejak akses satu dokumen (ganti angka 1 dengan ID dokumen):**

```sql
SELECT a.created_at, u.name, a.action
FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id
WHERE a.document_id = 1 ORDER BY a.id;
```

## 6. Rumus

**Persentase perbaikan** (untuk indikator yang lebih baik jika lebih kecil: K1–K5):

$$
\text{Perbaikan (\%)} = \frac{\text{Sebelum} - \text{Sesudah}}{\text{Sebelum}} \times 100\%
$$

**Contoh:** rata-rata waktu mencari dokumen sebelum 185 detik, sesudah 22 detik.

$$
\frac{185 - 22}{185} \times 100\% = 88{,}1\%
$$

Artinya, waktu mencari dokumen **berkurang 88,1%**. Bisa juga dinyatakan sebagai
**8,4 kali lebih cepat** (185 ÷ 22).

> Jika nilai "sebelum" = 0 (misalnya tidak pernah ada dokumen hilang), persentase tidak bisa
> dihitung. Tuliskan saja perbandingan jumlahnya.

## 7. Uji statistik (disarankan untuk K1 dan K2)

Karena responden yang sama diukur dua kali, gunakan uji berpasangan:

| Kondisi data | Uji | Di Excel / SPSS |
|---|---|---|
| Selisih berdistribusi normal (uji Shapiro-Wilk, p > 0,05) | *Paired sample t-test* | Excel: `=T.TEST(range_sebelum; range_sesudah; 2; 1)` · SPSS: Analyze → Compare Means → Paired-Samples T Test |
| Tidak normal atau responden < 15 | *Wilcoxon signed-rank test* | SPSS: Analyze → Nonparametric Tests → Legacy Dialogs → 2 Related Samples |

Perbedaan dinyatakan **signifikan** jika nilai p < 0,05.

## 8. Ringkasan hasil (untuk laporan)

| Indikator | Sebelum | Sesudah | Perbaikan (%) | Signifikan (p < 0,05)? |
|---|---|---|---|---|
| K1 Rata-rata waktu mencari dokumen (detik) | | | | |
| K2 Rata-rata waktu persetujuan (jam) | | | | |
| K3 Dokumen hilang | | | | - |
| K4 Dokumen duplikat | | | | - |
| K5 Versi tertimpa | | | | - |
| K6 Jejak akses | | | - | - |
