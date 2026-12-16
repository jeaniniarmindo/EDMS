-- database/migrations/2026_12_sus.sql
-- Kuesioner System Usability Scale (SUS) di dalam EDMS.
-- Jalankan SEKALI di phpMyAdmin: pilih database "edms" > tab SQL > tempel semua > Go.
-- Aman dijalankan ulang (CREATE TABLE IF NOT EXISTS). Tidak mengubah tabel lain.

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
