<?php
// =====================================================
// Suite 3: loan requests (model LoanRequest)
// The limit is 3 active loans per borrower, a loan lasts 14 days.
// =====================================================
Tester::suite('3. Loan requests (LoanRequest model)');
$lr = new LoanRequest($pdo);
$MAX = 3; $PERIOD = 14;

Tester::run('C01', 'submit() ok', function () use ($pdo, $lr, $MAX) {
    reset_data($pdo);
    $r = $lr->submit(1, 4, 1, $MAX);
    Tester::check('C01', 'A borrower can request an available resource', [0, 'pending'],
        [count($r['errors']), db_value($pdo, 'SELECT status FROM loan_requests WHERE request_id = ?', [$r['id']])]);
    $again = $lr->submit(1, 4, 1, $MAX);
    Tester::contains('C02', 'The same resource cannot be requested twice', 'already sent a loan request', implode(' ', $again['errors']));
});

Tester::run('C03', 'submit() refused', function () use ($pdo, $lr, $MAX) {
    reset_data($pdo);
    add_loan($pdo, 2, 2, 10);                                   // resource 2 is on loan to borrower 2
    $r = $lr->submit(1, 4, 2, $MAX);
    Tester::contains('C03', 'A resource that is on loan cannot be requested', 'not available', implode(' ', $r['errors']));
    $r = $lr->submit(3, 6, 1, $MAX);                            // borrower 3 has an inactive membership
    Tester::contains('C04', 'A borrower with an inactive membership cannot request', 'membership is not active', implode(' ', $r['errors']));
});

Tester::run('C05', 'limit of 3', function () use ($pdo, $lr, $MAX) {
    reset_data($pdo);
    add_loan($pdo, 1, 2, 10); add_loan($pdo, 1, 3, 10);         // 2 active loans
    add_loan_request($pdo, 1, 4);                               // + 1 waiting request = 3 places used
    $r = $lr->submit(1, 4, 1, $MAX);
    Tester::contains('C05', 'Limit: 2 active loans + 1 pending request blocks a new request', 'at most 3', implode(' ', $r['errors']));

    reset_data($pdo);
    add_loan($pdo, 1, 2, 10); add_loan($pdo, 1, 3, 10); add_loan($pdo, 1, 4, 10);   // 3 active loans
    $r = $lr->submit(1, 4, 1, $MAX);
    Tester::contains('C06', 'Limit: 3 active loans block a new request', 'at most 3', implode(' ', $r['errors']));

    reset_data($pdo);
    add_loan($pdo, 1, 2, 10); add_loan($pdo, 1, 3, 10);         // only 2 places used
    $r = $lr->submit(1, 4, 1, $MAX);
    Tester::check('C07', 'Below the limit (2 active loans) a request is accepted', 0, count($r['errors']));
});

Tester::run('C08', 'notifications on submit', function () use ($pdo, $lr, $MAX) {
    reset_data($pdo);
    $lr->submit(1, 4, 1, $MAX);
    Tester::check('C08', 'Both staff members are notified of a new request', 2,
        (int)db_value($pdo, "SELECT COUNT(*) FROM notifications WHERE type = 'request_received' AND user_id IN (2, 3)"));
});

Tester::run('C09', 'decide() approve', function () use ($pdo, $lr, $MAX, $PERIOD) {
    reset_data($pdo);
    $id = $lr->submit(1, 4, 1, $MAX)['id'];
    $r  = $lr->decide($id, 'approve', '', 2, $MAX, $PERIOD);
    Tester::check('C09', 'Approve creates an active loan due in 14 days', date('Y-m-d', strtotime('+14 days')),
        db_value($pdo, "SELECT due_date FROM loans WHERE borrower_id = 1 AND resource_id = 1 AND status = 'active'"));
    Tester::check('C10', 'Approve marks the resource as on loan', 'on_loan', db_value($pdo, 'SELECT status FROM resources WHERE resource_id = 1'));
    Tester::check('C11', 'Approve marks the request approved and stores the loan number', 'approved, loan stored',
        (db_value($pdo, 'SELECT status FROM loan_requests WHERE request_id = ?', [$id]) === 'approved'
         && db_value($pdo, 'SELECT loan_id FROM loan_requests WHERE request_id = ?', [$id]) !== null) ? 'approved, loan stored' : 'wrong');
    $again = $lr->decide($id, 'approve', '', 2, $MAX, $PERIOD);
    Tester::contains('C16', 'A request that was already decided cannot be decided again', 'already been decided', implode(' ', $again['errors']));
});

Tester::run('C12', 'auto-reject', function () use ($pdo, $lr, $MAX, $PERIOD) {
    reset_data($pdo);
    $first  = $lr->submit(1, 4, 1, $MAX)['id'];
    $second = $lr->submit(2, 5, 1, $MAX)['id'];                 // another borrower wants the same resource
    $lr->decide($first, 'approve', '', 2, $MAX, $PERIOD);
    Tester::check('C12', 'Approving one request rejects the other pending request for the same resource', 'rejected',
        db_value($pdo, 'SELECT status FROM loan_requests WHERE request_id = ?', [$second]));
});

Tester::run('C13', 'decide() reject', function () use ($pdo, $lr, $MAX, $PERIOD) {
    reset_data($pdo);
    $id = $lr->submit(1, 4, 1, $MAX)['id'];
    $lr->decide($id, 'reject', 'Damaged copy', 2, $MAX, $PERIOD);
    Tester::check('C13', 'Reject creates no loan and the resource stays available', [0, 'available', 'rejected'],
        [(int)db_value($pdo, 'SELECT COUNT(*) FROM loans'),
         db_value($pdo, 'SELECT status FROM resources WHERE resource_id = 1'),
         db_value($pdo, 'SELECT status FROM loan_requests WHERE request_id = ?', [$id])]);
});

Tester::run('C14', 'decide() blocked', function () use ($pdo, $lr, $MAX, $PERIOD) {
    reset_data($pdo);
    add_loan($pdo, 1, 2, 10); add_loan($pdo, 1, 3, 10); add_loan($pdo, 1, 4, 10);   // borrower 1 already has 3 loans
    $id = add_loan_request($pdo, 1, 1);
    $r  = $lr->decide($id, 'approve', '', 2, $MAX, $PERIOD);
    Tester::contains('C14', 'Approve is refused when the borrower already has 3 active loans', 'already has 3 active loans', implode(' ', $r['errors']));

    reset_data($pdo);
    $id = add_loan_request($pdo, 1, 1);
    add_loan($pdo, 2, 1, 10);                                   // someone else got resource 1 first
    $r  = $lr->decide($id, 'approve', '', 2, $MAX, $PERIOD);
    Tester::contains('C15', 'Approve is refused when the resource is no longer available', 'no longer available', implode(' ', $r['errors']));
});
