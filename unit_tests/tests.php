<?php

// Standalone unit tests. No PHPUnit, no Composer, no dependencies beyond PHP.
// Run with: php unit_tests/tests.php

error_reporting(E_ALL);

////////////////////////////////////////////////////////////////////////////////
// Code under test
////////////////////////////////////////////////////////////////////////////////

require __DIR__ . '/../wordInt.class.php';

////////////////////////////////////////////////////////////////////////////////
// Registries. Must be initialized before any test() call.
////////////////////////////////////////////////////////////////////////////////

// Registered tests: name, callable, required extension (or null)
$TESTS = [];

// Temp files created during the run, removed at the end (including sidecar files)
$TEMP_FILES = [];

////////////////////////////////////////////////////////////////////////////////
// Tests
////////////////////////////////////////////////////////////////////////////////

test('number_to_string: zero encodes to one word (Aback)', function () {
	assert_same("Aback", wordInt::number_to_string(0));
});

test('number_to_string: 1 encodes to one word', function () {
	assert_same("Abbey", wordInt::number_to_string(1));
});

test('number_to_string: 4095 is the largest single-word value', function () {
	assert_same("Zones", wordInt::number_to_string(4095));
});

test('number_to_string: 4096 spills into a second word', function () {
	assert_same("AbackAbbey", wordInt::number_to_string(4096));
});

test('number_to_string: PHP_INT_MAX encodes without precision loss', function () {
	assert_same(
		"ZonesZonesZonesZonesZonesAble",
		wordInt::number_to_string(PHP_INT_MAX)
	);
});

test('number_to_string: rejects float input', function () {
	assert_throws(fn() => wordInt::number_to_string(1.5), InvalidArgumentException::class);
});

test('number_to_string: rejects numeric strings', function () {
	assert_throws(fn() => wordInt::number_to_string("5"), InvalidArgumentException::class);
});

test('number_to_string: rejects non-numeric strings', function () {
	assert_throws(fn() => wordInt::number_to_string("abc"), InvalidArgumentException::class);
});

test('number_to_string: rejects negative numbers', function () {
	assert_throws(fn() => wordInt::number_to_string(-1), InvalidArgumentException::class);
});

test('string_to_number: empty string throws InvalidArgumentException', function () {
	assert_throws(fn() => wordInt::string_to_number(""), InvalidArgumentException::class);
});

test('string_to_number: Aback decodes to zero', function () {
	assert_same(0, wordInt::string_to_number("Aback"));
});

test('string_to_number: decodes a single word', function () {
	assert_same(1, wordInt::string_to_number("Abbey"));
});

test('string_to_number: decodes a multi-word string', function () {
	assert_same(4096, wordInt::string_to_number("AbackAbbey"));
});

test('string_to_number: PHP_INT_MAX decodes exactly', function () {
	assert_same(PHP_INT_MAX, wordInt::string_to_number(wordInt::number_to_string(PHP_INT_MAX)));
});

test('string_to_number: value above PHP_INT_MAX throws OverflowException', function () {
	$word = wordInt::number_to_string(PHP_INT_MAX) . "Abbey";
	assert_throws(fn() => wordInt::string_to_number($word), OverflowException::class);
});

test('string_to_number: 72-bit string throws instead of wrapping', function () {
	assert_throws(fn() => wordInt::string_to_number("ZonesZonesZonesZonesZonesZones"), OverflowException::class);
});

test('string_to_number: lowercase-first input is rejected, not truncated', function () {
	assert_throws(fn() => wordInt::string_to_number("abbeyAback"), InvalidArgumentException::class);
});

test('string_to_number: mixed-case word is rejected', function () {
	assert_throws(fn() => wordInt::string_to_number("aBbey"), InvalidArgumentException::class);
});

test('string_to_number: digits, spaces and non-ASCII are rejected', function () {
	assert_throws(fn() => wordInt::string_to_number("Abbey1"), InvalidArgumentException::class);
	assert_throws(fn() => wordInt::string_to_number("Abbey Aback"), InvalidArgumentException::class);
	assert_throws(fn() => wordInt::string_to_number("AbbeyÉcole"), InvalidArgumentException::class);
});

test('string_to_number: unknown word throws InvalidArgumentException', function () {
	assert_throws(fn() => wordInt::string_to_number("Zzzz"), InvalidArgumentException::class);
});

