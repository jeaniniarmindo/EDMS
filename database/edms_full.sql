-- =====================================================================
--  EDMS - Electronic Document Management System
--  File database LENGKAP untuk INSTALASI BARU
--
--  Versi    : 1.3 (pencarian full-text + kuesioner SUS + CRUD dokumen Staff)
--  Tanggal  : 2026-12-09
--  Server   : MariaDB 10.4+ (XAMPP) / MySQL 8.0+
--
--  !!! PERINGATAN !!!
--  File ini MENGHAPUS database "edms" yang sudah ada beserta SEMUA
--  datanya (dokumen, user, audit log), lalu membuatnya ulang dari nol.
--  - Untuk database yang sudah berisi data, JANGAN pakai file ini.
--    Pakai database/upgrade_existing.sql.
--  - Backup dulu lewat phpMyAdmin > edms > Export jika ragu.
--
--  Cara import: phpMyAdmin > tab Import > pilih file ini > Go.
--
--  Akun demo (password semua: admin123, SEGERA GANTI setelah login):
--    admin@edms.local    Admin    (Information Technology)
--    manager@edms.local  Manager  (Finance)
--    staff@edms.local    Staff    (Finance)
--    viewer@edms.local   Viewer   (Finance)
-- =====================================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';
SET FOREIGN_KEY_CHECKS = 0;

DROP DATABASE IF EXISTS edms;
CREATE DATABASE edms CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE edms;

-- ---------------------------------------------------------------------
-- Organisasi, user, role, permission
-- ---------------------------------------------------------------------

