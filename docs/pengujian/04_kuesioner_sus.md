# Kuesioner System Usability Scale (SUS)

## 1. Tentang SUS

*System Usability Scale* (SUS) adalah kuesioner 10 pernyataan untuk mengukur tingkat
kegunaan (*usability*) sebuah sistem secara cepat dan andal (Brooke, 1996). Hasilnya berupa
satu skor 0–100. Pernyataan bernomor **ganjil bersifat positif** dan bernomor **genap bersifat
negatif**, sehingga responden tidak bisa asal memilih jawaban yang sama untuk semua nomor.

Terjemahan pada dokumen ini mengacu pada adaptasi Bahasa Indonesia yang sudah diuji
validitasnya oleh Sharfina dan Santoso (2016). Cocokkan dengan naskah aslinya sebelum
dicantumkan di laporan.

Kuesioner dapat diisi dengan dua cara:

1. **Di dalam EDMS (disarankan)**: menu nama user (kanan atas) → **Kuesioner**. Skor dihitung
   otomatis, dan Admin melihat rekapnya di **Admin → Hasil SUS** (bisa diexport ke CSV).
2. **Kertas atau Google Form**: memakai lembar pada bagian 2, lalu dimasukkan ke `sus_template.csv`.

---

## 2. Lembar kuesioner

### Kuesioner Kegunaan Sistem EDMS

Terima kasih telah mencoba EDMS. Kuesioner ini bertujuan menilai kemudahan penggunaan sistem,
**bukan** menilai kemampuan Anda. Jawaban dijaga kerahasiaannya dan hanya dipakai untuk
keperluan penelitian.

#### A. Identitas responden

Kode responden (diisi peneliti): **R____**

| Pertanyaan | Pilihan (beri tanda ✔) |
|---|---|
| 1. Peran Anda di EDMS saat pengujian | ☐ Admin  ☐ Manager  ☐ Staff  ☐ Viewer |
| 2. Departemen / unit kerja | ☐ Administrasi  ☐ Keuangan  ☐ SDM  ☐ TI  ☐ Lainnya: ........ |
| 3. Pengalaman menggunakan komputer | ☐ < 1 tahun  ☐ 1–3 tahun  ☐ 3–5 tahun  ☐ > 5 tahun |
| 4. Seberapa sering Anda mengelola dokumen digital dalam pekerjaan? | ☐ Hampir tidak pernah  ☐ Beberapa kali sebulan  ☐ Beberapa kali seminggu  ☐ Setiap hari |
| 5. Pernah memakai aplikasi pengelola dokumen lain? (Google Drive, SharePoint, dan sejenisnya) | ☐ Ya  ☐ Tidak |

> Tidak perlu menulis nama, NIP/NIM, email, atau nomor telepon.

#### B. Petunjuk pengisian

Berikan tanda ✔ pada **satu** kolom untuk setiap pernyataan, sesuai pengalaman Anda setelah
memakai EDMS. Jawablah semua pernyataan. Jika ragu, pilih jawaban pertama yang terlintas.

| Skala | 1 | 2 | 3 | 4 | 5 |
|---|---|---|---|---|---|
| Arti | Sangat Tidak Setuju | Tidak Setuju | Netral | Setuju | Sangat Setuju |

#### C. Pernyataan

| No | Pernyataan | 1 | 2 | 3 | 4 | 5 |
|---|---|:-:|:-:|:-:|:-:|:-:|
| 1 | Saya berpikir akan menggunakan sistem ini lagi. | ☐ | ☐ | ☐ | ☐ | ☐ |
| 2 | Saya merasa sistem ini rumit untuk digunakan. | ☐ | ☐ | ☐ | ☐ | ☐ |
| 3 | Saya merasa sistem ini mudah digunakan. | ☐ | ☐ | ☐ | ☐ | ☐ |
| 4 | Saya membutuhkan bantuan dari orang lain atau teknisi dalam menggunakan sistem ini. | ☐ | ☐ | ☐ | ☐ | ☐ |
| 5 | Saya merasa fitur-fitur sistem ini berjalan dengan semestinya. | ☐ | ☐ | ☐ | ☐ | ☐ |
| 6 | Saya merasa ada banyak hal yang tidak konsisten (tidak serasi) pada sistem ini. | ☐ | ☐ | ☐ | ☐ | ☐ |
| 7 | Saya merasa orang lain akan memahami cara menggunakan sistem ini dengan cepat. | ☐ | ☐ | ☐ | ☐ | ☐ |
| 8 | Saya merasa sistem ini membingungkan. | ☐ | ☐ | ☐ | ☐ | ☐ |
| 9 | Saya merasa tidak ada hambatan dalam menggunakan sistem ini. | ☐ | ☐ | ☐ | ☐ | ☐ |
| 10 | Saya perlu membiasakan diri terlebih dahulu sebelum menggunakan sistem ini. | ☐ | ☐ | ☐ | ☐ | ☐ |

