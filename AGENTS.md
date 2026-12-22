# AGENTS.md

## Project overview

TYPO3 extension (`typo3_file_sync`) that synchronizes missing files on demand, either by fetching them from a remote TYPO3 instance or by generating local placeholder images. Typical use: staging or local systems refreshed from production without copying the full file storage.

- Package: `konradmichalik/typo3-file-sync`, namespace `KonradMichalik\Typo3FileSync` (PSR-4, `Classes/`)
- Requirements: `require` in `composer.json` (PHP, TYPO3, `ext-gd`)
- Conflicts with `ichhabrecht/filefill`

## Structure

- `Classes/Resource/` resource interfaces and collection, plus `Driver/` (`FileSyncDriver` storage driver), `Handler/` (remote instance and placeholder image resources) and `Preview/` (preview generation and storage)
- `Classes/Middleware/` PSR-15 middlewares for deferred image loading and materialization
- `Classes/Service/` materialization, rate limiting, preview, public URL and storage services
- `Classes/Command/` CLI commands to fetch missing files in bulk, reset missing-file flags or delete synced files
- `Classes/Controller/`, `Classes/EventListener/`, `Classes/Form/`, `Classes/Repository/`, `Classes/Exception/`
- `Configuration/` `Commands.php`, `RequestMiddlewares.php`, `ContentSecurityPolicies.php`, `JavaScriptModules.php`, `Services.yaml`, `TCA/`
- `Resources/` templates, language files, JavaScript and assets
- `Tests/Unit/` and `Tests/Functional/` PHPUnit tests, mirror `Classes/`
- `Tests/CGL/` separate Composer project with code style, static analysis and migration tooling. Its `composer.lock` is committed and updated by Renovate, so tool releases only reach CI through a Renovate PR
- `docs/` user documentation, indexed by `docs/README.md`
- `.ddev/` DDEV setup, including a fake remote server and commands to install TYPO3 13 and 14 test instances. Files listed in the add-on manifest are never edited by hand, `config.yaml` and the fake remote server are the project's own

## Development commands

The project uses DDEV. Prefix commands with `ddev`.

```bash
ddev start
ddev composer install
ddev install all      # or: ddev install 13
ddev 13 typo3 cache:flush
ddev reset-sync       # DDEV helper commands for the sync setup
ddev prepare-test
ddev stage-remote
```

Lint, fix, static analysis and migration run through `ddev cgl`, which executes the scripts of `Tests/CGL/composer.json`:

```bash
ddev cgl lint       # composer, editorconfig (whole repository), language files, php
ddev cgl fix        # composer, editorconfig, php
ddev cgl sca        # PHPStan
ddev cgl migration  # Rector
ddev cgl analyze    # missing and unused Composer dependencies
```

Single linters: `ddev cgl lint:composer`, `lint:editorconfig`, `lint:language`, `lint:php`. Matching fixers: `fix:composer`, `fix:editorconfig`, `fix:php`.

## Testing

PHPUnit with unit tests (`phpunit.xml`) and functional tests (`phpunit.functional.xml`, a TYPO3 instance via `typo3/testing-framework`, on SQLite unless `typo3DatabaseDriver` is set). Both configs fail on warnings and risky tests.

```bash
ddev composer test              # unit and functional, no coverage
ddev composer test:unit
ddev composer test:functional
ddev composer test:coverage     # both suites with pcov, merged via phpcov into .Build/coverage/
ddev exec vendor/bin/phpunit --filter testMethodName
```

CI runs the shared `tests-typo3` workflow on the PHP and TYPO3 versions in `.github/workflows/tests.yml`, with `highest` and `lowest` dependencies. The CGL workflow runs on pushes to `main` and Renovate branches and on pull requests, with PHPStan against the locked TYPO3 13.4 and, through `Tests/CGL/phpstan.typo3-14.neon`, against 14.3.

Translation files and keys are checked by `ddev composer lint:translations` (`move-elevator/typo3-translation-validator`, validation errors and missing references fail the run, orphans are only reported). The validator is not in `composer.json`: `.github/workflows/translations.yml` calls the reusable translations workflow, which installs it in CI. Locally add it first with `ddev composer config allow-plugins.move-elevator/composer-translation-validator true` and `ddev composer require --dev move-elevator/typo3-translation-validator`, and restore `composer.json` and `composer.lock` afterwards.

## Code style and static analysis

- PHP CS Fixer with `konradmichalik/php-cs-fixer-preset`, config in `Tests/CGL/.php-cs-fixer.php`. The fixer generates the license header, run `ddev cgl fix:php`
- `declare(strict_types=1);` in every PHP file
- PHPStan level 8, config in `Tests/CGL/phpstan.neon`. Exceptions go below the marked line with a comment, the baseline is a last resort. It holds findings in existing tests and `ext_localconf.php` from the template adoption, which are follow-up work
- Dead code detection runs inside `sca`, usages in tests do not count (`shipmonkDeadCode.usageExcluders.tests` in `Tests/CGL/phpstan.neon`). Public API that nothing in the repository calls needs `@api`. The ttt rule `ttt.directGlobalState` flags direct changes of `$GLOBALS`, `putenv()` and singletons in tests, set global state through ttt attributes instead
- Rector config in `Tests/CGL/rector.php`
- `composer-dependency-analyser` checks dependencies
- EditorConfig is enforced via `.editorconfig`
- Read the current time from the injected `Context` (`$this->context->getAspect('date')->getDateTime()->getTimestamp()`). Services and repositories take `Context $context = new Context()` as last constructor argument. `time()`, `date()` without a timestamp and `new DateTimeImmutable()` without an argument are disallowed in `Classes/` by `konradmichalik/phpstan-typo3-preset`, tests are exempt. Tests that reach this code need `#[FreezeTime('now')]` from `konradmichalik/ttt`, otherwise TYPO3 reports `Undefined global variable $EXEC_TIME`
- Exception codes are checked by `konradmichalik/phpstan-exception-codes`: every `throw` needs a code between `1000000000` and `2147483647`, and a code is thrown in one place only

## Git workflow

- Commit format: `<type>: <description>` with type one of `feat`, `fix`, `refactor`, `docs`, `test`, `chore`, `perf`, `ci`
- The type is mandatory on commits and on PR titles. `.github/workflows/pr-labels.yml` turns it into a label and `.github/release.yml` sorts the generated release notes by it: `feat` and `perf` are Improved, `fix` is Fixed, `docs` is Documentation, `chore(deps)` is Dependencies, `refactor`, `test`, `ci` and `chore` are Changed. Other types end up in Other changes. The scope `security` (`fix(security):`) marks a security fix, a `!` (`feat!:`) a breaking change
- Single-line messages, no co-author trailers
- One commit per logical change, open a pull request against `main`
- A change to behaviour, a setting, a console command or an extension point updates the matching `docs/` chapter in the same pull request. New pages go into an existing chapter, never into a new top-level file