CREATE TABLE departments (
  id int(10) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(100) NOT NULL,
  code varchar(20) NOT NULL,
  created_at timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (id),
  UNIQUE KEY code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
  id int(10) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(100) NOT NULL,
  email varchar(150) NOT NULL,
  password varchar(255) NOT NULL,
  department_id int(10) unsigned DEFAULT NULL,
  is_active tinyint(1) NOT NULL DEFAULT 1,
  must_change_password tinyint(1) NOT NULL DEFAULT 0,
  failed_logins tinyint(3) unsigned NOT NULL DEFAULT 0,
  last_login_at datetime DEFAULT NULL,
  created_at timestamp NOT NULL DEFAULT current_timestamp(),
  updated_at timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (id),
  UNIQUE KEY email (email),
  KEY fk_users_department (department_id),
  CONSTRAINT fk_users_department FOREIGN KEY (department_id) REFERENCES departments (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE roles (
  id int(10) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(50) NOT NULL,
  description varchar(255) DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE permissions (
  id int(10) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(100) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE role_user (
  user_id int(10) unsigned NOT NULL,
  role_id int(10) unsigned NOT NULL,
  PRIMARY KEY (user_id, role_id),
  KEY fk_ru_role (role_id),
  CONSTRAINT fk_ru_role FOREIGN KEY (role_id) REFERENCES roles (id) ON DELETE CASCADE,
  CONSTRAINT fk_ru_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE permission_role (
  permission_id int(10) unsigned NOT NULL,
  role_id int(10) unsigned NOT NULL,
  PRIMARY KEY (permission_id, role_id),
  KEY fk_pr_role (role_id),
  CONSTRAINT fk_pr_perm FOREIGN KEY (permission_id) REFERENCES permissions (id) ON DELETE CASCADE,
  CONSTRAINT fk_pr_role FOREIGN KEY (role_id) REFERENCES roles (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Folder, dokumen, versi, tag, berbagi
-- ---------------------------------------------------------------------

CREATE TABLE folders (
  id int(10) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(150) NOT NULL,
  parent_id int(10) unsigned DEFAULT NULL,
  department_id int(10) unsigned DEFAULT NULL,
  created_by int(10) unsigned DEFAULT NULL,
  created_at timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (id),
  KEY fk_folders_parent (parent_id),
  KEY fk_folders_dept (department_id),
  KEY fk_folders_user (created_by),
  CONSTRAINT fk_folders_dept FOREIGN KEY (department_id) REFERENCES departments (id) ON DELETE SET NULL,
  CONSTRAINT fk_folders_parent FOREIGN KEY (parent_id) REFERENCES folders (id) ON DELETE CASCADE,
  CONSTRAINT fk_folders_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE documents (
  id int(10) unsigned NOT NULL AUTO_INCREMENT,
  title varchar(255) NOT NULL,
  doc_number varchar(50) DEFAULT NULL,
  description text DEFAULT NULL,
  folder_id int(10) unsigned DEFAULT NULL,
  department_id int(10) unsigned DEFAULT NULL,
  category varchar(50) NOT NULL DEFAULT 'General',
  confidentiality enum('public','internal','confidential','restricted') NOT NULL DEFAULT 'internal',
  status enum('draft','in_review','approved','rejected','archived') NOT NULL DEFAULT 'draft',
  current_version_id int(10) unsigned DEFAULT NULL,
  owner_id int(10) unsigned DEFAULT NULL,
  locked_by int(10) unsigned DEFAULT NULL,
  locked_at datetime DEFAULT NULL,
  retention_until date DEFAULT NULL,
  created_at timestamp NOT NULL DEFAULT current_timestamp(),
  updated_at timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (id),
  UNIQUE KEY doc_number (doc_number),
  KEY idx_documents_status (status),
  KEY idx_documents_category (category),
  KEY fk_docs_folder (folder_id),
  KEY fk_docs_dept (department_id),
  KEY fk_docs_owner (owner_id),
  KEY fk_docs_lock (locked_by),
  KEY fk_docs_current_version (current_version_id),
  FULLTEXT KEY ft_documents (title, doc_number, description),
  CONSTRAINT fk_docs_current_version FOREIGN KEY (current_version_id) REFERENCES document_versions (id) ON DELETE SET NULL,
  CONSTRAINT fk_docs_dept FOREIGN KEY (department_id) REFERENCES departments (id) ON DELETE SET NULL,
  CONSTRAINT fk_docs_folder FOREIGN KEY (folder_id) REFERENCES folders (id) ON DELETE SET NULL,
  CONSTRAINT fk_docs_lock FOREIGN KEY (locked_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_docs_owner FOREIGN KEY (owner_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- content_text / extract_status: teks isi file untuk pencarian (includes/extract.php)
CREATE TABLE document_versions (
  id int(10) unsigned NOT NULL AUTO_INCREMENT,
  document_id int(10) unsigned NOT NULL,
  version_no int(10) unsigned NOT NULL,
  file_path varchar(500) NOT NULL,
  file_name varchar(255) NOT NULL,
  mime_type varchar(100) NOT NULL,
  size_bytes bigint(20) unsigned NOT NULL,
  checksum_sha256 char(64) NOT NULL,
  ocr_text longtext DEFAULT NULL,
  ocr_status enum('none','pending','done','failed') NOT NULL DEFAULT 'none',
  content_text longtext DEFAULT NULL,
  extract_status enum('pending','done','failed','unsupported') NOT NULL DEFAULT 'pending',
  change_note varchar(255) DEFAULT NULL,
  uploaded_by int(10) unsigned DEFAULT NULL,
  created_at timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (id),
  UNIQUE KEY uq_doc_version (document_id, version_no),
  KEY fk_ver_user (uploaded_by),
  KEY idx_versions_extract_status (extract_status),
  FULLTEXT KEY ft_versions_ocr (ocr_text),
  CONSTRAINT fk_ver_doc FOREIGN KEY (document_id) REFERENCES documents (id) ON DELETE CASCADE,
  CONSTRAINT fk_ver_user FOREIGN KEY (uploaded_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- InnoDB hanya bisa membuat satu index FULLTEXT baru per perintah
ALTER TABLE document_versions ADD FULLTEXT KEY ft_versions_content (content_text);

CREATE TABLE tags (
  id int(10) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(50) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE document_tag (
  document_id int(10) unsigned NOT NULL,
  tag_id int(10) unsigned NOT NULL,
  PRIMARY KEY (document_id, tag_id),
  KEY fk_dt_tag (tag_id),
  CONSTRAINT fk_dt_doc FOREIGN KEY (document_id) REFERENCES documents (id) ON DELETE CASCADE,
  CONSTRAINT fk_dt_tag FOREIGN KEY (tag_id) REFERENCES tags (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE document_shares (
  id int(10) unsigned NOT NULL AUTO_INCREMENT,
  document_id int(10) unsigned NOT NULL,
  user_id int(10) unsigned DEFAULT NULL,
  department_id int(10) unsigned DEFAULT NULL,
  shared_by int(10) unsigned DEFAULT NULL,
  created_at timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (id),
  KEY fk_ds_doc (document_id),
  KEY fk_ds_user (user_id),
  KEY fk_ds_dept (department_id),
  KEY fk_ds_by (shared_by),
  CONSTRAINT fk_ds_by FOREIGN KEY (shared_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_ds_dept FOREIGN KEY (department_id) REFERENCES departments (id) ON DELETE CASCADE,
  CONSTRAINT fk_ds_doc FOREIGN KEY (document_id) REFERENCES documents (id) ON DELETE CASCADE,
  CONSTRAINT fk_ds_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Workflow persetujuan
-- ---------------------------------------------------------------------

CREATE TABLE workflow_templates (
  id int(10) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(100) NOT NULL,
  document_category varchar(50) NOT NULL,
  is_active tinyint(1) NOT NULL DEFAULT 1,
  created_at timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE workflow_steps (
  id int(10) unsigned NOT NULL AUTO_INCREMENT,
  template_id int(10) unsigned NOT NULL,
  step_order tinyint(3) unsigned NOT NULL,
  name varchar(100) NOT NULL,
  approver_role_id int(10) unsigned DEFAULT NULL,
  approver_user_id int(10) unsigned DEFAULT NULL,
  due_days tinyint(3) unsigned NOT NULL DEFAULT 3,
  PRIMARY KEY (id),
  UNIQUE KEY uq_template_step (template_id, step_order),
  KEY fk_ws_role (approver_role_id),
  KEY fk_ws_user (approver_user_id),
  CONSTRAINT fk_ws_role FOREIGN KEY (approver_role_id) REFERENCES roles (id) ON DELETE SET NULL,
  CONSTRAINT fk_ws_tpl FOREIGN KEY (template_id) REFERENCES workflow_templates (id) ON DELETE CASCADE,
  CONSTRAINT fk_ws_user FOREIGN KEY (approver_user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE workflow_instances (
  id int(10) unsigned NOT NULL AUTO_INCREMENT,
  document_id int(10) unsigned NOT NULL,
  version_id int(10) unsigned DEFAULT NULL,
  template_id int(10) unsigned NOT NULL,
  current_step tinyint(3) unsigned NOT NULL DEFAULT 1,
  status enum('in_progress','approved','rejected','changes_requested','cancelled') NOT NULL DEFAULT 'in_progress',
  started_by int(10) unsigned DEFAULT NULL,
  started_at timestamp NOT NULL DEFAULT current_timestamp(),
  finished_at datetime DEFAULT NULL,
  PRIMARY KEY (id),
  KEY fk_wi_doc (document_id),
  KEY fk_wi_ver (version_id),
  KEY fk_wi_tpl (template_id),
  KEY fk_wi_user (started_by),
  CONSTRAINT fk_wi_doc FOREIGN KEY (document_id) REFERENCES documents (id) ON DELETE CASCADE,
  CONSTRAINT fk_wi_tpl FOREIGN KEY (template_id) REFERENCES workflow_templates (id),
  CONSTRAINT fk_wi_user FOREIGN KEY (started_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_wi_ver FOREIGN KEY (version_id) REFERENCES document_versions (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE approvals (
  id int(10) unsigned NOT NULL AUTO_INCREMENT,
  instance_id int(10) unsigned NOT NULL,
  step_id int(10) unsigned NOT NULL,
  user_id int(10) unsigned DEFAULT NULL,
  decision enum('pending','approved','rejected','changes_requested') NOT NULL DEFAULT 'pending',
  comment text DEFAULT NULL,
  due_at datetime DEFAULT NULL,
  decided_at datetime DEFAULT NULL,
  PRIMARY KEY (id),
  KEY fk_ap_inst (instance_id),
  KEY fk_ap_step (step_id),
  KEY fk_ap_user (user_id),
  CONSTRAINT fk_ap_inst FOREIGN KEY (instance_id) REFERENCES workflow_instances (id) ON DELETE CASCADE,
  CONSTRAINT fk_ap_step FOREIGN KEY (step_id) REFERENCES workflow_steps (id),
  CONSTRAINT fk_ap_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Notifikasi dan audit log
-- ---------------------------------------------------------------------

CREATE TABLE notifications (
  id int(10) unsigned NOT NULL AUTO_INCREMENT,
  user_id int(10) unsigned NOT NULL,
  document_id int(10) unsigned DEFAULT NULL,
  type varchar(50) NOT NULL,
  message varchar(255) NOT NULL,
  is_read tinyint(1) NOT NULL DEFAULT 0,
  emailed tinyint(1) NOT NULL DEFAULT 0,
  created_at timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (id),
  KEY idx_notif_user (user_id, is_read),
  KEY fk_nt_doc (document_id),
  CONSTRAINT fk_nt_doc FOREIGN KEY (document_id) REFERENCES documents (id) ON DELETE CASCADE,
  CONSTRAINT fk_nt_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sengaja tanpa foreign key: catatan audit tetap ada walau user/dokumen dihapus
CREATE TABLE audit_logs (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id int(10) unsigned DEFAULT NULL,
  document_id int(10) unsigned DEFAULT NULL,
  action varchar(50) NOT NULL,
  ip_address varchar(45) DEFAULT NULL,
  user_agent varchar(255) DEFAULT NULL,
  details_json text DEFAULT NULL,
  created_at timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (id),
  KEY idx_audit_doc (document_id),
  KEY idx_audit_user (user_id),
  KEY idx_audit_action (action, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Kuesioner System Usability Scale (public/survey.php)
-- ---------------------------------------------------------------------

CREATE TABLE sus_responses (
  id int(10) unsigned NOT NULL AUTO_INCREMENT,
  user_id int(10) unsigned NOT NULL,
  q1 tinyint(3) unsigned NOT NULL,
  q2 tinyint(3) unsigned NOT NULL,
  q3 tinyint(3) unsigned NOT NULL,
  q4 tinyint(3) unsigned NOT NULL,
  q5 tinyint(3) unsigned NOT NULL,
  q6 tinyint(3) unsigned NOT NULL,
  q7 tinyint(3) unsigned NOT NULL,
  q8 tinyint(3) unsigned NOT NULL,
  q9 tinyint(3) unsigned NOT NULL,
  q10 tinyint(3) unsigned NOT NULL,
  score decimal(5,2) NOT NULL,
  comment text DEFAULT NULL,
  created_at timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (id),
  UNIQUE KEY uq_sus_user (user_id),
  CONSTRAINT fk_sus_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT chk_sus_answers CHECK (
    q1 BETWEEN 1 AND 5 AND q2 BETWEEN 1 AND 5 AND q3 BETWEEN 1 AND 5 AND q4 BETWEEN 1 AND 5
    AND q5 BETWEEN 1 AND 5 AND q6 BETWEEN 1 AND 5 AND q7 BETWEEN 1 AND 5 AND q8 BETWEEN 1 AND 5
    AND q9 BETWEEN 1 AND 5 AND q10 BETWEEN 1 AND 5),
  CONSTRAINT chk_sus_score CHECK (score BETWEEN 0 AND 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- DATA AWAL
-- =====================================================================

INSERT INTO departments (id, name, code) VALUES
  (1, 'Administration', 'ADM'),
  (2, 'Finance', 'FIN'),
  (3, 'Human Resources', 'HR'),
  (4, 'Information Technology', 'IT');

INSERT INTO roles (id, name, description) VALUES
  (1, 'Admin', 'Full access, manages users, roles and workflows'),
  (2, 'Manager', 'Approves documents and manages own department'),
  (3, 'Staff', 'Uploads and edits own documents'),
  (4, 'Viewer', 'Read-only access');

INSERT INTO permissions (id, name) VALUES
  (1, 'document.view'),
  (2, 'document.view_all'),
  (3, 'document.upload'),
  (4, 'document.edit'),
  (5, 'document.delete'),
  (6, 'document.approve'),
  (7, 'document.share'),
  (8, 'user.manage'),
  (9, 'workflow.manage'),
  (10, 'audit.view');

-- Admin: semua permission
INSERT INTO permission_role (permission_id, role_id)
  SELECT id, 1 FROM permissions;
-- Manager: semua kecuali view_all, user.manage, workflow.manage
INSERT INTO permission_role (permission_id, role_id) VALUES
  (1, 2), (3, 2), (4, 2), (5, 2), (6, 2), (7, 2), (10, 2);
-- Staff: lihat, upload, edit, hapus (hanya dokumen miliknya yang Draft/Rejected, diatur di aplikasi)
INSERT INTO permission_role (permission_id, role_id) VALUES
  (1, 3), (3, 3), (4, 3), (5, 3);
-- Viewer: hanya lihat
INSERT INTO permission_role (permission_id, role_id) VALUES
  (1, 4);

-- Password semua akun demo: admin123 (bcrypt)
INSERT INTO users (id, name, email, password, department_id, is_active, must_change_password) VALUES
  (1, 'System Administrator', 'admin@edms.local',   '$2y$10$4cohBbavxkWg.d.ZGaQYne2zos9S/TpG/QCT31Fv3uQ3hbTf.TtV.', 4, 1, 0),
  (2, 'Demo Manager',         'manager@edms.local', '$2y$10$4cohBbavxkWg.d.ZGaQYne2zos9S/TpG/QCT31Fv3uQ3hbTf.TtV.', 2, 1, 0),
  (3, 'Demo Staff',           'staff@edms.local',   '$2y$10$4cohBbavxkWg.d.ZGaQYne2zos9S/TpG/QCT31Fv3uQ3hbTf.TtV.', 2, 1, 0),
  (4, 'Demo Viewer',          'viewer@edms.local',  '$2y$10$4cohBbavxkWg.d.ZGaQYne2zos9S/TpG/QCT31Fv3uQ3hbTf.TtV.', 2, 1, 0);

INSERT INTO role_user (user_id, role_id) VALUES
  (1, 1), (2, 2), (3, 3), (4, 4);

INSERT INTO folders (id, name, parent_id, department_id, created_by) VALUES
  (1, 'Finance', NULL, 2, 1),
  (2, 'Invoices', 1, 2, 1),
  (3, 'Reports', 1, 2, 1),
  (4, 'Human Resources', NULL, 3, 1),
  (5, 'Policies', NULL, 1, 1);

INSERT INTO tags (id, name) VALUES
  (1, 'urgent'),
  (2, '2026'),
  (3, 'policy'),
  (4, 'report'),
  (5, 'contract');

INSERT INTO workflow_templates (id, name, document_category, is_active) VALUES
  (1, 'Standard approval', 'General', 1),
  (2, 'Policy approval', 'Policy', 1);

INSERT INTO workflow_steps (id, template_id, step_order, name, approver_role_id, approver_user_id, due_days) VALUES
  (1, 1, 1, 'Manager review', 2, NULL, 3),
  (2, 2, 1, 'Manager review', 2, NULL, 3),
  (3, 2, 2, 'Admin final sign', 1, NULL, 2);

SET FOREIGN_KEY_CHECKS = 1;