#### D. Komentar atau saran (opsional)

..................................................................................................

..................................................................................................

---

## 3. Cara menghitung skor SUS

Untuk setiap responden:

1. **Pernyataan ganjil** (1, 3, 5, 7, 9): kontribusi = skor jawaban **− 1**
2. **Pernyataan genap** (2, 4, 6, 8, 10): kontribusi = **5 −** skor jawaban
3. Jumlahkan kesepuluh kontribusi (hasilnya 0–40).
4. Kalikan jumlah tersebut dengan **2,5**, sehingga skor berada di rentang 0–100.

$$
\text{SUS} = 2{,}5 \times \Big[\sum_{i \in \{1,3,5,7,9\}} (Q_i - 1) + \sum_{i \in \{2,4,6,8,10\}} (5 - Q_i)\Big]
$$

**Skor SUS sistem** adalah rata-rata skor seluruh responden:

$$
\overline{\text{SUS}} = \frac{\sum_{r=1}^{n} \text{SUS}_r}{n}
$$

> Skor SUS **bukan persentase**. Skor 70 tidak berarti "70% mudah digunakan". Untuk
> memaknainya, gunakan tabel interpretasi pada bagian 4.

### Rumus Excel

Jika data dibuka di Excel dengan susunan kolom seperti `sus_template.csv`
(A = responden, B = role, C sampai L = Q1 sampai Q10, M = skor_sus), tulis di sel **M2**:

```
=((C2-1)+(5-D2)+(E2-1)+(5-F2)+(G2-1)+(5-H2)+(I2-1)+(5-J2)+(K2-1)+(5-L2))*2.5
```

Lalu tarik (*fill down*) ke baris responden lainnya. Rata-rata sistem: `=AVERAGE(M2:M31)`.

> **Excel berbahasa Indonesia** memakai titik koma dan koma desimal:
> `=((C2-1)+(5-D2)+(E2-1)+(5-F2)+(G2-1)+(5-H2)+(I2-1)+(5-J2)+(K2-1)+(5-L2))*2,5` dan `=RATA-RATA(M2:M31)`.
> Jika file CSV terbuka dalam satu kolom, gunakan **Data → From Text/CSV** dan pilih pemisah *Comma*.

---

## 4. Interpretasi skor

### 4.1 Pembanding rata-rata

Rata-rata skor SUS dari ratusan studi adalah **68**, yang setara dengan persentil ke-50
(Sauro, 2011). Skor di atas 68 berarti kegunaan sistem **di atas rata-rata**, sedangkan di
bawah 68 berarti di bawah rata-rata.

### 4.2 Tabel interpretasi

Tabel berikut dipakai juga oleh halaman **Admin → Hasil SUS** di EDMS.

| Rentang skor SUS | Grade | Adjective rating | Acceptability range |
|---|:-:|---|---|
| 84,1 – 100 | A | Best Imaginable | Acceptable |
| 80,8 – 84,0 | A | Excellent | Acceptable |
| 78,9 – 80,7 | A | Good | Acceptable |
| 72,6 – 78,8 | B | Good | Acceptable |
| 71,1 – 72,5 | C | Good | Acceptable |
| 70,1 – 71,0 | C | OK | Acceptable |
| 62,7 – 70,0 | C | OK | Marginal |
| 51,7 – 62,6 | D | OK | Marginal |
| 50,0 – 51,6 | F | Poor | Marginal |
| 25,1 – 49,9 | F | Poor | Not Acceptable |
| 0 – 25,0 | F | Worst Imaginable | Not Acceptable |

Sumber kolom:

- **Grade**: skala kurva Sauro dan Lewis (2016), diringkas dari A+ sampai F menjadi A–F
  (A = 78,9–100; B = 72,6–78,8; C = 62,7–72,5; D = 51,7–62,6; F < 51,7).
- **Adjective rating**: Bangor, Kortum, dan Miller (2009), dengan batas skor menurut Lewis dan
  Sauro (2018): Best Imaginable > 84,0; Excellent 80,8–84,0; Good 71,1–80,7; OK 51,7–71,0;
  Poor 25,1–51,6; Worst Imaginable ≤ 25.
