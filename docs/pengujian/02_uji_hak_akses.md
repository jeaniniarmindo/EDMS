# Pengujian Hak Akses EDMS

## 1. Tujuan

Memastikan setiap role hanya dapat membuka halaman dan menjalankan aksi yang menjadi haknya,
dan hanya dapat melihat dokumen sesuai departemen serta tingkat kerahasiaannya. Pengujian ini
juga memeriksa celah *Insecure Direct Object Reference* (IDOR), yaitu mencoba membuka data
milik orang lain dengan mengganti angka `id` di URL atau di form.

## 2. Aturan hak akses yang diuji

### 2.1 Permission per role

| Permission | Admin | Manager | Staff | Viewer |
|---|:---:|:---:|:---:|:---:|
| document.view (lihat dokumen) | ✔ | ✔ | ✔ | ✔ |
| document.view_all (lihat semua dokumen) | ✔ | | | |
| document.upload | ✔ | ✔ | ✔ | |
| document.edit (versi baru, restore, check-out, submit, edit data dokumen) | ✔ | ✔ | ✔ | |
| document.delete (hapus dokumen) | ✔ semua | ✔ departemen sendiri | ✔ milik sendiri, hanya Draft/Rejected | |
| document.approve | ✔ | ✔ | | |
| audit.view | ✔ | ✔ (departemen sendiri) | | |
| user.manage (user, departemen, folder, reindex, hasil SUS) | ✔ | | | |

### 2.2 Siapa boleh mengubah dokumen

- **Admin**: semua dokumen.
- **Manager**: dokumen milik departemennya.
- **Staff**: hanya dokumen miliknya sendiri.

### 2.3 Siapa boleh melihat dokumen

| Kerahasiaan | Yang boleh melihat |
|---|---|
| Public | Semua user yang login |
| Internal | Pemilik, Admin, dan semua user di departemen yang sama |
| Confidential | Pemilik, Admin, dan **Manager** di departemen yang sama |
| Restricted | Hanya pemilik dan Admin |

### 2.4 Arti hasil

| Hasil | Artinya |
|---|---|
| **Boleh** | Halaman terbuka atau aksi berhasil |
| **403** | Muncul teks "403 - Anda tidak memiliki akses ke halaman ini." dan tercatat `access_denied` di audit log |
| **Diarahkan** | Dikembalikan ke halaman lain dengan pesan merah atau kuning (pesannya ditulis di kolom keterangan) |
| **Tidak tampil** | Menu atau tombol tidak terlihat oleh role tersebut |

## 3. Persiapan data

1. Import database bersih (`database/edms_full.sql`).
2. Admin membuat user tambahan **Uji HR** (`uji.hr@edms.local`, role Staff, departemen
   Human Resources), lalu login sekali sebagai Uji HR untuk mengganti password dan upload
   1 dokumen bebas (dipakai untuk HA-IDOR-06).
3. Login sebagai **staff@edms.local** dan upload 4 dokumen (folder Finance):

   | Judul | Kerahasiaan |
   |---|---|
   | AKSES Public | Public |
   | AKSES Internal | Internal |
   | AKSES Confidential | Confidential |
   | AKSES Restricted Staff | Restricted |

4. Login sebagai **admin@edms.local** dan upload 1 dokumen **AKSES Restricted Admin** (Restricted).
5. Catat ID setiap dokumen. ID terlihat di URL saat dokumen dibuka, misalnya `document.php?id=7`.

| Dokumen | ID |
|---|---|
| AKSES Public | ...... |
| AKSES Internal | ...... |
| AKSES Confidential | ...... |
| AKSES Restricted Staff | ...... |
| AKSES Restricted Admin | ...... |

---

## 4. Matriks halaman dan aksi × role

Cara uji: login sebagai setiap role, buka halaman lewat menu (jika ada) **dan** lewat URL
langsung. Untuk aksi berbentuk tombol (POST), uji lewat tombol di halaman detail dokumen.
URL dasar: `http://localhost/EDMS/public/`.

