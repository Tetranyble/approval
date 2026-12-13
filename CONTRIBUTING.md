# Contributing

Thank you for considering a contribution to Tetranyble Approval. The project aims to make approval workflows reusable without coupling business policies to Laravel infrastructure.

## Report a problem

Open an issue at https://github.com/Tetranyble/approval/issues with the package version or commit, PHP/Laravel and database versions, expected behavior, a minimal reproduction and relevant sanitized error output. Never include customer records, tokens, credentials or production database dumps. Report vulnerabilities privately as described in [SECURITY.md](SECURITY.md).

## Propose a change

For significant architectural or policy changes, discuss the proposal in an issue first. Fork the repository, create a focused branch and submit a pull request explaining the change, migration effects and verification. Include regression tests and update the applicable documentation. Avoid unrelated reformatting or moving existing classes.

Follow the current PSR-4 namespaces and Hexagonal Architecture boundaries. Keep Eloquent in infrastructure, host-specific integrations behind ports, and policy decisions in domain classes. Maintain workspace scoping, canonical public ULIDs, immutable evidence, published-version integrity and transactional consistency. Never introduce allow-all production defaults.

Run `composer quality` and the relevant database tests in [testing](docs/testing.md) before submitting. See [quality checks](docs/quality.md) for tooling requirements and architecture rules. Do not add blanket analysis suppressions or architecture exceptions merely to obtain a passing build. If real database or concurrency tests cannot be run, state that clearly in the pull request. Changes affecting locking require tests against the database engine concerned.

Be respectful, review the code rather than the contributor, and disclose limitations honestly. Contributions are licensed under the repository's [MIT License](LICENSE).
