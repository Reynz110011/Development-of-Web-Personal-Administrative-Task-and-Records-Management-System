-- STEP 1: tables needed by the login (more masterfiles are added later)
CREATE DATABASE IF NOT EXISTS malasakit_patrms
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE malasakit_patrms;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS documentary_submissions, administrative_tasks, me_findings, record_workflow_actions, record_routing_history, administrative_records, assistance_requests, audit_logs, mf_users, mf_offices, mf_roles, mf_document_types, mf_facilities, mf_statuses, mf_priorities, mf_report_types, mf_archive_locations;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE mf_roles (
  role_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  role_name    VARCHAR(60)  NOT NULL,
  description  VARCHAR(255) NULL,
  is_active    TINYINT(1)   NOT NULL DEFAULT 1,
  created_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (role_id),
  UNIQUE KEY uq_role_name (role_name)
) ENGINE=InnoDB;

CREATE TABLE mf_offices (
  office_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  office_code  VARCHAR(20)  NOT NULL,
  office_name  VARCHAR(150) NOT NULL,
  office_type  ENUM('Internal','External') NOT NULL DEFAULT 'Internal',
  is_active    TINYINT(1)   NOT NULL DEFAULT 1,
  created_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (office_id),
  UNIQUE KEY uq_office_code (office_code),
  UNIQUE KEY uq_office_name (office_name)
) ENGINE=InnoDB;

CREATE TABLE mf_document_types (
  document_type_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(100) NOT NULL,
  description VARCHAR(255) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (document_type_id),
  UNIQUE KEY uq_document_type_name (name)
) ENGINE=InnoDB;

CREATE TABLE mf_facilities (
  facility_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  facility_code VARCHAR(30) NOT NULL,
  facility_name VARCHAR(150) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (facility_id),
  UNIQUE KEY uq_facility_code (facility_code),
  UNIQUE KEY uq_facility_name (facility_name)
) ENGINE=InnoDB;

CREATE TABLE mf_statuses (
  status_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(60) NOT NULL,
  description VARCHAR(255) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (status_id),
  UNIQUE KEY uq_status_name (name)
) ENGINE=InnoDB;

CREATE TABLE mf_priorities (
  priority_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(60) NOT NULL,
  description VARCHAR(255) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (priority_id),
  UNIQUE KEY uq_priority_name (name)
) ENGINE=InnoDB;

CREATE TABLE mf_report_types (
  report_type_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(100) NOT NULL,
  reporting_period ENUM('Monthly','Quarterly','Annual','As Needed') NOT NULL DEFAULT 'As Needed',
  description VARCHAR(255) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (report_type_id),
  UNIQUE KEY uq_report_type_name (name)
) ENGINE=InnoDB;

CREATE TABLE mf_archive_locations (
  archive_location_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(150) NOT NULL,
  description VARCHAR(255) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (archive_location_id),
  UNIQUE KEY uq_archive_location_name (name)
) ENGINE=InnoDB;

CREATE TABLE mf_users (
  user_id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  full_name       VARCHAR(150) NOT NULL,
  position_title  VARCHAR(120) NULL,
  username        VARCHAR(50)  NOT NULL,
  email           VARCHAR(150) NULL,
  password_hash   VARCHAR(255) NOT NULL,
  role_id         INT UNSIGNED NOT NULL,
  office_id       INT UNSIGNED NULL,
  is_active       TINYINT(1)   NOT NULL DEFAULT 1,
  last_login_at   DATETIME     NULL,
  created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id),
  UNIQUE KEY uq_username (username),
  CONSTRAINT fk_user_role   FOREIGN KEY (role_id)   REFERENCES mf_roles (role_id),
  CONSTRAINT fk_user_office FOREIGN KEY (office_id) REFERENCES mf_offices (office_id)
) ENGINE=InnoDB;

