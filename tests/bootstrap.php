<?php
// =====================================================
// Starts the application code for testing.
// Tests run on a separate database (lendwise_test),
// so the real data in "lendwise" is never changed.
// =====================================================
// Show every error on the screen (XAMPP hides them by default)
error_reporting(E_ALL);
ini_set('display_errors', '1');

define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/config/config.php';      // DB_HOST, DB_USER, DB_PASS, BASE_URL, APP_NAME

define('TEST_DB', 'lendwise_test');
if (TEST_DB === DB_NAME) {
    die("Safety stop: the test database must not be the real database.\n");
}

$_SESSION = [];     // the helper functions read $_SESSION and $_POST
$_POST    = [];

require_once BASE_PATH . '/core/helpers.php';

// Same autoloading as the real application
spl_autoload_register(function ($class) {
    foreach (['core', 'models', 'controllers'] as $folder) {
        $file = BASE_PATH . '/' . $folder . '/' . $class . '.php';
        if (is_file($file)) {
            require_once $file;
            return;
        }
    }
});

require_once __DIR__ . '/framework.php';
require_once __DIR__ . '/support.php';

// ---------- Connect, create the test database, build the tables ----------
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
try {
    $server = new PDO('mysql:host=' . DB_HOST . ';charset=utf8mb4', DB_USER, DB_PASS, $options);
    $server->exec('CREATE DATABASE IF NOT EXISTS ' . TEST_DB . ' CHARACTER SET utf8mb4');

    $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . TEST_DB . ';charset=utf8mb4', DB_USER, DB_PASS, $options + [
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (PDOException $error) {
    echo "\nCould not connect to MySQL, so the tests cannot start.\n";
    echo "Reason: " . $error->getMessage() . "\n\n";
    echo "Check that:\n";
    echo "  1. MySQL is started in the XAMPP control panel.\n";
    echo "  2. DB_HOST, DB_USER and DB_PASS in config/config.php are correct.\n";
    echo "  3. The MySQL user may create databases (the user 'root' can).\n";
    exit(1);
}

// Run test_schema.sql one statement at a time
$sql = file_get_contents(__DIR__ . '/test_schema.sql');
$sql = preg_replace('/^--.*$/m', '', $sql);                // remove comment lines
foreach (preg_split('/;\s*\n/', $sql) as $statement) {
    if (trim($statement) !== '') {
        $pdo->exec($statement);
    }
}