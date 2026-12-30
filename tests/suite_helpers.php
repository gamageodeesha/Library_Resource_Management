<?php
// =====================================================
// Suite 1: helper functions and code structure
// (no database needed)
// =====================================================
Tester::suite('1. Helper functions and code structure');

Tester::check('A01', 'e() turns HTML tags into safe text', '&lt;b&gt;Hi&lt;/b&gt;', e('<b>Hi</b>'));
Tester::check('A02', 'e() escapes single and double quotes', 'O&#039;Brien &quot;X&quot;', e('O\'Brien "X"'));
Tester::check('A03', 'format_date() writes a date as 02 Dec 2026', '02 Dec 2026', format_date('2026-12-02'));
Tester::check('A04', 'format_date() shows a dash for an empty date', '—', format_date(''));
Tester::check('A05', 'valid_date() rejects 30 February', false, valid_date('2026-02-30'));
Tester::check('A06', 'valid_date() accepts 2026-12-02', true, valid_date('2026-12-02'));
Tester::check('A07', 'valid_date() rejects the format 02-12-2026', false, valid_date('02-12-2026'));
Tester::check('A08', 'csv_safe() blocks a spreadsheet formula', "'=SUM(A1)", csv_safe('=SUM(A1)'));
Tester::check('A09', 'csv_safe() leaves normal text unchanged', 'Dune', csv_safe('Dune'));
Tester::check('A10', 'return_timing(): returned 3 days before the due date', '3 days early', return_timing('2026-12-10', '2026-12-07'));
Tester::check('A11', 'return_timing(): returned 2 days after the due date', '2 days late', return_timing('2026-12-10', '2026-12-12'));
Tester::check('A12', 'return_timing(): returned on the due date', 'on the due date', return_timing('2026-12-10', '2026-12-10'));
Tester::check('A13', 'initials() of "Alex Morgan"', 'AM', initials('Alex Morgan'));
Tester::check('A14', 'route() builds a link with a parameter', BASE_URL . '/index.php?route=staff/loans&tab=all', route('staff/loans', ['tab' => 'all']));
Tester::check('A15', 'dashboard_for() sends staff to the staff dashboard', 'staff/dashboard', dashboard_for('staff'));
Tester::contains('A16', 'badge() escapes the label text', '&lt;x&gt;', badge('<x>', 'green'));

$_SESSION['csrf'] = 'abc123';
$_POST['csrf']    = 'abc123';
Tester::check('A17', 'csrf_ok() accepts the correct token', true, csrf_ok());
$_POST['csrf']    = 'wrong';
Tester::check('A18', 'csrf_ok() rejects a wrong token', false, csrf_ok());
$_SESSION = [];
$_POST    = [];

Tester::check('A19', 'A loan-request notification links staff to the Loan Requests page',
    route('staff/loan_requests', ['tab' => 'pending']),
    notification_link(['type' => 'request_received', 'renewal_id' => null, 'loan_id' => null], 'staff'));

// ---------- Static checks of the source code ----------
// Every <form method="get"> must contain route_field(), otherwise the form loses its page.
$forms = 0; $missing = 0;
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(BASE_PATH . '/views'));
foreach ($files as $file) {
    if ($file->getExtension() !== 'php') continue;
    $lines = file($file->getPathname());
    foreach ($lines as $i => $line) {
        if (strpos($line, '<form method="get"') !== false) {
            $forms++;
            if (strpos(implode('', array_slice($lines, $i + 1, 3)), 'route_field()') === false) $missing++;
        }
    }
}
Tester::check('A20', "Every GET form ($forms found) contains route_field()", 0, $missing);

// Every PHP file must have valid syntax (php -l)
$bad = 0; $count = 0;
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(BASE_PATH));
foreach ($files as $file) {
    if ($file->getExtension() !== 'php') continue;
    $count++;
    exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file->getPathname()) . ' 2>&1', $out, $code);
    if ($code !== 0) $bad++;
}
Tester::check('A21', "All $count PHP files have valid syntax", 0, $bad);

// Every route in index.php must point to a controller class and method that exist
$index  = file_get_contents(BASE_PATH . '/index.php');
preg_match_all("/'([a-z_\\/]+)'\\s*=>\\s*\\['(\\w+)',\\s*'(\\w+)'\\]/", $index, $routes, PREG_SET_ORDER);
$broken = 0;
foreach ($routes as $r) {
    if (!class_exists($r[2]) || !method_exists($r[2], $r[3])) $broken++;
}
Tester::check('A22', 'All ' . count($routes) . ' routes point to an existing controller method', 0, $broken);
