# Maintainer release checklist

[Documentation home](README.md)

Before publishing `Tetranyble/approval` as open source:

1. Confirm the MIT license remains appropriate for the intended distribution, including third-party code and licensing obligations. Do not assume an empty public repository grants open-source rights.
2. Remove obsolete build manifests and archive-specific notes from the public documentation where not needed. Keep migration history and source files intact. Review `examples/` for old `tenant_id` examples and migrate new examples to `workspace_id` without rewriting already-published definitions.
3. Enable GitHub private vulnerability reporting and establish a maintainer contact and version support policy. Review repository settings, secrets and dependency scanning.
4. Run Composer validation, the complete PHPUnit/Testbench suite and the production database concurrency checks in [testing](testing.md). Resolve CI dependency combinations and record actual results. Do not claim passing CI from configuration alone.
5. Tag a compatible release, write release notes, publish to Packagist when ready, and verify installation in a clean Laravel application. Use a prerelease if verification remains incomplete. Add status badges only when their referenced services and results exist.

References for documentation and publication: [GitHub README guidance](https://docs.github.com/en/repositories/managing-your-repositorys-settings-and-features/customizing-your-repository/about-readmes), [Open Source Guides](https://opensource.guide/starting-a-project/), [Diátaxis](https://diataxis.fr/), and [Laravel package development](https://laravel.com/docs/12.x/packages).