test('round trip: integers survive number -> string -> number', function () {
	$values = [0, 1, 2, 4095, 4096, 4097, 2**24, 2**24 + 1, 2**53 + 1, PHP_INT_MAX - 1, PHP_INT_MAX];
	foreach ($values as $n) {
		$word = wordInt::number_to_string($n);
		assert_same($n, wordInt::string_to_number($word), "round trip of $n via '$word'");
	}
});

test('round trip: every single-word value 0..4095 survives', function () {
	for ($n = 1; $n < 4096; $n++) {
		assert_same($n, wordInt::string_to_number(wordInt::number_to_string($n)), "value $n");
	}
});

test('number_to_string: output uses ucfirst words from the dictionary', function () {
	assert_same("Abbey", wordInt::number_to_string(1));
	assert_same(wordInt::get_word_list()[1], strtolower(wordInt::number_to_string(1)));
});

// get_word_list() memoizes per process, so dictionary-size cases run in a fresh PHP
// process. Returns the child's combined output and exit code.
function run_with_dictionary(array $words): array {
	$dict = temp_file("dict_", ".txt");
	file_put_contents($dict, implode("\n", $words) . "\n");

	$script = temp_file("probe_", ".php");
	file_put_contents($script, '<?php
		require ' . var_export(__DIR__ . '/../wordInt.class.php', true) . ';
		wordInt::$word_file = ' . var_export($dict, true) . ';
		try {
			echo count(wordInt::get_word_list());
		} catch (Throwable $e) {
			echo get_class($e) . ": " . $e->getMessage();
			exit(3);
		}
	');

	$out = [];
	exec("php -d error_reporting=-1 " . escapeshellarg($script) . " 2>&1", $out, $code);
	return [implode("\n", $out), $code];
}

test('dictionary: too few entries throws RuntimeException', function () {
	$words = array_slice(wordInt::get_word_list(), 0, 4095);
	[$out, $code] = run_with_dictionary($words);
	assert_same(3, $code, "exit code");
	assert_true(strpos($out, "RuntimeException: Not enough data") !== false, "message, got: $out");
});

test('dictionary: extra entries are trimmed to 4096', function () {
	$words = array_merge(wordInt::get_word_list(), ["zzextra"]);
	[$out, $code] = run_with_dictionary($words);
	assert_same(0, $code, "exit code");
	assert_same("4096", $out, "word count");
});

test('dictionary: changing word_file decodes with the new file', function () {
	$swap = temp_file("swap_", ".txt");
	file_put_contents($swap, implode("\n", array_merge(["zzfirst"], array_slice(wordInt::get_word_list(), 1))) . "\n");

	$script = temp_file("probe_", ".php");
	file_put_contents($script, '<?php
		require ' . var_export(__DIR__ . '/../wordInt.class.php', true) . ';
		echo wordInt::string_to_number("Aback"), "|";
		wordInt::$word_file = ' . var_export($swap, true) . ';
		echo wordInt::string_to_number("Zzfirst");
	');
	$out = [];
	exec("php -d error_reporting=-1 " . escapeshellarg($script) . " 2>&1", $out, $code);

	assert_same(0, $code, "exit code");
	assert_same("0|0", implode("\n", $out), "decode before and after switching word_file");
});

test('dictionary: contains exactly 4096 unique lowercase words', function () {
	$list = wordInt::get_word_list();
	assert_same(4096, count($list), "word count");
	assert_same(4096, count(array_unique($list)), "unique word count");
	foreach ($list as $word) {
		assert_true((bool) preg_match('/^[a-z]+$/', $word), "word '$word' is lowercase a-z");
	}
});

////////////////////////////////////////////////////////////////////////////////
// Test harness
////////////////////////////////////////////////////////////////////////////////

class AssertionFailed extends \Exception { }

function fail_test(string $msg): void {
	throw new AssertionFailed($msg);
}

function export($v): string {
	return var_export($v, true);
}

function assert_same($expected, $actual, string $msg = ""): void {
	if ($expected !== $actual) {
		$m = $msg ? "$msg: " : "";
		fail_test($m . "expected " . export($expected) . ", got " . export($actual));
	}
}

function assert_true($actual, string $msg = ""): void {
	assert_same(true, $actual, $msg);
}

function assert_false($actual, string $msg = ""): void {
	assert_same(false, $actual, $msg);
}

function assert_null($actual, string $msg = ""): void {
	assert_same(null, $actual, $msg);
}

function assert_contains($needle, array $haystack, string $msg = ""): void {
	if (!in_array($needle, $haystack, true)) {
		$m = $msg ? "$msg: " : "";
		fail_test($m . "expected array to contain " . export($needle));
	}
}

function assert_not_contains($needle, array $haystack, string $msg = ""): void {
	if (in_array($needle, $haystack, true)) {
		$m = $msg ? "$msg: " : "";
		fail_test($m . "expected array not to contain " . export($needle));
	}
}

function assert_between(int $min, int $max, int $actual, string $msg = ""): void {
	if ($actual < $min || $actual > $max) {
		$m = $msg ? "$msg: " : "";
		fail_test($m . "expected $actual to be between $min and $max");
	}
}

function assert_throws(callable $fn, string $class, string $msg = ""): void {
	try {
		$fn();
	} catch (\Throwable $e) {
		if ($e instanceof $class) {
			return;
		}
		$m = $msg ? "$msg: " : "";
		fail_test($m . "expected $class, got " . get_class($e) . ": " . $e->getMessage());
	}
	$m = $msg ? "$msg: " : "";
	fail_test($m . "expected $class to be thrown, nothing was thrown");
}

function test(string $name, callable $fn, ?string $ext = null): void {
	global $TESTS;
	$TESTS[] = ['name' => $name, 'fn' => $fn, 'ext' => $ext];
}

function temp_file(string $prefix = "test_", string $suffix = ""): string {
	global $TEMP_FILES;

	$file = sys_get_temp_dir() . "/" . $prefix . bin2hex(random_bytes(8)) . $suffix;
	$TEMP_FILES[] = $file;
	return $file;
}

////////////////////////////////////////////////////////////////////////////////
// Runner
////////////////////////////////////////////////////////////////////////////////

// Colorize output when writing to a terminal (disable with NO_COLOR or --no-color)
$use_color = function_exists('posix_isatty') ? posix_isatty(STDOUT) : stream_isatty(STDOUT);
if (getenv('NO_COLOR') !== false || in_array('--no-color', $argv, true)) {
	$use_color = false;
}

// --simple: only print failed tests and the summary
$simple = in_array('--simple', $argv, true);

function paint(string $text, string $code, bool $on): string {
	return $on ? "\033[{$code}m{$text}\033[0m" : $text;
}

// One line per test: "description  [ RESULT ]". Brackets stay white; only the
// result word is colored. Description is clipped to 72 characters.
const NAME_WIDTH = 72;

function report(string $name, string $result, string $code, bool $on): void {
	if (strlen($name) > NAME_WIDTH) {
		$name = substr($name, 0, NAME_WIDTH);
	}
	// 97 = bright white (renders white, not gray, in most terminals)
	echo str_pad($name, NAME_WIDTH) . "  " . paint("[ ", "97", $on)
		. paint($result, $code, $on) . paint(" ]", "97", $on) . "\n";
}

$passed  = 0;
$failed  = 0;
$skipped = 0;

foreach ($TESTS as $t) {
	if ($t['ext'] !== null && !extension_loaded($t['ext'])) {
		if (!$simple) {
			report($t['name'], "SKIP", "33", $use_color);
			echo "      " . paint("ext {$t['ext']} not loaded", "33", $use_color) . "\n";
		}
		$skipped++;
		continue;
	}

	try {
		($t['fn'])();
		if (!$simple) {
			report($t['name'], "PASS", "32", $use_color);
		}
		$passed++;
	} catch (AssertionFailed $e) {
		report($t['name'], "FAIL", "31;1", $use_color);
		echo "      " . paint($e->getMessage(), "31", $use_color) . "\n";
		$failed++;
	} catch (\Throwable $e) {
		report($t['name'], "ERROR", "31;1", $use_color);
		echo "      " . paint(get_class($e) . ": " . $e->getMessage(), "31", $use_color) . "\n";
		$failed++;
	}
}

foreach ($TEMP_FILES as $file) {
	foreach (["", "-journal", "-wal", "-shm"] as $suffix) {
		if (file_exists($file . $suffix)) {
			@unlink($file . $suffix);
		}
	}
}

echo "\n";
$summary = "Passed: $passed  Failed: $failed  Skipped: $skipped";
if ($failed > 0) {
	echo paint($summary, "31;1", $use_color) . "\n";
} else {
	echo paint($summary, "32;1", $use_color) . "\n";
}

exit($failed > 0 ? 1 : 0);
