# AGENTS.md

Single-class PHP library (`wordInt.class.php`) that encodes integers as CamelCase word strings using a 4096-word dictionary. No Composer, no build step. GitHub Actions (`.github/workflows/tests.yml`) runs the unit tests on PHP 8.2–8.6.

## Commands

- Tests: `php unit_tests/tests.php` (add `--simple` for failures + summary, `--no-color` for plain output). Exit 0 = pass. Standalone runner, no PHPUnit.
- Benchmark: `php benchmark.php [path/to/wordInt.class.php]` compares class versions on the same workload.

## Gotchas

- `$word_file` defaults to `__DIR__ . "/dictionary.txt"`. The class must sit next to `dictionary.txt`, or pass the path via `wordInt::$word_file`.
- The dictionary is trimmed to `2**BITS_PER_WORD` (4096) entries. Extra lines are ignored, and fewer lines throw `RuntimeException`.
- `get_word_list()` and `string_to_number()` memoize per file path. Test anything that depends on a different dictionary in a fresh PHP process (see `run_with_dictionary()` in `unit_tests/tests.php`); an in-process swap is served from cache.
- Input contract: `number_to_string()` accepts only native `int` (floats and numeric strings throw). `string_to_number()` requires `^(?:[A-Z][a-z]*)+$`, and the empty string throws.
- Zero encodes as `Aback`, not an empty string.
- Errors are exceptions (`InvalidArgumentException`, `OverflowException`, `RuntimeException`), not `trigger_error`.
- `benchmark.php` silences `E_DEPRECATED`/`E_WARNING` on purpose so old versions' per-call warnings don't skew timings. Don't remove that when comparing.

## Conventions

- Tabs for indentation in `wordInt.class.php` and tests.
- Tests use the harness in `unit_tests/tests.php` (`test()`, `assert_same`, `assert_throws`, `temp_file()`). Keep test names under 72 characters.
- `TODO.md` is the working list of known footguns, with checkboxes. Tick items only after verifying the fix.

## Committing

- Do not commit without human review first. Leave changes staged or in the working tree and ask the user to review.
- All commits must pass unit tests (`php unit_tests/tests.php`, exit 0) unless the user explicitly says otherwise.
- For changes that touch `wordInt.class.php`, run `php benchmark.php` before and after and report the comparison so performance regressions are visible.
