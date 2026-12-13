# Code quality and architecture checks

[Documentation home](README.md)

The package uses PHPUnit/Testbench for behavior, PHPStan with Larastan for static analysis, Deptrac for class dependencies, and Laravel Pint for formatting. These are development dependencies only. They are not required in an application installing the library without dev dependencies.

## Developer setup

Use PHP 8.4 for the complete quality toolchain, with Composer 2 and the extensions required by Laravel, PHPUnit and Pint (including `mbstring`, `dom`, `xml`, `xmlwriter` and `pdo_sqlite`). The package itself continues to support PHP 8.2 with Laravel 12. Pint's current constraint requires PHP 8.3 or newer; the PHP 8.2 CI compatibility job omits Pint. Do not change the package runtime PHP constraint merely to accommodate a development tool.

After changing development dependencies, run `composer update --with-all-dependencies` (or a targeted update of the four new dev dependencies when retaining an existing lock file). The library intentionally ignores `composer.lock`; do not commit your local vendor directory, environment or analysis cache.

```bash
composer validate --strict
composer dump-autoload --optimize --strict-psr
composer lint
composer architecture
composer analyse
composer test
composer audit
```

`composer quality` runs the same checks as a fail-fast aggregate. `composer format` (or the existing `composer pint`) changes formatting; `composer lint` only checks formatting. `composer test:architecture` runs just the supplementary PHPUnit architecture tests.

## Static analysis

`phpstan.neon` analyzes `src`, `config` and `database` with Larastan and Carbon's PHPStan extension. Level 9 is the target gate, with PHP 8.2 as the package-language target. Testbench supplies the Laravel package analysis environment. The CI jobs run against both Laravel major versions.

There is no generated baseline or blanket ignore list. Resolve reported defects and improve type declarations, PHPDoc generics and nullability where needed. Do not introduce unsafe casts or weaken domain invariants just to silence a finding. Review any unavoidable narrow suppression with a concrete rationale and a regression test. A passing PHPUnit suite does not establish a passing PHPStan run. Record the actual output before marking static analysis complete.

## Architecture

`deptrac.yaml` models the existing PSR-4 namespaces. Class dependencies follow this direction:

| Source layer | Allowed package dependencies |
| --- | --- |
| Domain | Domain |
| Application | Application, Domain |
| Infrastructure | Infrastructure, Application, Domain, framework adapters and persistence factories |

Domain and Application may use PHP's native types but must not depend on Laravel, concrete infrastructure, factories or test code. Domain must not depend on Application. Ports remain in their existing Application folders. Eloquent models, route handling, Laravel events, migrations, and concrete repositories stay in infrastructure or the package's existing database directory. Do not move established files merely to satisfy the tools; correct dependency direction first.

Deptrac checks class dependencies and imports. The supplementary `LayerDependencyTest` uses PHP-Parser to check the inner-layer sources, including aliased class imports, group imports and common framework helper calls such as `app()`, `config()` and `event()`. It is not a replacement for the full Deptrac analysis or manual review of dynamic dependencies.

## CI and release gates

- `.github/workflows/tests.yml` checks the supported runtime combinations, including PHP 8.2/Laravel 12. It omits Pint from the PHP 8.2 dependency resolution only.
- `.github/workflows/quality.yml` runs formatting, architecture, static analysis, strict autoload verification and dependency auditing for Laravel 12 and Laravel 13 on PHP 8.4. These steps must succeed; none is marked `continue-on-error`.
- The existing CircleCI compatibility workflow is retained.

Require the Tests and Quality checks in the repository's branch protection/ruleset before tagging a release. A workflow file alone does not enable branch protection. Also complete the real PostgreSQL/MySQL concurrency tests in [testing](testing.md). Do not publish a production-readiness claim based solely on lint or configuration files.

References: [PHPStan configuration](https://phpstan.org/config-reference), [Larastan](https://github.com/larastan/larastan), [Deptrac configuration](https://deptrac.github.io/deptrac/configuration/), [Laravel Pint](https://laravel.com/docs/12.x/pint).
