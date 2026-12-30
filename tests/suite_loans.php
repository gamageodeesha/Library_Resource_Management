<?php
// =====================================================
// Suite 5: loans and returns (model Loan)
// =====================================================
Tester::suite('5. Loans and returns (Loan model)');
$ln = new Loan($pdo);

Tester::run('E01', 'processReturn()', function () use ($pdo, $ln) {
    reset_data($pdo);
    $loan = add_loan($pdo, 1, 1, 10);
    $r = $ln->processReturn($loan, date('Y-m-d'), 2);
    Tester::check('E01', 'A return is recorded: the loan becomes returned', [0, 'returned'],
        [count($r['errors']), db_value($pdo, 'SELECT status FROM loans WHERE loan_id = ?', [$loan])]);
    Tester::check('E02', 'After a return the resource is available again', 'available', db_value($pdo, 'SELECT status FROM resources WHERE resource_id = 1'));
    $again = $ln->processReturn($loan, date('Y-m-d'), 2);
    Tester::contains('E03', 'The same loan cannot be returned twice', 'No active loan', implode(' ', $again['errors']));
    Tester::check('E04', 'The borrower is notified about the return', 1, (int)db_value($pdo, 'SELECT COUNT(*) FROM notifications WHERE user_id = 4'));
});

Tester::run('E05', 'return date before loan date', function () use ($pdo, $ln) {
    reset_data($pdo);
    $loan = add_loan($pdo, 1, 1, 10);                           // loan date is 4 days ago
    $r = $ln->processReturn($loan, date('Y-m-d', strtotime('-10 days')), 2);
    Tester::contains('E05', 'A return date before the loan date is refused', 'cannot be before the loan date', implode(' ', $r['errors']));
});

Tester::run('E06', 'return closes renewal', function () use ($pdo, $ln) {
    reset_data($pdo);
    $loan = add_loan($pdo, 1, 1, 10);
    $pdo->exec("INSERT INTO renewal_requests (loan_id, borrower_id, previous_due_date, requested_due_date, status)
                VALUES ($loan, 1, CURDATE(), CURDATE() + INTERVAL 3 DAY, 'pending')");
    $ln->processReturn($loan, date('Y-m-d'), 2);
    Tester::check('E06', 'A waiting renewal request is closed when the item is returned', 'rejected',
        db_value($pdo, 'SELECT status FROM renewal_requests WHERE loan_id = ?', [$loan]));
});

Tester::run('E07', 'counting', function () use ($pdo, $ln) {
    reset_data($pdo);
    add_loan($pdo, 1, 1, -3);                                   // overdue by 3 days
    add_loan($pdo, 2, 2, 3);                                    // due in 3 days
    add_loan($pdo, 1, 3, 10);                                   // active
    add_loan($pdo, 1, 4, 10, 'returned');                       // returned
    Tester::check('E07', 'countOverdue() counts only the loan that is past its due date', 1, $ln->countOverdue());
    Tester::check('E08', 'countActiveForBorrower() ignores returned loans', 2, $ln->countActiveForBorrower(1));
    $overdue = $pdo->query('SELECT loan_id FROM loans WHERE due_date < CURDATE()')->fetchColumn();
    Tester::check('E09', 'A loan 3 days past due shows days_overdue = 3 in the view', 3, (int)$ln->find($overdue)['days_overdue']);
});
