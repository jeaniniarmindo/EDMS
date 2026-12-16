-- database/migrations/2026_12_fulltext_search.sql
-- Fitur pencarian full-text (isi file dokumen).
-- Jalankan SEKALI di phpMyAdmin: pilih database "edms" > tab SQL > tempel semua > Go.
-- Aman dijalankan ulang (memakai IF EXISTS / IF NOT EXISTS milik MariaDB).

-- 1) Kolom teks hasil ekstraksi + status ekstraksi pada setiap versi.
--    Versi lama otomatis berstatus 'pending' dan bisa diproses di Admin > Reindex pencarian.
ALTER TABLE document_versions
    ADD COLUMN IF NOT EXISTS content_text LONGTEXT NULL AFTER ocr_status,
    ADD COLUMN IF NOT EXISTS extract_status ENUM('pending','done','failed','unsupported') NOT NULL DEFAULT 'pending' AFTER content_text;

-- 2) Index FULLTEXT untuk isi file (dibuat terpisah: InnoDB hanya bisa membuat
--    satu index FULLTEXT per perintah).
ALTER TABLE document_versions
    ADD FULLTEXT INDEX IF NOT EXISTS ft_versions_content (content_text);

-- 3) Index untuk mempercepat halaman Reindex (cari versi berdasarkan status).
ALTER TABLE document_versions
    ADD INDEX IF NOT EXISTS idx_versions_extract_status (extract_status);

-- 4) Index FULLTEXT dokumen sekarang mencakup doc_number juga.
--    Index lama ft_documents (title, description) dihapus lalu dibuat ulang.
ALTER TABLE documents
    DROP INDEX IF EXISTS ft_documents;

ALTER TABLE documents
    ADD FULLTEXT INDEX ft_documents (title, doc_number, description);
