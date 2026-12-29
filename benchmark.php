<?php

// Simple benchmark for wordInt. Compare versions by pointing it at different class files:
//
//   php benchmark.php                       # current wordInt.class.php
//   php benchmark.php path/to/other.php     # any other version of the class
//
// Baseline (before the fixes): git show 198dab2:wordInt.class.php > /tmp/opencode/baseline/wordInt.class.php
//
// Uses only integer input and valid words so every version can run the same workload.

$class_file = $argv[1] ?? __DIR__ . '/wordInt.class.php';

// The baseline emits a doubleval() deprecation on every call, which would dominate its
// timing. Silence notices so the comparison measures encoding work, not warning output.
error_reporting(E_ALL & ~E_DEPRECATED & ~E_WARNING);

require $class_file;

// Point every version at the same dictionary, since a copied class resolves __DIR__ differently
wordInt::$word_file = __DIR__ . '/dictionary.txt';

const ITERATIONS = 200000;

function time_it(string $label, callable $fn, int $n): void {
	$start = hrtime(true);
	$fn($n);
	$ms = (hrtime(true) - $start) / 1e6;
	printf("%-38s %10.1f ms  (%8.0f ops/s)\n", $label, $ms, $n / ($ms / 1000));
}

// Values spread across the range so every group count is exercised
$numbers = [];
for ($i = 0; $i < 1000; $i++) {
	$numbers[] = ($i * 2654435761) % (PHP_INT_MAX >> 1);
}
$encoded = array_map(fn($n) => wordInt::number_to_string($n), $numbers);

// Warm up and load the dictionary once, so the load cost is not counted below
wordInt::number_to_string(1);
wordInt::string_to_number("Abbey");

echo "Class: $class_file\n";
echo "PHP:   " . PHP_VERSION . "\n\n";

time_it("number_to_string (" . ITERATIONS . " ops)", function ($n) use ($numbers) {
	$count = count($numbers);
	for ($i = 0; $i < $n; $i++) {
		wordInt::number_to_string($numbers[$i % $count]);
	}
}, ITERATIONS);

time_it("string_to_number (" . ITERATIONS . " ops)", function ($n) use ($encoded) {
	$count = count($encoded);
	for ($i = 0; $i < $n; $i++) {
		wordInt::string_to_number($encoded[$i % $count]);
	}
}, ITERATIONS);

time_it("round trip (" . ITERATIONS . " ops)", function ($n) use ($numbers) {
	$count = count($numbers);
	for ($i = 0; $i < $n; $i++) {
		wordInt::string_to_number(wordInt::number_to_string($numbers[$i % $count]));
	}
}, ITERATIONS);
