# Agent Guidelines

- Keep production PHP implementation in the single `backup-tool` file in the repository root. Tests may use separate PHP files under `test/`.
- Keep all PHP code compatible with PHP 8.3. Do not use language features or APIs introduced in later PHP versions.
- Code must be free of PHPStan errors.
- PHPUnit 12 is a development dependency. Run `composer install` to install dependencies and `composer test` to run the test suite.
- Name a test file after the function it tests, using the `.test.php` suffix; for example, use `myFunc.test.php` to test `myFunc`. PHPUnit discovers this suffix through `phpunit.xml`.
- `phpunit.xml` bootstraps the root `backup-tool`. Its direct-execution guard allows PHPUnit to load the functions without running the CLI backup flow.
-  Use `E_ALL` as the default error reporting level in tests.
- Any new function introduced in  `backup-tool` must have a corresponding test file exercising the function in both normal and edge cases.
- If a tasks results in changes to  `backup-tool`, make sure all tests pass and make sure `compose phpstan` produces no errors.