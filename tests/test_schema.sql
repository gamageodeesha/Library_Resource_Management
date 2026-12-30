-- Structure of the TEST database (lendwise_test).
-- run_tests.php runs this file before every test run, so each run starts clean.
-- It never touches the real "lendwise" database.

DROP VIEW IF EXISTS vw_loans;
DROP TABLE IF EXISTS loan_requests;
DROP TABLE IF EXISTS renewal_requests;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS loans;
DROP TABLE IF EXISTS resources;
DROP TABLE IF EXISTS categories;
DROP TABLE IF EXISTS borrowers;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS settings;

CREATE TABLE users (
  user_id INT AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(120), email VARCHAR(190) UNIQUE, password_hash VARCHAR(255),
  role ENUM('admin','staff','borrower'), status ENUM('active','inactive') DEFAULT 'active',
  must_change_password TINYINT DEFAULT 0, last_login_at DATETIME NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE borrowers (
  borrower_id INT AUTO_INCREMENT PRIMARY KEY, borrower_code VARCHAR(10), user_id INT NULL,
  first_name VARCHAR(60), last_name VARCHAR(60), email VARCHAR(190),
  phone VARCHAR(30) NULL, address VARCHAR(255) NULL,
  membership_status ENUM('active','inactive') DEFAULT 'active', staff_notes TEXT NULL
);

CREATE TABLE categories (category_id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(80));

CREATE TABLE resources (
  resource_id INT AUTO_INCREMENT PRIMARY KEY, resource_code VARCHAR(10), title VARCHAR(255),
  author VARCHAR(255), isbn VARCHAR(20) NULL, category_id INT, location VARCHAR(30),
  description TEXT NULL, internal_notes TEXT NULL,
  status ENUM('available','on_loan') DEFAULT 'available'
);

CREATE TABLE loans (
  loan_id INT AUTO_INCREMENT PRIMARY KEY, borrower_id INT, resource_id INT,
  loan_date DATE, original_due_date DATE, due_date DATE, return_date DATE NULL,
  status ENUM('active','returned') DEFAULT 'active', renewal_count INT DEFAULT 0,
  registered_by INT NULL, returned_to INT NULL
);

CREATE TABLE renewal_requests (
  renewal_id INT AUTO_INCREMENT PRIMARY KEY, loan_id INT, borrower_id INT,
  previous_due_date DATE, requested_due_date DATE, reason VARCHAR(500) NULL,
  status ENUM('pending','approved','rejected') DEFAULT 'pending',
  submitted_at DATETIME DEFAULT CURRENT_TIMESTAMP, decided_by INT NULL,
  decided_at DATETIME NULL, decision_note VARCHAR(500) NULL
);

CREATE TABLE loan_requests (
  request_id INT AUTO_INCREMENT PRIMARY KEY, borrower_id INT NOT NULL, resource_id INT NOT NULL,
  status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, decided_by INT NULL,
  decided_at DATETIME NULL, decision_note VARCHAR(500) NULL, loan_id INT NULL
);

CREATE TABLE notifications (
  notification_id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, type VARCHAR(30),
  title VARCHAR(160), message VARCHAR(500), loan_id INT NULL, renewal_id INT NULL,
  is_read TINYINT DEFAULT 0, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, read_at DATETIME NULL
);

CREATE TABLE settings (setting_key VARCHAR(60) PRIMARY KEY, setting_value VARCHAR(100));

CREATE VIEW vw_loans AS
SELECT l.loan_id, CONCAT('LN', LPAD(l.loan_id, 4, '0')) AS loan_code, l.borrower_id,
       CONCAT(b.first_name, ' ', b.last_name) AS borrower_name, b.borrower_code,
       b.email AS borrower_email, l.resource_id, r.resource_code, r.title, r.author, r.location,
       l.loan_date, l.original_due_date, l.due_date, l.return_date, l.status, l.renewal_count,
       CASE WHEN l.status = 'returned' THEN 'returned'
            WHEN l.due_date < CURDATE() THEN 'overdue' ELSE 'active' END AS display_status,
       CASE WHEN l.status = 'returned' THEN GREATEST(DATEDIFF(l.return_date, l.due_date), 0)
            WHEN l.due_date < CURDATE() THEN DATEDIFF(CURDATE(), l.due_date) ELSE 0 END AS days_overdue
FROM loans l
JOIN borrowers b ON b.borrower_id = l.borrower_id
JOIN resources r ON r.resource_id = l.resource_id;
