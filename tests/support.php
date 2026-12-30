<?php
// =====================================================
// Helpers that prepare test data in the TEST database.
// =====================================================

// Empties every table and inserts the same starting data before each group of tests.
//
//   users:      1 admin, 2 staff, 3 staff, 4 borrower, 5 borrower, 6 borrower
//   borrowers:  1 (B001, active), 2 (B002, active), 3 (B003, INACTIVE)
//   resources:  R001 .. R006, all available
function reset_data($pdo)
{
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach (['loan_requests', 'renewal_requests', 'notifications', 'loans', 'resources',
              'categories', 'borrowers', 'users', 'settings'] as $table) {
        $pdo->exec('TRUNCATE TABLE ' . $table);
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

    $hash = password_hash('Password@123', PASSWORD_DEFAULT);
    $pdo->prepare("INSERT INTO users (full_name, email, password_hash, role) VALUES
        ('Admin One',  'admin@test.org',  ?, 'admin'),
        ('Staff One',  'staff1@test.org', ?, 'staff'),
        ('Staff Two',  'staff2@test.org', ?, 'staff'),
        ('Alex Morgan','b1@test.org',     ?, 'borrower'),
        ('Sam Lee',    'b2@test.org',     ?, 'borrower'),
        ('Kim Fox',    'b3@test.org',     ?, 'borrower')")->execute([$hash, $hash, $hash, $hash, $hash, $hash]);

    $pdo->exec("INSERT INTO borrowers (borrower_code, user_id, first_name, last_name, email, membership_status) VALUES
        ('B001', 4, 'Alex', 'Morgan', 'b1@test.org', 'active'),
        ('B002', 5, 'Sam',  'Lee',    'b2@test.org', 'active'),
        ('B003', 6, 'Kim',  'Fox',    'b3@test.org', 'inactive')");

    $pdo->exec("INSERT INTO categories (name) VALUES ('Fiction'), ('Science')");

    $pdo->exec("INSERT INTO resources (resource_code, title, author, isbn, category_id, location) VALUES
        ('R001', 'Dune',          'Frank Herbert', '9780441013593', 1, 'A1'),
        ('R002', 'Atomic Habits', 'James Clear',   '9780735211292', 2, 'A2'),
        ('R003', 'Clean Code',    'Robert Martin', '9780132350884', 2, 'B1'),
        ('R004', 'Cosmos',        'Carl Sagan',    NULL,            2, 'B2'),
        ('R005', 'Emma',          'Jane Austen',   NULL,            1, 'C1'),
        ('R006', 'Ulysses',       'James Joyce',   NULL,            1, 'C2')");

    $pdo->exec("INSERT INTO settings VALUES ('loan_period_days', '14')");
}

// Adds a loan. $due_offset is in days from today (negative = already overdue).
// An ACTIVE loan also marks the resource as on loan, as the real system does.
function add_loan($pdo, $borrower_id, $resource_id, $due_offset = 10, $status = 'active', $renewal_count = 0)
{
    $loan_date = date('Y-m-d', strtotime('-4 days'));
    $due       = date('Y-m-d', strtotime(($due_offset >= 0 ? '+' : '') . $due_offset . ' days'));
    $return    = ($status === 'returned') ? date('Y-m-d', strtotime('-1 day')) : null;

    $pdo->prepare("INSERT INTO loans (borrower_id, resource_id, loan_date, original_due_date, due_date, return_date, status, renewal_count)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?)")
        ->execute([$borrower_id, $resource_id, $loan_date, $due, $due, $return, $status, $renewal_count]);
    $loan_id = (int)$pdo->lastInsertId();

    if ($status === 'active') {
        $pdo->prepare("UPDATE resources SET status = 'on_loan' WHERE resource_id = ?")->execute([$resource_id]);
    }
    return $loan_id;
}

function add_loan_request($pdo, $borrower_id, $resource_id, $status = 'pending')
{
    $pdo->prepare("INSERT INTO loan_requests (borrower_id, resource_id, status) VALUES (?, ?, ?)")
        ->execute([$borrower_id, $resource_id, $status]);
    return (int)$pdo->lastInsertId();
}

// A quick way to read one value, for example: db_value($pdo, 'SELECT status FROM loans WHERE loan_id = ?', [1])
function db_value($pdo, $sql, $params = [])
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchColumn();
}
