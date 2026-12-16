-- =====================================================================
--  EDMS - UPGRADE database yang SUDAH BERJALAN (berisi data)
--
--  Versi    : 1.2 (pencarian full-text + kuesioner SUS)
--  Tanggal  : 2026-12-09
--  Server   : MariaDB 10.4+ (XAMPP)
--
--  - TIDAK menghapus data apa pun: hanya menambah tabel, kolom, dan index
--    yang belum ada (CREATE TABLE IF NOT EXISTS, ADD ... IF NOT EXISTS).
--  - Aman dijalankan berkali-kali. Pesan "Duplicate column/key, skipping"
--    adalah NORMAL (artinya bagian itu sudah ada).
--  - Foreign key TIDAK ditambahkan ke tabel lama (bisa gagal jika data
--    lama tidak konsisten). Tabel yang baru dibuat sudah memakai foreign key.
--
--  Cara pakai: phpMyAdmin > klik database "edms" di kiri > tab Import
--  (atau tab SQL) > pilih/tempel file ini > Go.
--  Disarankan backup dulu: phpMyAdmin > edms > Export.
--
--  Setelah selesai: buka aplikasi > Admin > Reindex pencarian, supaya isi
--  file dokumen lama bisa dicari.
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------
-- 1) Tabel dan kolom (yang belum ada saja)
-- ---------------------------------------------------------------------

