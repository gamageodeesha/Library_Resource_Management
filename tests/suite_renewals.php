<?php
// =====================================================
// Suite 4: renewal requests (model Renewal)
// Rules: 1 renewal per loan, at most 7 extra days.
// =====================================================
Tester::suite('4. Renewal requests (Renewal model)');
$rn = new Renewal($pdo);
$MAX_RENEWALS = 1; $MAX_DAYS = 7;

// Creates one active loan for borrower 1 that is due in 10 days and returns [loan_id, due_date]
$new_loan = function ($renewal_count = 0) use ($pdo) {
    reset_data($pdo);
    $loan_id = add_loan($pdo, 1, 1, 10, 'active', $renewal_count);
    return [$loan_id, date('Y-m-d', strtotime('+10 days'))];
};

Tester::run('D01', 'submit() +7 days', function () use ($rn, $new_loan, $MAX_RENEWALS, $MAX_DAYS) {
    list($loan, $due) = $new_loan();
    $r = $rn->submit($loan, 1, 4, date('Y-m-d', strtotime($due . ' +7 days')), 'Exam', $MAX_RENEWALS, $MAX_DAYS);
    Tester::check('D01', 'A renewal of exactly 7 extra days is accepted', 0, count($r['errors']));
});

Tester::run('D02', 'submit() +8 days', function () use ($rn, $new_loan, $MAX_RENEWALS, $MAX_DAYS) {
    list($loan, $due) = $new_loan();
    $r = $rn->submit($loan, 1, 4, date('Y-m-d', strtotime($due . ' +8 days')), '', $MAX_RENEWALS, $MAX_DAYS);
    Tester::contains('D02', 'A renewal of 8 extra days is refused', 'at most 7 extra days', implode(' ', $r['errors']));
    $r = $rn->submit($loan, 1, 4, $due, '', $MAX_RENEWALS, $MAX_DAYS);
    Tester::contains('D03', 'A new date equal to the current due date is refused', 'must be after', implode(' ', $r['errors']));
});

Tester::run('D04', 'second pending', function () use ($rn, $new_loan, $MAX_RENEWALS, $MAX_DAYS) {
    list($loan, $due) = $new_loan();
    $rn->submit($loan, 1, 4, date('Y-m-d', strtotime($due . ' +3 days')), '', $MAX_RENEWALS, $MAX_DAYS);
    $r = $rn->submit($loan, 1, 4, date('Y-m-d', strtotime($due . ' +5 days')), '', $MAX_RENEWALS, $MAX_DAYS);
    Tester::contains('D04', 'A second request while one is pending is refused', 'already have a pending', implode(' ', $r['errors']));
});

Tester::run('D05', 'renewal used', function () use ($rn, $new_loan, $MAX_RENEWALS, $MAX_DAYS) {
    list($loan, $due) = $new_loan(1);                           // the loan already used its renewal
    $r = $rn->submit($loan, 1, 4, date('Y-m-d', strtotime($due . ' +3 days')), '', $MAX_RENEWALS, $MAX_DAYS);
    Tester::contains('D05', 'A loan that already used its renewal is refused', 'already used its renewal', implode(' ', $r['errors']));
});

Tester::run('D06', 'other borrower', function () use ($rn, $new_loan, $MAX_RENEWALS, $MAX_DAYS) {
    list($loan, $due) = $new_loan();                            // the loan belongs to borrower 1
    $r = $rn->submit($loan, 2, 5, date('Y-m-d', strtotime($due . ' +3 days')), '', $MAX_RENEWALS, $MAX_DAYS);
    Tester::contains('D06', "A borrower cannot renew another borrower's loan", 'could not be found', implode(' ', $r['errors']));
});

Tester::run('D07', 'decide()', function () use ($pdo, $rn, $new_loan, $MAX_RENEWALS, $MAX_DAYS) {
    list($loan, $due) = $new_loan();
    $new_due = date('Y-m-d', strtotime($due . ' +5 days'));
    $id = $rn->submit($loan, 1, 4, $new_due, '', $MAX_RENEWALS, $MAX_DAYS)['id'];
    $rn->decide($id, 'approve', 'OK', 2, $MAX_RENEWALS);
    Tester::check('D07', 'Approve moves the due date to the requested date', $new_due, db_value($pdo, 'SELECT due_date FROM loans WHERE loan_id = ?', [$loan]));
    Tester::check('D08', 'Approve increases the renewal count to 1', 1, (int)db_value($pdo, 'SELECT renewal_count FROM loans WHERE loan_id = ?', [$loan]));

    list($loan, $due) = $new_loan();
    $id = $rn->submit($loan, 1, 4, date('Y-m-d', strtotime($due . ' +5 days')), '', $MAX_RENEWALS, $MAX_DAYS)['id'];
    $rn->decide($id, 'reject', 'Not possible', 2, $MAX_RENEWALS);
    Tester::check('D09', 'Reject keeps the due date and marks the request rejected', [$due, 'rejected'],
        [db_value($pdo, 'SELECT due_date FROM loans WHERE loan_id = ?', [$loan]),
         db_value($pdo, 'SELECT status FROM renewal_requests WHERE renewal_id = ?', [$id])]);
});
