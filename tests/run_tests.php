<?php
// =====================================================
// Runs all unit tests.
//
//   In the VS Code terminal, from the project folder:
//       C:\xampp2\php\php.exe tests\run_tests.php
//
// The result is printed on the screen and saved in
// tests/results.json
// =====================================================
echo "Starting the Lendwise tests...\n";
require_once __DIR__ . '/bootstrap.php';

echo "Lendwise unit tests  (" . date('Y-m-d H:i:s') . ")\n";
echo "Test database: " . TEST_DB . "\n";

require __DIR__ . '/suite_helpers.php';
require __DIR__ . '/suite_resources.php';
require __DIR__ . '/suite_loan_requests.php';
require __DIR__ . '/suite_renewals.php';
require __DIR__ . '/suite_loans.php';
require __DIR__ . '/suite_accounts.php';

// ---------- Summary ----------
$total  = count(Tester::$results);
$failed = 0;
foreach (Tester::$results as $r) {
    if ($r['status'] === 'FAIL') $failed++;
}
echo "\n----------------------------------------\n";
echo "Tests run: $total   Passed: " . ($total - $failed) . "   Failed: $failed\n";
echo "----------------------------------------\n";

file_put_contents(__DIR__ . '/results.json', json_encode(Tester::$results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
exit($failed > 0 ? 1 : 0);