-- ----- departments -----
CREATE TABLE IF NOT EXISTS departments (
  id int(10) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(100) NOT NULL,
  code varchar(20) NOT NULL,
  created_at timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (id),
  UNIQUE KEY code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE departments
  ADD COLUMN IF NOT EXISTS name varchar(100) NOT NULL AFTER id,
  ADD COLUMN IF NOT EXISTS code varchar(20) NOT NULL AFTER name,
  ADD COLUMN IF NOT EXISTS created_at timestamp NOT NULL DEFAULT current_timestamp() AFTER code;
ALTER TABLE departments
  ADD UNIQUE KEY IF NOT EXISTS code (code);

-- ----- users -----
CREATE TABLE IF NOT EXISTS users (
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
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS name varchar(100) NOT NULL AFTER id,
  ADD COLUMN IF NOT EXISTS email varchar(150) NOT NULL AFTER name,
  ADD COLUMN IF NOT EXISTS password varchar(255) NOT NULL AFTER email,
  ADD COLUMN IF NOT EXISTS department_id int(10) unsigned DEFAULT NULL AFTER password,
  ADD COLUMN IF NOT EXISTS is_active tinyint(1) NOT NULL DEFAULT 1 AFTER department_id,
  ADD COLUMN IF NOT EXISTS must_change_password tinyint(1) NOT NULL DEFAULT 0 AFTER is_active,
  ADD COLUMN IF NOT EXISTS failed_logins tinyint(3) unsigned NOT NULL DEFAULT 0 AFTER must_change_password,
  ADD COLUMN IF NOT EXISTS last_login_at datetime DEFAULT NULL AFTER failed_logins,
  ADD COLUMN IF NOT EXISTS created_at timestamp NOT NULL DEFAULT current_timestamp() AFTER last_login_at,
  ADD COLUMN IF NOT EXISTS updated_at timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() AFTER created_at;
ALTER TABLE users
  ADD UNIQUE KEY IF NOT EXISTS email (email),
  ADD KEY IF NOT EXISTS fk_users_department (department_id);

-- ----- roles -----
CREATE TABLE IF NOT EXISTS roles (
  id int(10) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(50) NOT NULL,
  description varchar(255) DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE roles
  ADD COLUMN IF NOT EXISTS name varchar(50) NOT NULL AFTER id,
  ADD COLUMN IF NOT EXISTS description varchar(255) DEFAULT NULL AFTER name;
ALTER TABLE roles
  ADD UNIQUE KEY IF NOT EXISTS name (name);

-- ----- permissions -----
CREATE TABLE IF NOT EXISTS permissions (
  id int(10) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(100) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE permissions
  ADD COLUMN IF NOT EXISTS name varchar(100) NOT NULL AFTER id;
ALTER TABLE permissions
  ADD UNIQUE KEY IF NOT EXISTS name (name);

-- ----- role_user -----
CREATE TABLE IF NOT EXISTS role_user (
  user_id int(10) unsigned NOT NULL,
  role_id int(10) unsigned NOT NULL,
  PRIMARY KEY (user_id, role_id),
  KEY fk_ru_role (role_id),
  CONSTRAINT fk_ru_role FOREIGN KEY (role_id) REFERENCES roles (id) ON DELETE CASCADE,
  CONSTRAINT fk_ru_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE role_user
  ADD COLUMN IF NOT EXISTS user_id int(10) unsigned NOT NULL FIRST,
  ADD COLUMN IF NOT EXISTS role_id int(10) unsigned NOT NULL AFTER user_id;
ALTER TABLE role_user
  ADD KEY IF NOT EXISTS fk_ru_role (role_id);

-- ----- permission_role -----
CREATE TABLE IF NOT EXISTS permission_role (
  permission_id int(10) unsigned NOT NULL,
  role_id int(10) unsigned NOT NULL,
  PRIMARY KEY (permission_id, role_id),
  KEY fk_pr_role (role_id),
  CONSTRAINT fk_pr_perm FOREIGN KEY (permission_id) REFERENCES permissions (id) ON DELETE CASCADE,
  CONSTRAINT fk_pr_role FOREIGN KEY (role_id) REFERENCES roles (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE permission_role
  ADD COLUMN IF NOT EXISTS permission_id int(10) unsigned NOT NULL FIRST,
  ADD COLUMN IF NOT EXISTS role_id int(10) unsigned NOT NULL AFTER permission_id;
ALTER TABLE permission_role
  ADD KEY IF NOT EXISTS fk_pr_role (role_id);

-- ----- folders -----
CREATE TABLE IF NOT EXISTS folders (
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
ALTER TABLE folders
  ADD COLUMN IF NOT EXISTS name varchar(150) NOT NULL AFTER id,
  ADD COLUMN IF NOT EXISTS parent_id int(10) unsigned DEFAULT NULL AFTER name,
  ADD COLUMN IF NOT EXISTS department_id int(10) unsigned DEFAULT NULL AFTER parent_id,
  ADD COLUMN IF NOT EXISTS created_by int(10) unsigned DEFAULT NULL AFTER department_id,
  ADD COLUMN IF NOT EXISTS created_at timestamp NOT NULL DEFAULT current_timestamp() AFTER created_by;
ALTER TABLE folders
  ADD KEY IF NOT EXISTS fk_folders_parent (parent_id),
  ADD KEY IF NOT EXISTS fk_folders_dept (department_id),
  ADD KEY IF NOT EXISTS fk_folders_user (created_by);

-- ----- documents -----
CREATE TABLE IF NOT EXISTS documents (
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
ALTER TABLE documents
  ADD COLUMN IF NOT EXISTS title varchar(255) NOT NULL AFTER id,
  ADD COLUMN IF NOT EXISTS doc_number varchar(50) DEFAULT NULL AFTER title,
  ADD COLUMN IF NOT EXISTS description text DEFAULT NULL AFTER doc_number,
  ADD COLUMN IF NOT EXISTS folder_id int(10) unsigned DEFAULT NULL AFTER description,
  ADD COLUMN IF NOT EXISTS department_id int(10) unsigned DEFAULT NULL AFTER folder_id,
  ADD COLUMN IF NOT EXISTS category varchar(50) NOT NULL DEFAULT 'General' AFTER department_id,
  ADD COLUMN IF NOT EXISTS confidentiality enum('public','internal','confidential','restricted') NOT NULL DEFAULT 'internal' AFTER category,
  ADD COLUMN IF NOT EXISTS status enum('draft','in_review','approved','rejected','archived') NOT NULL DEFAULT 'draft' AFTER confidentiality,
  ADD COLUMN IF NOT EXISTS current_version_id int(10) unsigned DEFAULT NULL AFTER status,
  ADD COLUMN IF NOT EXISTS owner_id int(10) unsigned DEFAULT NULL AFTER current_version_id,
  ADD COLUMN IF NOT EXISTS locked_by int(10) unsigned DEFAULT NULL AFTER owner_id,
  ADD COLUMN IF NOT EXISTS locked_at datetime DEFAULT NULL AFTER locked_by,
  ADD COLUMN IF NOT EXISTS retention_until date DEFAULT NULL AFTER locked_at,
  ADD COLUMN IF NOT EXISTS created_at timestamp NOT NULL DEFAULT current_timestamp() AFTER retention_until,
  ADD COLUMN IF NOT EXISTS updated_at timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() AFTER created_at;
ALTER TABLE documents
  ADD UNIQUE KEY IF NOT EXISTS doc_number (doc_number),
  ADD KEY IF NOT EXISTS idx_documents_status (status),
  ADD KEY IF NOT EXISTS idx_documents_category (category),
  ADD KEY IF NOT EXISTS fk_docs_folder (folder_id),
  ADD KEY IF NOT EXISTS fk_docs_dept (department_id),
  ADD KEY IF NOT EXISTS fk_docs_owner (owner_id),
  ADD KEY IF NOT EXISTS fk_docs_lock (locked_by),
  ADD KEY IF NOT EXISTS fk_docs_current_version (current_version_id);

-- ----- document_versions -----
CREATE TABLE IF NOT EXISTS document_versions (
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
ALTER TABLE document_versions
  ADD COLUMN IF NOT EXISTS document_id int(10) unsigned NOT NULL AFTER id,
  ADD COLUMN IF NOT EXISTS version_no int(10) unsigned NOT NULL AFTER document_id,
  ADD COLUMN IF NOT EXISTS file_path varchar(500) NOT NULL AFTER version_no,
  ADD COLUMN IF NOT EXISTS file_name varchar(255) NOT NULL AFTER file_path,
  ADD COLUMN IF NOT EXISTS mime_type varchar(100) NOT NULL AFTER file_name,
  ADD COLUMN IF NOT EXISTS size_bytes bigint(20) unsigned NOT NULL AFTER mime_type,
  ADD COLUMN IF NOT EXISTS checksum_sha256 char(64) NOT NULL AFTER size_bytes,
  ADD COLUMN IF NOT EXISTS ocr_text longtext DEFAULT NULL AFTER checksum_sha256,
  ADD COLUMN IF NOT EXISTS ocr_status enum('none','pending','done','failed') NOT NULL DEFAULT 'none' AFTER ocr_text,
  ADD COLUMN IF NOT EXISTS content_text longtext DEFAULT NULL AFTER ocr_status,
  ADD COLUMN IF NOT EXISTS extract_status enum('pending','done','failed','unsupported') NOT NULL DEFAULT 'pending' AFTER content_text,
  ADD COLUMN IF NOT EXISTS change_note varchar(255) DEFAULT NULL AFTER extract_status,
  ADD COLUMN IF NOT EXISTS uploaded_by int(10) unsigned DEFAULT NULL AFTER change_note,
  ADD COLUMN IF NOT EXISTS created_at timestamp NOT NULL DEFAULT current_timestamp() AFTER uploaded_by;
ALTER TABLE document_versions
  ADD UNIQUE KEY IF NOT EXISTS uq_doc_version (document_id, version_no),
  ADD KEY IF NOT EXISTS fk_ver_user (uploaded_by),
  ADD KEY IF NOT EXISTS idx_versions_extract_status (extract_status);
ALTER TABLE document_versions ADD FULLTEXT KEY IF NOT EXISTS ft_versions_ocr (ocr_text);

-- ----- tags -----
CREATE TABLE IF NOT EXISTS tags (
  id int(10) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(50) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE tags
  ADD COLUMN IF NOT EXISTS name varchar(50) NOT NULL AFTER id;
ALTER TABLE tags
  ADD UNIQUE KEY IF NOT EXISTS name (name);

-- ----- document_tag -----
CREATE TABLE IF NOT EXISTS document_tag (
  document_id int(10) unsigned NOT NULL,
  tag_id int(10) unsigned NOT NULL,
  PRIMARY KEY (document_id, tag_id),
  KEY fk_dt_tag (tag_id),
  CONSTRAINT fk_dt_doc FOREIGN KEY (document_id) REFERENCES documents (id) ON DELETE CASCADE,
  CONSTRAINT fk_dt_tag FOREIGN KEY (tag_id) REFERENCES tags (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE document_tag
  ADD COLUMN IF NOT EXISTS document_id int(10) unsigned NOT NULL FIRST,
  ADD COLUMN IF NOT EXISTS tag_id int(10) unsigned NOT NULL AFTER document_id;
ALTER TABLE document_tag
  ADD KEY IF NOT EXISTS fk_dt_tag (tag_id);

-- ----- document_shares -----
CREATE TABLE IF NOT EXISTS document_shares (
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
ALTER TABLE document_shares
  ADD COLUMN IF NOT EXISTS document_id int(10) unsigned NOT NULL AFTER id,
  ADD COLUMN IF NOT EXISTS user_id int(10) unsigned DEFAULT NULL AFTER document_id,
  ADD COLUMN IF NOT EXISTS department_id int(10) unsigned DEFAULT NULL AFTER user_id,
  ADD COLUMN IF NOT EXISTS shared_by int(10) unsigned DEFAULT NULL AFTER department_id,
  ADD COLUMN IF NOT EXISTS created_at timestamp NOT NULL DEFAULT current_timestamp() AFTER shared_by;
ALTER TABLE document_shares
  ADD KEY IF NOT EXISTS fk_ds_doc (document_id),
  ADD KEY IF NOT EXISTS fk_ds_user (user_id),
  ADD KEY IF NOT EXISTS fk_ds_dept (department_id),
  ADD KEY IF NOT EXISTS fk_ds_by (shared_by);

-- ----- workflow_templates -----
CREATE TABLE IF NOT EXISTS workflow_templates (
  id int(10) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(100) NOT NULL,
  document_category varchar(50) NOT NULL,
  is_active tinyint(1) NOT NULL DEFAULT 1,
  created_at timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE workflow_templates
  ADD COLUMN IF NOT EXISTS name varchar(100) NOT NULL AFTER id,
  ADD COLUMN IF NOT EXISTS document_category varchar(50) NOT NULL AFTER name,
  ADD COLUMN IF NOT EXISTS is_active tinyint(1) NOT NULL DEFAULT 1 AFTER document_category,
  ADD COLUMN IF NOT EXISTS created_at timestamp NOT NULL DEFAULT current_timestamp() AFTER is_active;

-- ----- workflow_steps -----
CREATE TABLE IF NOT EXISTS workflow_steps (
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
ALTER TABLE workflow_steps
  ADD COLUMN IF NOT EXISTS template_id int(10) unsigned NOT NULL AFTER id,
  ADD COLUMN IF NOT EXISTS step_order tinyint(3) unsigned NOT NULL AFTER template_id,
  ADD COLUMN IF NOT EXISTS name varchar(100) NOT NULL AFTER step_order,
  ADD COLUMN IF NOT EXISTS approver_role_id int(10) unsigned DEFAULT NULL AFTER name,
  ADD COLUMN IF NOT EXISTS approver_user_id int(10) unsigned DEFAULT NULL AFTER approver_role_id,
  ADD COLUMN IF NOT EXISTS due_days tinyint(3) unsigned NOT NULL DEFAULT 3 AFTER approver_user_id;
ALTER TABLE workflow_steps
  ADD UNIQUE KEY IF NOT EXISTS uq_template_step (template_id, step_order),
  ADD KEY IF NOT EXISTS fk_ws_role (approver_role_id),
  ADD KEY IF NOT EXISTS fk_ws_user (approver_user_id);

-- ----- workflow_instances -----
CREATE TABLE IF NOT EXISTS workflow_instances (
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
ALTER TABLE workflow_instances
  ADD COLUMN IF NOT EXISTS document_id int(10) unsigned NOT NULL AFTER id,
  ADD COLUMN IF NOT EXISTS version_id int(10) unsigned DEFAULT NULL AFTER document_id,
  ADD COLUMN IF NOT EXISTS template_id int(10) unsigned NOT NULL AFTER version_id,
  ADD COLUMN IF NOT EXISTS current_step tinyint(3) unsigned NOT NULL DEFAULT 1 AFTER template_id,
  ADD COLUMN IF NOT EXISTS status enum('in_progress','approved','rejected','changes_requested','cancelled') NOT NULL DEFAULT 'in_progress' AFTER current_step,
  ADD COLUMN IF NOT EXISTS started_by int(10) unsigned DEFAULT NULL AFTER status,
  ADD COLUMN IF NOT EXISTS started_at timestamp NOT NULL DEFAULT current_timestamp() AFTER started_by,
  ADD COLUMN IF NOT EXISTS finished_at datetime DEFAULT NULL AFTER started_at;
ALTER TABLE workflow_instances
  ADD KEY IF NOT EXISTS fk_wi_doc (document_id),
  ADD KEY IF NOT EXISTS fk_wi_ver (version_id),
  ADD KEY IF NOT EXISTS fk_wi_tpl (template_id),
  ADD KEY IF NOT EXISTS fk_wi_user (started_by);

-- ----- approvals -----
CREATE TABLE IF NOT EXISTS approvals (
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
ALTER TABLE approvals
  ADD COLUMN IF NOT EXISTS instance_id int(10) unsigned NOT NULL AFTER id,
  ADD COLUMN IF NOT EXISTS step_id int(10) unsigned NOT NULL AFTER instance_id,
  ADD COLUMN IF NOT EXISTS user_id int(10) unsigned DEFAULT NULL AFTER step_id,
  ADD COLUMN IF NOT EXISTS decision enum('pending','approved','rejected','changes_requested') NOT NULL DEFAULT 'pending' AFTER user_id,
  ADD COLUMN IF NOT EXISTS comment text DEFAULT NULL AFTER decision,
  ADD COLUMN IF NOT EXISTS due_at datetime DEFAULT NULL AFTER comment,
  ADD COLUMN IF NOT EXISTS decided_at datetime DEFAULT NULL AFTER due_at;
ALTER TABLE approvals
  ADD KEY IF NOT EXISTS fk_ap_inst (instance_id),
  ADD KEY IF NOT EXISTS fk_ap_step (step_id),
  ADD KEY IF NOT EXISTS fk_ap_user (user_id);

-- ----- notifications -----
CREATE TABLE IF NOT EXISTS notifications (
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
ALTER TABLE notifications
  ADD COLUMN IF NOT EXISTS user_id int(10) unsigned NOT NULL AFTER id,
  ADD COLUMN IF NOT EXISTS document_id int(10) unsigned DEFAULT NULL AFTER user_id,
  ADD COLUMN IF NOT EXISTS type varchar(50) NOT NULL AFTER document_id,
  ADD COLUMN IF NOT EXISTS message varchar(255) NOT NULL AFTER type,
  ADD COLUMN IF NOT EXISTS is_read tinyint(1) NOT NULL DEFAULT 0 AFTER message,
  ADD COLUMN IF NOT EXISTS emailed tinyint(1) NOT NULL DEFAULT 0 AFTER is_read,
  ADD COLUMN IF NOT EXISTS created_at timestamp NOT NULL DEFAULT current_timestamp() AFTER emailed;
ALTER TABLE notifications
  ADD KEY IF NOT EXISTS idx_notif_user (user_id, is_read),
  ADD KEY IF NOT EXISTS fk_nt_doc (document_id);

-- ----- audit_logs -----
CREATE TABLE IF NOT EXISTS audit_logs (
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
ALTER TABLE audit_logs
  ADD COLUMN IF NOT EXISTS user_id int(10) unsigned DEFAULT NULL AFTER id,
  ADD COLUMN IF NOT EXISTS document_id int(10) unsigned DEFAULT NULL AFTER user_id,
  ADD COLUMN IF NOT EXISTS action varchar(50) NOT NULL AFTER document_id,
  ADD COLUMN IF NOT EXISTS ip_address varchar(45) DEFAULT NULL AFTER action,
  ADD COLUMN IF NOT EXISTS user_agent varchar(255) DEFAULT NULL AFTER ip_address,
  ADD COLUMN IF NOT EXISTS details_json text DEFAULT NULL AFTER user_agent,
  ADD COLUMN IF NOT EXISTS created_at timestamp NOT NULL DEFAULT current_timestamp() AFTER details_json;
ALTER TABLE audit_logs
  ADD KEY IF NOT EXISTS idx_audit_doc (document_id),
  ADD KEY IF NOT EXISTS idx_audit_user (user_id),
  ADD KEY IF NOT EXISTS idx_audit_action (action, created_at);

-- ----- sus_responses (kuesioner SUS) -----
CREATE TABLE IF NOT EXISTS sus_responses (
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

-- ---------------------------------------------------------------------
-- 2) Index pencarian full-text
-- ---------------------------------------------------------------------

-- Isi file dokumen
ALTER TABLE document_versions ADD FULLTEXT KEY IF NOT EXISTS ft_versions_content (content_text);

-- Index dokumen harus mencakup (title, doc_number, description).
-- Versi lama hanya (title, description): dibuat ulang HANYA jika doc_number belum ada.
SET @ft_ok := (SELECT COUNT(*) FROM information_schema.STATISTICS
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'documents'
                 AND INDEX_NAME = 'ft_documents' AND COLUMN_NAME = 'doc_number');
SET @sql := IF(@ft_ok > 0, 'DO 0', 'ALTER TABLE documents DROP INDEX IF EXISTS ft_documents');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql := IF(@ft_ok > 0, 'DO 0', 'ALTER TABLE documents ADD FULLTEXT KEY ft_documents (title, doc_number, description)');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---------------------------------------------------------------------
-- 3) Role dan permission (hanya menambah yang belum ada)
--    Pengaturan permission Manager/Staff/Viewer yang sudah Anda ubah
--    TIDAK disentuh; hanya role Admin yang dipastikan punya semua permission.
-- ---------------------------------------------------------------------

INSERT IGNORE INTO roles (name, description) VALUES
  ('Admin', 'Full access, manages users, roles and workflows'),
  ('Manager', 'Approves documents and manages own department'),
  ('Staff', 'Uploads and edits own documents'),
  ('Viewer', 'Read-only access');

INSERT IGNORE INTO permissions (name) VALUES
  ('document.view'), ('document.view_all'), ('document.upload'), ('document.edit'),
  ('document.delete'), ('document.approve'), ('document.share'),
  ('user.manage'), ('workflow.manage'), ('audit.view');

INSERT IGNORE INTO permission_role (permission_id, role_id)
  SELECT p.id, r.id FROM permissions p CROSS JOIN roles r WHERE r.name = 'Admin';

SET FOREIGN_KEY_CHECKS = 1;