| No | Halaman / aksi | Admin | Manager | Staff | Viewer | Keterangan | Hasil Aktual | Status |
|---|---|---|---|---|---|---|---|---|
| 1 | `dashboard.php` | Boleh | Boleh | Boleh | Boleh | Angka di kartu hanya menghitung dokumen yang boleh dilihat | | |
| 2 | `documents.php` | Boleh | Boleh | Boleh | Boleh | Daftar mengikuti aturan 2.3 | | |
| 3 | `upload.php` | Boleh | Boleh | Boleh | 403, menu Upload tidak tampil | | | |
| 4 | `document.php?id=` AKSES Internal | Boleh | Boleh | Boleh | Boleh | Uji HR: Diarahkan ke Documents, "Dokumen tidak ditemukan atau Anda tidak memiliki akses." | | |
| 5 | `document.php?id=` AKSES Confidential | Boleh | Boleh | Boleh (pemilik) | Diarahkan | Pesan sama dengan no. 4 | | |
| 6 | `download.php?id=` dokumen Restricted milik orang lain | Boleh (pakai AKSES Restricted Staff) | Ditolak | Ditolak | Ditolak | Manager/Staff/Viewer memakai AKSES Restricted Admin; muncul "Dokumen tidak ditemukan atau Anda tidak memiliki akses." (HTTP 404, sengaja tidak membocorkan bahwa dokumen ada) | | |
| 7 | **Versi baru** (`new_version.php`) | Boleh (semua dokumen) | Boleh (dokumen Finance) | Boleh (dokumen sendiri) | 403, tombol tidak tampil | Staff pada dokumen orang lain: tombol tidak tampil; jika dipaksa, Diarahkan "Anda tidak memiliki izin mengubah dokumen ini." | | |
| 8 | **Restore** (`restore.php`) | Boleh | Boleh (dokumen Finance) | Boleh (dokumen sendiri) | 403, tombol tidak tampil | Sama dengan no. 7 | | |
| 9 | **Check-out** (`checkout.php`) | Boleh | Boleh (dokumen Finance) | Boleh (dokumen sendiri) | 403, tombol tidak tampil | Dokumen orang lain: Diarahkan, "Dokumen tidak ditemukan atau Anda tidak memiliki akses." | | |
| 10 | **Submit for review** (`submit.php`) | Boleh | Boleh (dokumen Finance) | Boleh (dokumen sendiri) | 403, tombol tidak tampil | Hanya untuk dokumen berstatus Draft | | |
| 11 | **Setujui / Tolak / Minta revisi** (`approve.php`) | Boleh (jika approver) | Boleh (jika approver) | 403 | 403 | Bukan approver langkah itu: "Anda bukan approver untuk langkah ini." | | |
| 12 | `tasks.php` (My tasks) | Boleh | Boleh | Boleh | Boleh | Staff/Viewer: "Tidak ada dokumen yang menunggu persetujuan Anda." | | |
| 13 | `admin/users.php` | Boleh | 403 | 403 | 403 | Menu Admin → Kelola user hanya tampil untuk Admin | | |
| 14 | `admin/departments.php` | Boleh | 403 | 403 | 403 | | | |
| 15 | `admin/folders.php` | Boleh | 403 | 403 | 403 | | | |
| 16 | `admin/audit.php` | Boleh (semua) | Boleh (hanya departemen Finance) | 403 | 403 | Menu Admin untuk Manager hanya berisi "Audit log" | | |
| 17 | `admin/reindex.php` | Boleh | 403 | 403 | 403 | | | |
| 18 | `admin/sus_report.php` | Boleh | 403 | 403 | 403 | | | |
| 19 | `search.php` | Boleh | Boleh | Boleh | Boleh | Hasil mengikuti aturan 2.3 | | |
| 20 | `survey.php` (Kuesioner) | Boleh | Boleh | Boleh | Boleh | Hanya bisa diisi satu kali per user | | |
| 21 | Menu **Admin** di navbar | Tampil | Tampil (isi: Audit log) | Tidak tampil | Tidak tampil | | | |

> Halaman aksi (`new_version.php`, `restore.php`, `checkout.php`, `submit.php`, `approve.php`)
> hanya menerima POST. Jika dibuka lewat URL (GET), user yang berhak akan **diarahkan** ke
> Documents atau My tasks. Role tanpa permission tetap mendapat **403**.

---

## 5. Matriks visibilitas dokumen × user

Login sebagai setiap user, buka **Documents**, lalu cari `AKSES`. Tulis ✔ jika dokumen tampil
dan ✘ jika tidak.

