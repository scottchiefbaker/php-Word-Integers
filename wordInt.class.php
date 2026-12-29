<?php

///////////////////////////////////////////////////////////////////////////////////
// PHP Class that convert numbers to words strings and vice versa
// Similar to GfyCat/Twitch's URL naming scheme
//
// GfyCat Naming Convention: https://medium.com/@Gfycat/naming-conventions-97960fc40179
//
// Usage:
//
// require("wordInt.class.php");
//
// $word   = wordInt::number_to_string(1234567890);
// $number = wordInt::string_to_number("ConveyNovaAiry");
//
///////////////////////////////////////////////////////////////////////////////////
//
// Alternates:
// HashIDs: http://hashids.org/
///////////////////////////////////////////////////////////////////////////////////

class wordInt {
	public static $bits_per_word = 12;
	public static $debug         = 0;
	public static $word_file     = __DIR__ . "/dictionary.txt";

	static function string_to_number($str) {
		// Lookup tables keyed by dictionary file, so a changed $word_file is respected
		static $lookups = [];

		// Input must be a sequence of Capitalized words (e.g. "AbbeyAback"), nothing else
		if (!preg_match('/^(?:[A-Z][a-z]*)+$/', $str)) {
			throw new InvalidArgumentException("Invalid encoding '$str': expected Capitalized words");
		}

		// Split the string at all of the capital letters
		$parts = preg_split('/(?=[A-Z])/',$str, -1, PREG_SPLIT_NO_EMPTY);

		// Build the lookup table once per dictionary file
		$file = self::$word_file;
		if (!isset($lookups[$file])) {
			$lookup = [];
			$list   = self::get_word_list($file);

			for ($i = 0; $i < count($list); $i++) {
				$word          = $list[$i];
				$lookup[$word] = $i;
			}
			$lookups[$file] = $lookup;
		}
		$lookup = $lookups[$file];

		$ret = array();
		// Find the XX bit interger for each word
		foreach ($parts as $p) {
			$p     = strtolower($p);
			if (self::$debug) {
				print "$p = " . ($lookup[$p] ?? 'missing') . "<br />";
			}

			if (isset($lookup[$p])) {
				$ret[] = $lookup[$p];
			} else {
				throw new InvalidArgumentException("Word '$p' not found in dictionary");
			}
		}

		// Convert the XX bit sections back in to an actual long integer
		$int = 0;
		for ($i = 0; $i < count($ret); $i++) {
			// Integer value of this ONE word
			$num = $ret[$i];
			// Reject values that would not fit in a PHP int instead of silently wrapping
			if ($num > (PHP_INT_MAX >> ($i * self::$bits_per_word))) {
				throw new OverflowException("String '$str' exceeds the PHP_INT_MAX range");
			}
			// Bitshift the number to the left X bits to reconstruct the big integer
			$int += $num << ($i * self::$bits_per_word);
		}

		return $int;
	}

	static function number_to_string($number) {
		$list = self::get_word_list();

		// Only native integers are accepted; floats lose precision above 2^53
		if (!is_int($number)) {
			throw new InvalidArgumentException("Input must be an integer (" . gettype($number) . " given)");
		}

		if ($number < 0) {
			throw new InvalidArgumentException("Negative numbers not supported ($number)");
		}

		$ret = "";

		// Number of XX bit chunks needed to store this number (integer-only, no float math).
		// Zero still takes one chunk so the encoding is never empty.
		$groups = 1;
		for ($n = $number >> self::$bits_per_word; $n > 0; $n >>= self::$bits_per_word) {
			$groups++;
		}

		for ($i = 0; $i < $groups; $i++) {
			$section = ($number >> (self::$bits_per_word * $i)) & ((1 << self::$bits_per_word) - 1);
			$word    = ucfirst($list[$section]);

			if (self::$debug) {
				print "$section = $word<br />";
			}
			$ret .= $word;
		}

		return $ret;
	}

	static function get_word_list($file = "") {
		// Memoize the wordlist per file for speed
		static $cache = [];

		if (!$file) {
			$file = self::$word_file;
		}

		if (isset($cache[$file])) {
			return $cache[$file];
		}

		if (!is_readable($file)) {
			throw new RuntimeException("Dictionary file '$file' not found");
		}

		$i   = file($file);
		$ret = array_map("trim",$i);

		$total  = count($ret);
		$needed = 2**self::$bits_per_word;

		if ($needed > $total) {
			throw new RuntimeException("Not enough data in dictionary file. Need $needed but only found $total.");
		}

		// Only the first $needed words can be encoded; ignore any extras so they
		// are not accepted as valid input by string_to_number()
		$cache[$file] = array_slice($ret, 0, $needed);

		return $cache[$file];
	}
}
