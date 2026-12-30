<?php
// =====================================================
// A very small test framework (no Composer needed).
//
// Every test case is ONE call:
//     check('ID', 'what is tested', $expected, $actual);
// The framework compares the two values and records
// PASS or FAIL together with both values, so the
// report shows: test case, expected, actual, status.
// =====================================================
class Tester
{
    public static $results = [];
    public static $suite   = '';

    public static function suite($name)
    {
        self::$suite = $name;
        echo "\n== $name ==\n";
    }

    // Shows a value as text, so it can be printed in the report
    public static function show($value)
    {
        if ($value === null)  return 'NULL';
        if ($value === true)  return 'true';
        if ($value === false) return 'false';
        if (is_string($value)) {
            $text = str_replace(["\r", "\n"], ' ', $value);
            return "'" . (strlen($text) > 90 ? substr($text, 0, 87) . '...' : $text) . "'";
        }
        if (is_array($value)) {
            return '[' . implode(', ', array_map([self::class, 'show'], $value)) . ']';
        }
        return (string)$value;
    }

    private static function record($id, $description, $expected_text, $actual_text, $pass)
    {
        self::$results[] = [
            'suite' => self::$suite, 'id' => $id, 'description' => $description,
            'expected' => $expected_text, 'actual' => $actual_text, 'status' => $pass ? 'PASS' : 'FAIL',
        ];
        echo sprintf("  [%s] %-5s %s\n", $pass ? 'PASS' : 'FAIL', $id, $description);
        if (!$pass) {
            echo "           expected: $expected_text\n           actual:   $actual_text\n";
        }
    }

    // The two values must be exactly equal
    public static function check($id, $description, $expected, $actual)
    {
        self::record($id, $description, self::show($expected), self::show($actual), $expected === $actual);
    }

    // The actual text must contain the expected piece of text
    public static function contains($id, $description, $needle, $actual)
    {
        $pass = is_string($actual) && strpos($actual, $needle) !== false;
        self::record($id, $description, 'contains ' . self::show($needle), self::show($actual), $pass);
    }

    // A test that crashed counts as FAIL
    public static function crashed($id, $description, $error)
    {
        self::record($id, $description, 'no error', 'Error: ' . $error->getMessage(), false);
    }

    public static function run($id, $description, callable $test)
    {
        try {
            $test();
        } catch (Throwable $error) {
            self::crashed($id, $description, $error);
        }
    }
}