-- Records logins, failed logins and (later) every masterfile change.
CREATE TABLE audit_logs (
  log_id      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id     INT UNSIGNED NULL,
  action      VARCHAR(30)  NOT NULL,
  table_name  VARCHAR(60)  NULL,
  record_id   INT UNSIGNED NULL,
  details     TEXT         NULL,
  ip_address  VARCHAR(45)  NULL,
  created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (log_id),
  KEY idx_audit_user (user_id),
  KEY idx_audit_table (table_name, record_id),
  KEY idx_audit_action_time (action, created_at)
) ENGINE=InnoDB;

CREATE TABLE assistance_requests (
  request_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference_no   VARCHAR(50)  NOT NULL,
  requester_name VARCHAR(150) NOT NULL,
  assistance_type VARCHAR(100) NOT NULL,
  date_received  DATE         NOT NULL,
  status         ENUM('Pending','Ongoing','Completed','Cancelled') NOT NULL DEFAULT 'Pending',
  notes          VARCHAR(1000) NULL,
  created_by     INT UNSIGNED NOT NULL,
  updated_by     INT UNSIGNED NULL,
  created_at     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (request_id),
  UNIQUE KEY uq_assistance_reference (reference_no),
  KEY idx_assistance_status (status),
  KEY idx_assistance_date (date_received),
  CONSTRAINT fk_assistance_created_by FOREIGN KEY (created_by) REFERENCES mf_users (user_id),
  CONSTRAINT fk_assistance_updated_by FOREIGN KEY (updated_by) REFERENCES mf_users (user_id)
) ENGINE=InnoDB;

CREATE TABLE administrative_records (
  record_id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  document_title  VARCHAR(255) NOT NULL,
  document_type   VARCHAR(100) NOT NULL,
  reference_no    VARCHAR(100) NOT NULL,
  date_received   DATE NOT NULL,
  originating_office VARCHAR(150) NULL,
  assigned_personnel VARCHAR(150) NULL,
  subject         VARCHAR(255) NULL,
  actions_taken   VARCHAR(1000) NULL,
  document_status VARCHAR(100) NOT NULL DEFAULT 'Received',
  approval_status ENUM('Pending','Reviewed','Approved','Rejected','Not Required') NOT NULL DEFAULT 'Pending',
  archive_location VARCHAR(255) NULL,
  is_archived     TINYINT(1) NOT NULL DEFAULT 0,
  created_by      INT UNSIGNED NOT NULL,
  updated_by      INT UNSIGNED NULL,
  created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (record_id),
  UNIQUE KEY uq_administrative_record_reference (reference_no),
  KEY idx_administrative_record_status (document_status),
  KEY idx_administrative_record_archived (is_archived),
  KEY idx_administrative_record_date (date_received),
  CONSTRAINT fk_record_created_by FOREIGN KEY (created_by) REFERENCES mf_users (user_id),
  CONSTRAINT fk_record_updated_by FOREIGN KEY (updated_by) REFERENCES mf_users (user_id)
) ENGINE=InnoDB;

CREATE TABLE record_routing_history (
  routing_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  record_id    INT UNSIGNED NOT NULL,
  routed_to    VARCHAR(150) NOT NULL,
  action_taken VARCHAR(255) NULL,
  remarks      VARCHAR(1000) NULL,
  routed_by    INT UNSIGNED NOT NULL,
  routed_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (routing_id),
  KEY idx_record_routing (record_id, routed_at),
  CONSTRAINT fk_record_routing_record FOREIGN KEY (record_id) REFERENCES administrative_records(record_id) ON DELETE CASCADE,
  CONSTRAINT fk_record_routing_user FOREIGN KEY (routed_by) REFERENCES mf_users(user_id)
) ENGINE=InnoDB;

