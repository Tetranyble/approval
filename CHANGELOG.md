# Changelog

All notable changes to this project are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project uses [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [2.0.0] - 2026-12-13

### Breaking changes

- The package now uses consolidated fresh-install migrations. Existing 1.x installations require a planned, validated forward migration and must not use `migrate:fresh` on production data.

### Fixed

- Restored compatibility with Orchestra Testbench's public `seed()` helper in the workflow seeding integration test.
- Resolve fluent approval actors from Laravel's authenticated request or guard context, while preventing an explicit console actor from impersonating an authenticated user.
- Retry fully rolled-back transaction deadlocks so concurrent idempotent submissions do not expose transient MySQL deadlocks to callers.
- Normalize PostgreSQL booleans and timestamps when verifying immutable approval evidence and timeout actions.

### Changed

- Added a PHPStan level-9 baseline for pre-existing static-analysis findings so new findings remain release-gated while legacy findings are remediated incrementally.