| Dokumen | Admin (IT) | Manager (Finance) | Staff (Finance, pemilik) | Viewer (Finance) | Uji HR (HR) |
|---|---|---|---|---|---|
| AKSES Public | Diharapkan ✔ / Aktual: | ✔ / | ✔ / | ✔ / | ✔ / |
| AKSES Internal | ✔ / | ✔ / | ✔ / | ✔ / | ✘ / |
| AKSES Confidential | ✔ / | ✔ / | ✔ / | ✘ / | ✘ / |
| AKSES Restricted Staff | ✔ / | ✘ / | ✔ / | ✘ / | ✘ / |
| AKSES Restricted Admin | ✔ / | ✘ / | ✘ / | ✘ / | ✘ / |

Ulangi pengecekan yang sama di halaman **Search** dan pada angka kartu **Dashboard**.

---

## 6. Uji manipulasi ID (IDOR)

| No | ID Uji | Role | Skenario | Langkah | Data Uji | Hasil yang Diharapkan | Hasil Aktual | Status |
|---|---|---|---|---|---|---|---|---|
| 1 | HA-IDOR-01 | Viewer | Ganti `id` di URL detail dokumen | Buka dokumen yang boleh dilihat, lalu ganti angka di `document.php?id=...` menjadi ID AKSES Confidential | ID AKSES Confidential | Diarahkan ke Documents dengan pesan "Dokumen tidak ditemukan atau Anda tidak memiliki akses." Audit log mencatat `access_denied` | | |
| 2 | HA-IDOR-02 | Uji HR | Ganti `id` ke dokumen Internal departemen lain | Buka `document.php?id=` ID AKSES Internal | ID AKSES Internal | Diarahkan dengan pesan yang sama | | |
| 3 | HA-IDOR-03 | Manager | Download dokumen Restricted lewat URL | Buka `download.php?id=` ID AKSES Restricted Admin | ID AKSES Restricted Admin | "Dokumen tidak ditemukan atau Anda tidak memiliki akses." File tidak terunduh | | |
| 4 | HA-IDOR-04 | Viewer | Preview inline dokumen terlarang | Buka `download.php?id=<ID Confidential>&inline=1` | ID AKSES Confidential | Ditolak dengan pesan yang sama | | |
| 5 | HA-IDOR-05 | Staff | Download versi milik dokumen lain | Buka `download.php?id=<ID AKSES Public>&v=<ID versi dokumen lain>`. ID versi terlihat pada link download di tab Riwayat versi | Pasangan id/v tidak cocok | "Versi dokumen tidak ditemukan." | | |
| 6 | HA-IDOR-06 | Uji HR | Kirim form versi baru untuk dokumen orang lain | Buka dokumen sendiri → **Versi baru**. Sebelum upload, klik kanan form → Inspect, ubah nilai `<input type="hidden" name="id">` menjadi ID AKSES Internal | ID AKSES Internal | Diarahkan dengan "Dokumen tidak ditemukan atau Anda tidak memiliki akses." Versi dokumen target tidak bertambah | | |
| 7 | HA-IDOR-07 | Staff | Check-out dokumen milik orang lain | Pada form Check-out dokumen sendiri, ubah hidden input `id` menjadi ID AKSES Restricted Admin | ID AKSES Restricted Admin | Diarahkan dengan "Dokumen tidak ditemukan atau Anda tidak memiliki akses." | | |
| 8 | HA-IDOR-08 | Manager | Memutuskan tugas yang bukan miliknya | Buat dokumen Policy yang sudah sampai langkah "Admin final sign". Pada form keputusan tugas lain milik manager, ubah hidden input `approval_id` menjadi ID approval langkah Admin | approval_id langkah Admin | "Anda bukan approver untuk langkah ini." Keputusan tidak tersimpan | | |
| 9 | HA-IDOR-09 | Staff | Hasil pencarian tidak membocorkan dokumen | Cari `AKSES` di Search | `AKSES` | Hanya dokumen yang ✔ di bagian 5 yang tampil; potongan teks dokumen terlarang tidak muncul | | |

## 7. Rekapitulasi

| Bagian | Jumlah uji | Sesuai harapan | Tidak sesuai |
|---|---|---|---|
| Matriks halaman × role (21 baris × 4 role) | 84 | | |
| Matriks visibilitas dokumen (5 × 5) | 25 | | |
| Uji manipulasi ID | 9 | | |
| **Total** | **118** | | |