CREATE TABLE record_workflow_actions (
  action_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  record_id     INT UNSIGNED NOT NULL,
  action_type   ENUM('Reviewed','Approved','Rejected','Released') NOT NULL,
  comments      VARCHAR(2000) NULL,
  initials      VARCHAR(30) NULL,
  action_by     INT UNSIGNED NOT NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (action_id),
  KEY idx_workflow_record (record_id, created_at),
  CONSTRAINT fk_workflow_record FOREIGN KEY (record_id) REFERENCES administrative_records(record_id) ON DELETE CASCADE,
  CONSTRAINT fk_workflow_user FOREIGN KEY (action_by) REFERENCES mf_users(user_id)
) ENGINE=InnoDB;

CREATE TABLE me_findings (
  finding_id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  finding_title    VARCHAR(255) NOT NULL,
  facility_name    VARCHAR(255) NULL,
  finding_type     VARCHAR(100) NOT NULL,
  description      VARCHAR(2000) NOT NULL,
  corrective_action VARCHAR(2000) NULL,
  responsible_person VARCHAR(150) NULL,
  finding_status   ENUM('Open','In Progress','Resolved','Overdue','Closed') NOT NULL DEFAULT 'Open',
  priority         ENUM('Low','Medium','High','Critical') NOT NULL DEFAULT 'Medium',
  date_identified  DATE NOT NULL,
  due_date         DATE NULL,
  date_resolved    DATE NULL,
  created_by       INT UNSIGNED NOT NULL,
  updated_by       INT UNSIGNED NULL,
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (finding_id),
  UNIQUE KEY uq_me_finding_title_date (finding_title, date_identified),
  KEY idx_me_finding_status (finding_status),
  KEY idx_me_finding_due (due_date),
  CONSTRAINT fk_me_created_by FOREIGN KEY (created_by) REFERENCES mf_users (user_id),
  CONSTRAINT fk_me_updated_by FOREIGN KEY (updated_by) REFERENCES mf_users (user_id)
) ENGINE=InnoDB;

CREATE TABLE administrative_tasks (
  task_id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  task_title     VARCHAR(255) NOT NULL,
  description    VARCHAR(2000) NULL,
  assigned_to    INT UNSIGNED NULL,
  priority       ENUM('Low','Medium','High','Critical') NOT NULL DEFAULT 'Medium',
  task_status    ENUM('Pending','In Progress','Completed','Overdue','Cancelled') NOT NULL DEFAULT 'Pending',
  due_date       DATE NULL,
  date_completed DATE NULL,
  created_by     INT UNSIGNED NOT NULL,
  updated_by     INT UNSIGNED NULL,
  created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (task_id),
  KEY idx_task_status (task_status),
  KEY idx_task_assigned_due (assigned_to, due_date),
  CONSTRAINT fk_task_assigned FOREIGN KEY (assigned_to) REFERENCES mf_users (user_id),
  CONSTRAINT fk_task_created_by FOREIGN KEY (created_by) REFERENCES mf_users (user_id),
  CONSTRAINT fk_task_updated_by FOREIGN KEY (updated_by) REFERENCES mf_users (user_id)
) ENGINE=InnoDB;

CREATE TABLE documentary_submissions (
  submission_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  report_name     VARCHAR(255) NOT NULL,
  report_category VARCHAR(100) NOT NULL,
  reporting_period ENUM('Monthly','Quarterly','Annual','As Needed') NOT NULL DEFAULT 'Monthly',
  due_date        DATE NOT NULL,
  submission_status ENUM('Upcoming','Due','Submitted','Late','Cancelled') NOT NULL DEFAULT 'Upcoming',
  submitted_date  DATE NULL,
  reference_no    VARCHAR(100) NULL,
  remarks         VARCHAR(1000) NULL,
  created_by      INT UNSIGNED NOT NULL,
  updated_by      INT UNSIGNED NULL,
  created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (submission_id),
  UNIQUE KEY uq_submission_name_due (report_name, due_date),
  KEY idx_submission_due_status (due_date, submission_status),
  CONSTRAINT fk_submission_created_by FOREIGN KEY (created_by) REFERENCES mf_users (user_id),
  CONSTRAINT fk_submission_updated_by FOREIGN KEY (updated_by) REFERENCES mf_users (user_id)
) ENGINE=InnoDB;