- **Acceptability range**: Bangor, Kortum, dan Miller (2008, 2009): Not Acceptable < 50;
  Marginal 50–70; Acceptable > 70.

> **Alternatif grade.** Sebagian penelitian memakai skala grade gaya nilai kuliah dari
> Bangor dkk. (2009): A ≥ 90, B 80–89, C 70–79, D 60–69, F < 60. Pilih **satu** skala dan
> sebutkan sumbernya di laporan. Jangan dicampur.

---

## 5. Contoh perhitungan satu responden

Responden R01 (Staff) memberikan jawaban berikut:

| Pernyataan | Q1 | Q2 | Q3 | Q4 | Q5 | Q6 | Q7 | Q8 | Q9 | Q10 |
|---|---|---|---|---|---|---|---|---|---|---|
| Jawaban | 4 | 2 | 5 | 1 | 4 | 2 | 4 | 1 | 4 | 2 |
| Sifat | + | − | + | − | + | − | + | − | + | − |
| Rumus | 4−1 | 5−2 | 5−1 | 5−1 | 4−1 | 5−2 | 4−1 | 5−1 | 4−1 | 5−2 |
| Kontribusi | 3 | 3 | 4 | 4 | 3 | 3 | 3 | 4 | 3 | 3 |

- Jumlah kontribusi = 3 + 3 + 4 + 4 + 3 + 3 + 3 + 4 + 3 + 3 = **33**
- Skor SUS = 33 × 2,5 = **82,5**
- Interpretasi: di atas rata-rata 68; **Grade A**; adjective **Excellent**; **Acceptable**.

## 6. Contoh rekap beberapa responden

| Responden | Role | Skor SUS |
|---|---|---|
| R01 | Staff | 82,5 |
| R02 | Viewer | 50,0 |
| R03 | Manager | 100,0 |
| **Rata-rata** | | **77,5** → Grade B, Good, Acceptable |

Cara menuliskan di laporan (contoh):

> "Hasil pengujian SUS terhadap *n* responden menghasilkan skor rata-rata 77,5. Skor ini
> berada di atas rata-rata industri (68), termasuk grade B, dengan adjective rating *Good*,
> dan berada pada rentang *Acceptable*. Artinya, EDMS dinilai layak dan mudah digunakan."

## 7. Jumlah responden

- Tullis dan Stetson (2004) menunjukkan SUS sudah memberikan hasil yang konsisten mulai
  sekitar **12–14 responden**.
- Untuk penelitian ini disarankan **minimal 15 responden**, dan sebaiknya 20–30, yang mewakili
  semua role (misalnya 2 Admin, 4 Manager, 10 Staff, 4 Viewer).
- Isi kuesioner **setelah** responden menyelesaikan skenario tugas UAT
  (`05_skenario_tugas_uat.md`), agar penilaian didasarkan pada pengalaman nyata.

## 8. Daftar pustaka

- Bangor, A., Kortum, P. T., & Miller, J. T. (2008). An empirical evaluation of the System Usability Scale. *International Journal of Human–Computer Interaction, 24*(6), 574–594.
- Bangor, A., Kortum, P., & Miller, J. (2009). Determining what individual SUS scores mean: Adding an adjective rating scale. *Journal of Usability Studies, 4*(3), 114–123.
- Brooke, J. (1996). SUS: A "quick and dirty" usability scale. Dalam P. W. Jordan, B. Thomas, B. A. Weerdmeester, & I. L. McClelland (Ed.), *Usability Evaluation in Industry* (hlm. 189–194). Taylor & Francis.
- Lewis, J. R., & Sauro, J. (2018). Item benchmarks for the System Usability Scale. *Journal of Usability Studies, 13*(3), 158–167.
- Sauro, J. (2011). *A Practical Guide to the System Usability Scale*. Measuring Usability LLC.
- Sauro, J., & Lewis, J. R. (2016). *Quantifying the User Experience: Practical Statistics for User Research* (2nd ed.). Morgan Kaufmann.
- Sharfina, Z., & Santoso, H. B. (2016). An Indonesian adaptation of the System Usability Scale (SUS). *2016 International Conference on Advanced Computer Science and Information Systems (ICACSIS)*, 145–148.
- Tullis, T. S., & Stetson, J. N. (2004). A comparison of questionnaires for assessing website usability. *Usability Professionals Association (UPA) Conference*.
