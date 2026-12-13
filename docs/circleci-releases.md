# Automated releases with CircleCI

The `Approval Ci` workflow retains its existing seven supported PHP/Laravel/Testbench combinations. The `publish-release` job depends on their matrix alias, `approval-test-matrix`. It runs only for `main` branch pipelines with `publish_release=true` (the default), and only after every matrix job succeeds. Tag pipelines and feature branches do not publish releases.

## One-time setup

1. Merge these files into the repository. Before merging, create the release context described below; otherwise a successful main workflow will be unable to publish.
2. In GitHub, create a fine-grained access token limited to `Tetranyble/approval` with repository **Contents: Read and write**. Set an expiration and rotate it before expiration. Organization approval may be required. The account must have permission to create release tags under the repository's rulesets.
3. In CircleCI, open Organization Settings → Contexts and create `approval-release`. Add a secret variable named `GH_TOKEN` with that token. Restrict this context to the Approval project, trusted maintainers where supported, and the expression `pipeline.git.branch == "main" and not job.ssh.enabled`. Do not put the token in `.env`, Composer config, Git, or a project-wide context accessible to untrusted builds.
4. Protect `main` using GitHub branch protection or rulesets. Require review and the existing compatibility, quality, and real database/concurrency checks before merging release-ready changes. Protect stable release tags against modification/deletion; authorize the release identity to create them. CircleCI cannot enforce separate GitHub Actions checks merely by requiring its test matrix.
5. Connect the repository to Packagist at https://packagist.org/packages/submit if it is not already registered. Enable its GitHub integration/push webhook. Confirm the webhook is operational. No Packagist API token is needed in this job when using the webhook.
6. Verify that CircleCI is connected to the repository and runs branch pipelines on pushes to `main`. Optionally validate config using `circleci config validate` and `circleci config process .circleci/config.yml`.

## Version policy

Every new green `main` commit normally produces a stable patch release. With no remote stable tags, the first release is `v1.0.0`; after `v1.0.0` the next new commit becomes `v1.0.1`. The highest stable version is selected from remote Git tags; pre-release tags such as `v1.0.0-rc.1` do not participate. Local tags that were never pushed do not affect publication.

For an intentional minor or major version, add a Git commit trailer to the merge or squash commit **before** pushing it to `main`:

```text
feat: add approval reporting

Release-Version: v1.1.0
```

Use the actual next intended version. Breaking changes require a new major version. The version must be higher than the latest stable tag. CircleCI also accepts a string pipeline parameter `release_version` when triggering a pipeline manually; it must agree with the trailer if both are set. This cannot change a version already published for the same commit. A manually triggered pipeline with `publish_release=false` runs the tests without releasing. Ordinary main-branch push pipelines still publish by default.

The release job fetches remote tags, checks out the exact tested commit, skips pipelines whose commit is no longer the main tip, pushes the new tag without force, verifies the remote tag target and creates a GitHub Release with generated notes. A serialized job group prevents two CircleCI publication jobs from competing. Re-running the same commit reuses its existing stable tag; if its release is already public, the job exits successfully without modifying it. If tag creation succeeded but release creation failed, rerun the failed job while that commit remains the main tip. An existing draft or prerelease attached to a stable tag requires manual review.

Packagist derives versions from Git tags. A pushed tag may be indexed before GitHub Release creation completes, but the CircleCI matrix has already passed at this point. If automatic indexing fails, use the Update action on the package page. Do not manually push stable tags before testing if you want the test gate to control when Packagist sees a version. A prior tag already published is outside this gate.

## Verification

```bash
bash .circleci/test-release.sh
circleci config validate
```

The shell regression harness uses real local Git repositories with a stubbed GitHub Release CLI; it never connects to GitHub and uses no real credentials. It checks patch and explicit version selection, prerelease exclusion, safe reruns, interrupted publication recovery, branch/commit guards, and annotated tags. CircleCI also runs the harness before publishing. Actual CircleCI pipeline compilation, GitHub authentication, and Packagist indexing must be verified in the configured remote environment.

The release job gates publication on the existing CircleCI matrix, not on the separate GitHub Actions PHPStan or database concurrency workflows. Keep those required by branch protection for production releases. Do not claim production readiness simply because a release exists.

## References

- https://circleci.com/docs/reference/configuration-reference/#matrix
- https://circleci.com/docs/guides/security/contexts/
- https://cli.github.com/manual/gh_release_create
- https://packagist.org/about
