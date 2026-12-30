<?php
// =====================================================
// Suite 6: accounts, sign-up, notifications and settings
// =====================================================
Tester::suite('6. Accounts, sign-up, notifications and settings');
$users = new User($pdo); $bor = new Borrower($pdo); $notes = new Notification($pdo); $settings = new Setting($pdo);

Tester::run('F01', 'Borrower::register()', function () use ($pdo, $bor) {
    reset_data($pdo);
    $new = $bor->register('Nina', 'Perera', 'nina@test.org', password_hash('Passw0rd1', PASSWORD_DEFAULT));
    $user = $pdo->query("SELECT * FROM users WHERE email = 'nina@test.org'")->fetch();
    Tester::check('F01', 'Sign-up creates an active borrower account', ['borrower', 'active', 0],
        [$user['role'], $user['status'], (int)$user['must_change_password']]);
    $b = $pdo->query("SELECT * FROM borrowers WHERE email = 'nina@test.org'")->fetch();
    Tester::check('F02', 'Sign-up creates a borrower record linked to the account, with code B004', ['B004', (int)$user['user_id']],
        [$b['borrower_code'], (int)$b['user_id']]);
    Tester::check('F03', 'The password is stored as a hash, not as plain text', [true, true],
        [$user['password_hash'] !== 'Passw0rd1', password_verify('Passw0rd1', $user['password_hash'])]);
});

Tester::run('F04', 'duplicate email', function () use ($pdo, $bor) {
    reset_data($pdo);
    $result = $bor->register('Dup', 'User', 'b1@test.org', 'x');          // this email already exists
    Tester::check('F04', 'Sign-up with an existing email fails and saves nothing', [false, 3],
        [$result, (int)db_value($pdo, 'SELECT COUNT(*) FROM borrowers')]);
});

Tester::run('F05', 'emailTaken()', function () use ($pdo, $users) {
    reset_data($pdo);
    Tester::check('F05', 'An email used by another account is reported as taken', true, $users->emailTaken('b1@test.org', 0));
    Tester::check('F06', 'An account may keep its own email when it is edited', false, $users->emailTaken('b1@test.org', 4));
});

Tester::run('F07', 'saveAccount()', function () use ($pdo, $users) {
    reset_data($pdo);
    $form = ['full_name' => 'New Staff', 'email' => 'new@test.org', 'role' => 'staff', 'status' => 'active'];
    $ok   = $users->saveAccount(0, $form, 'Temp1234', 0);
    $u    = $pdo->query("SELECT * FROM users WHERE email = 'new@test.org'")->fetch();
    Tester::check('F07', 'Admin creates a staff account that must change its password', [true, 'staff', 1],
        [$ok, $u['role'], (int)$u['must_change_password']]);
    Tester::check('F08', 'The temporary password is saved as a hash', true, password_verify('Temp1234', $u['password_hash']));

    $before = db_value($pdo, 'SELECT password_hash FROM users WHERE user_id = 2');
    $users->saveAccount(2, ['full_name' => 'Staff Renamed', 'email' => 'staff1@test.org', 'role' => 'staff', 'status' => 'active'], '', 0);
    $after = db_value($pdo, 'SELECT password_hash FROM users WHERE user_id = 2');
    Tester::check('F09', 'Editing a user with an empty password field keeps the old password', 'password unchanged',
        ($before === $after) ? 'password unchanged' : 'password changed');

    $pdo->exec("INSERT INTO borrowers (borrower_code, first_name, last_name, email) VALUES ('B004', 'Free', 'Record', 'free@test.org')");
    $free = (int)$pdo->lastInsertId();
    $users->saveAccount(0, ['full_name' => 'Free Record', 'email' => 'free@test.org', 'role' => 'borrower', 'status' => 'active'], 'Temp1234', $free);
    $new_user = (int)db_value($pdo, "SELECT user_id FROM users WHERE email = 'free@test.org'");
    Tester::check('F10', 'A new borrower account is linked to the chosen borrower record', $new_user,
        (int)db_value($pdo, 'SELECT user_id FROM borrowers WHERE borrower_id = ?', [$free]));
});

Tester::run('F11', 'countOtherActiveAdmins()', function () use ($pdo, $users) {
    reset_data($pdo);
    $alone = $users->countOtherActiveAdmins(1);
    $pdo->exec("INSERT INTO users (full_name, email, password_hash, role) VALUES ('Admin Two', 'admin2@test.org', 'x', 'admin')");
    Tester::check('F11', 'Other active admins: 0 when alone, 1 after a second admin is added', [0, 1],
        [$alone, $users->countOtherActiveAdmins(1)]);
});

Tester::run('F12', 'Notification::markRead()', function () use ($pdo, $notes) {
    reset_data($pdo);
    $notes->add(4, 'general', 'Hello', 'Test message');
    $id = (int)db_value($pdo, 'SELECT notification_id FROM notifications');
    $notes->markRead($id, 5);                                   // a different user tries to mark it as read
    $after_wrong = (int)db_value($pdo, 'SELECT is_read FROM notifications WHERE notification_id = ?', [$id]);
    $notes->markRead($id, 4);                                   // the owner marks it as read
    Tester::check('F12', 'Only the owner can mark a notification as read', [0, 1],
        [$after_wrong, (int)db_value($pdo, 'SELECT is_read FROM notifications WHERE notification_id = ?', [$id])]);
});

Tester::run('F13', 'Setting::get()', function () use ($pdo, $settings) {
    reset_data($pdo);
    Tester::check('F13', 'A missing setting returns the default value', '3', $settings->get('max_active_loans', '3'));
    Tester::check('F14', 'A saved setting returns the stored value', '14', $settings->get('loan_period_days', '99'));
});
