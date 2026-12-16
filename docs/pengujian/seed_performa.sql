-- docs/pengujian/seed_performa.sql
-- Membuat dokumen tiruan untuk UJI PERFORMA pencarian (06_uji_performa.md).
--
-- !!! JANGAN jalankan di database edms yang berisi data asli !!!
-- Jalankan di database uji, misalnya hasil import edms_full.sql ke database edms_perf.
-- Dokumen tiruan tidak punya file fisik (download akan menampilkan "File tidak ditemukan").
--
-- Pemakaian di phpMyAdmin (pilih database uji > tab SQL):
--   1) Tempel dan jalankan seluruh isi file ini sekali (membuat prosedur).
--   2) Jalankan:  CALL seed_documents(100);
--      Total dokumen bertambah 100. Untuk 1.000 dokumen jalankan lagi CALL seed_documents(900);
--      untuk 10.000 jalankan lagi CALL seed_documents(9000);
--   3) Cek jumlah:  SELECT COUNT(*) FROM documents;
--
-- Setiap dokumen berisi:
--   - kata umum "anggaran" dan "pengadaan" (muncul di banyak dokumen = hasil pencarian besar)
--   - kata unik "kodeunik<nomor>" (muncul di 1 dokumen = hasil pencarian kecil)

DROP PROCEDURE IF EXISTS seed_documents;

DELIMITER //
CREATE PROCEDURE seed_documents(IN n INT)
BEGIN
  DECLARE i INT DEFAULT 0;
  DECLARE start_no INT;
  DECLARE no INT;
  DECLARE doc_id INT;

  SELECT COALESCE(MAX(id), 0) INTO start_no FROM documents;
  START TRANSACTION;
  WHILE i < n DO
    SET no = start_no + i + 1;
    INSERT INTO documents (title, doc_number, description, folder_id, department_id,
                           category, confidentiality, status, owner_id)
    VALUES (
      CONCAT('Dokumen uji ', ELT(1 + FLOOR(RAND() * 5), 'laporan', 'kontrak', 'faktur', 'kebijakan', 'memo'), ' ', no),
      CONCAT('PERF-', no),
      CONCAT('Deskripsi dokumen uji performa nomor ', no),
      1 + FLOOR(RAND() * 5),
      1 + FLOOR(RAND() * 4),
      ELT(1 + FLOOR(RAND() * 6), 'General', 'Policy', 'Report', 'Contract', 'Invoice', 'Letter'),
      ELT(1 + FLOOR(RAND() * 4), 'public', 'internal', 'confidential', 'restricted'),
      ELT(1 + FLOOR(RAND() * 3), 'draft', 'in_review', 'approved'),
      1 + FLOOR(RAND() * 4)
    );
    SET doc_id = LAST_INSERT_ID();

    INSERT INTO document_versions (document_id, version_no, file_path, file_name, mime_type,
                                   size_bytes, checksum_sha256, content_text, extract_status,
                                   change_note, uploaded_by)
    VALUES (
      doc_id, 1, CONCAT('seed/uji_', no, '.pdf'), CONCAT('uji_', no, '.pdf'), 'application/pdf',
      100000, REPEAT('0', 64),
      CONCAT('Isi dokumen uji kodeunik', no, '. ',
             ELT(1 + FLOOR(RAND() * 4), 'Rencana anggaran tahunan. ', 'Laporan pengadaan barang. ',
                 'Kontrak kerja sama vendor. ', 'Kebijakan internal kantor. '),
             REPEAT('Anggaran pengadaan laporan keuangan kegiatan operasional tahun berjalan. ',
                    20 + FLOOR(RAND() * 80))),
      'done', 'Data uji performa', 1
    );
    UPDATE documents SET current_version_id = LAST_INSERT_ID() WHERE id = doc_id;
    SET i = i + 1;
  END WHILE;
  COMMIT;
END //
DELIMITER ;
