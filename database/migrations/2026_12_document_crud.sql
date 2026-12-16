-- =====================================================================
--  Migration: CRUD dokumen untuk Staff (izin hapus)
--  Tanggal  : 2026-12-09
--
--  Memberi role Staff izin "document.delete". Manager dan Admin sudah
--  memilikinya. Aturan detail tetap diatur di aplikasi:
--    - Staff   : hanya dokumen MILIKNYA yang berstatus Draft atau Rejected
--    - Manager : dokumen departemennya (kecuali yang sedang In review)
--    - Admin   : semua dokumen (kecuali yang sedang In review)
--
--  Aman dijalankan lebih dari sekali (INSERT IGNORE). Tidak mengubah
--  atau menghapus data lain.
--
--  Cara menjalankan: phpMyAdmin -> pilih database edms -> tab SQL ->
--  tempel isi file ini -> Go. Setelah itu semua user Staff harus
--  LOGOUT lalu LOGIN lagi agar izin baru terbaca.
-- =====================================================================

INSERT IGNORE INTO permissions (name) VALUES ('document.delete');

INSERT IGNORE INTO permission_role (permission_id, role_id)
  SELECT p.id, r.id
  FROM permissions p CROSS JOIN roles r
  WHERE p.name = 'document.delete' AND r.name = 'Staff';

-- Cek hasil: harus muncul baris Staff dan Manager (dan Admin)
SELECT r.name AS role, p.name AS permission
FROM permission_role pr
JOIN roles r ON r.id = pr.role_id
JOIN permissions p ON p.id = pr.permission_id
WHERE p.name = 'document.delete';
