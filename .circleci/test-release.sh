#!/usr/bin/env bash
set -euo pipefail

script=$(cd "$(dirname "$0")" && pwd)/release.sh
scratch=$(mktemp -d)
trap 'rm -rf "$scratch"' EXIT
export GIT_CONFIG_NOSYSTEM=1 GIT_CONFIG_GLOBAL=/dev/null
export GH_TOKEN=fixture-token CIRCLE_BRANCH=main CIRCLE_TAG='' RELEASE_VERSION=''
export RELEASE_FIXTURE="$scratch/releases"
mkdir -p "$RELEASE_FIXTURE" "$scratch/bin"

# Use a real local Git remote, and stub GitHub API calls.
cat > "$scratch/bin/gh" <<'MOCK'
#!/usr/bin/env bash
set -euo pipefail
case $1 in
    api)
        [[ $2 == --method && $3 == POST ]] || exit 2
        tag=''
        for argument in "$@"; do
            case $argument in
                ref=refs/tags/*) tag=${argument#ref=refs/tags/} ;;
            esac
        done
        [[ -n $tag ]] || exit 2
        git tag "$tag" "$CIRCLE_SHA1"
        git push -q origin "refs/tags/$tag"
        ;;
    release)
        case $2 in
    view)
        [[ -f "$RELEASE_FIXTURE/$3" ]] || exit 1
        cat "$RELEASE_FIXTURE/$3"
        ;;
    create)
        [[ ! -f "$RELEASE_FIXTURE/$3" ]] || exit 1
        [[ ${FAIL_CREATE:-0} == 0 ]] || exit 1
        printf 'published\n' > "$RELEASE_FIXTURE/$3"
        ;;
    *) exit 2 ;;
        esac
        ;;
    *) exit 2 ;;
esac
MOCK
chmod +x "$scratch/bin/gh"
export PATH="$scratch/bin:$PATH"
git init -q --bare --initial-branch=main "$scratch/remote.git"
git init -q --initial-branch=main "$scratch/work"
cd "$scratch/work"
git config user.email 'test@example.invalid'
git config user.name 'Release test'
git remote add origin "$scratch/remote.git"
git config "url.file://$scratch/remote.git.insteadOf" 'https://github.com/Tetranyble/approval.git'
commit() {
    git commit -q --allow-empty -m "$1"
    git push -q origin main
    CIRCLE_SHA1=$(git rev-parse HEAD)
    export CIRCLE_SHA1
}
run() { bash "$script" > "$scratch/run.log" 2>&1 || { cat "$scratch/run.log" >&2; return 1; }; }
reject() { if bash "$script" > "$scratch/run.log" 2>&1; then echo 'Expected release to fail' >&2; exit 1; fi; }
assert_tag() {
    [[ $(git --git-dir="$scratch/remote.git" rev-parse "refs/tags/$1^{commit}") == "$CIRCLE_SHA1" ]]
    [[ $(cat "$RELEASE_FIXTURE/$1") == published ]]
}
commit first
run; assert_tag v1.0.0
run; assert_tag v1.0.0
[[ $(ls "$RELEASE_FIXTURE" | wc -l) -eq 1 ]]
echo 'PASS: initial release and idempotent rerun'
commit patch
# A prerelease tag must not influence the automatic stable version.
git tag v9.0.0-rc.1
git push -q origin refs/tags/v9.0.0-rc.1
run; assert_tag v1.0.1
echo 'PASS: patch increment ignores prereleases'
commit minor
RELEASE_VERSION=v1.1.0 run; assert_tag v1.1.0
RELEASE_VERSION=v1.2.0 reject
echo 'PASS: explicit version and no second tag for the same commit'
commit recovery
FAIL_CREATE=1 reject
[[ ! -f "$RELEASE_FIXTURE/v1.1.1" ]]
run; assert_tag v1.1.1
echo 'PASS: failed release resumes with original tag'
commit invalid
RELEASE_VERSION=v1.0.9 reject
RELEASE_VERSION=1.2.0 reject
CIRCLE_BRANCH=feature reject
GH_TOKEN='' reject
CIRCLE_SHA1=0000000000000000000000000000000000000000 reject
[[ $(ls "$RELEASE_FIXTURE" | wc -l) -eq 4 ]]
echo 'PASS: invalid version, branch, missing token and wrong SHA rejected'
old_sha=$CIRCLE_SHA1
commit newer
git checkout -q --detach "$old_sha"
CIRCLE_SHA1="$old_sha" run
[[ $(ls "$RELEASE_FIXTURE" | wc -l) -eq 4 ]]
echo 'PASS: outdated main commit skipped'
git checkout -q main
# Reuse a pre-existing annotated tag on the tested commit, without mutating it.
git tag -a v2.0.0 -m 'existing'
git push -q origin refs/tags/v2.0.0
run; assert_tag v2.0.0
echo 'PASS: existing annotated tag reused'

commit $'next major\n\nRelease-Version: v3.0.0'
RELEASE_VERSION=v3.1.0 reject
run; assert_tag v3.0.0
echo 'PASS: commit trailer selects major version and conflicting override rejected'
