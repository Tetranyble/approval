# Maintainer release checklist

[Documentation home](README.md)

Before publishing `Tetranyble/approval` as open source:

1. Confirm the MIT license remains appropriate for the intended distribution, including third-party code and licensing obligations. Do not assume an empty public repository grants open-source rights.
2. Remove obsolete build manifests and archive-specific notes from the public documentation where not needed. Confirm the consolidated initial schema creates and rolls back cleanly. After release, preserve applied migration history and immutable published definitions. Verify that all workflow examples compile with `workspace_id`.
3. Enable GitHub private vulnerability reporting and establish a maintainer contact and version support policy. Review repository settings, secrets and dependency scanning.
4. Run `composer quality` (including strict static analysis, architecture, formatting, Composer audit and the full PHPUnit/Testbench suite) and the production database concurrency checks in [testing](testing.md). Resolve CI dependency combinations and record actual results. Do not claim passing CI from configuration alone.
5. Verify [security and workspace integrity](security-hardening.md), including the actual database identifier collation, host permission bindings and the new workspace foreign keys.
6. Tag a compatible release, write release notes, publish to Packagist when ready, and verify installation in a clean Laravel application. Use a prerelease if verification remains incomplete. Add status badges only when their referenced services and results exist.

References for documentation and publication: [GitHub README guidance](https://docs.github.com/en/repositories/managing-your-repositorys-settings-and-features/customizing-your-repository/about-readmes), [Open Source Guides](https://opensource.guide/starting-a-project/), [Diátaxis](https://diataxis.fr/), and [Laravel package development](https://laravel.com/docs/12.x/packages).
