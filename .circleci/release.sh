#!/usr/bin/env bash
set -euo pipefail

repo=Tetranyble/approval
stable_pattern='^v(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$'

fail() { printf 'Release aborted: %s\n' "$*" >&2; exit 1; }

[[ ${CIRCLE_BRANCH:-} == main && -z ${CIRCLE_TAG:-} ]] || fail 'Only main branch pipelines can publish.'
[[ -n ${GH_TOKEN:-} ]] || fail 'GH_TOKEN is missing from the release context.'
[[ ${CIRCLE_SHA1:-} =~ ^[0-9a-f]{40}$ ]] || fail 'Missing or invalid tested commit SHA.'
sha=$(git rev-parse HEAD)
[[ $sha == "$CIRCLE_SHA1" ]] || fail 'Checkout does not match the tested commit.'

# Refresh remote tags, including annotated tags. Never push or change an existing tag.
git fetch --prune --prune-tags --tags origin +refs/heads/main:refs/remotes/origin/main

remote_main_sha() {
    local ref
    ref=$(git ls-remote --exit-code origin refs/heads/main) || return 1
    printf '%s\n' "${ref%%[[:space:]]*}"
}

remote_main=$(remote_main_sha)
if [[ $remote_main != "$sha" ]]; then
    echo 'Skipping superseded pipeline: main has advanced.'
    exit 0
fi

stable_tags() {
    git tag --sort=-version:refname | awk '/^v(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$/ { print }'
}

# Read all stable versions, not prerelease tags such as v1.0.0-rc.1.
all_tags=$(stable_tags)
latest=${all_tags%%$'\n'*}
existing=''
while IFS= read -r tag; do
    [[ -n $tag ]] || continue
    if [[ $(git rev-parse "${tag}^{commit}") == "$sha" ]]; then
        existing=$tag
        break
    fi
done <<< "$all_tags"

# A commit trailer lets the normal main-branch pipeline choose a deliberate minor/major release.
# A manually triggered pipeline can also supply release_version, but the two must agree.
trailer=$(git log -1 --format=%B | git interpret-trailers --parse | awk 'tolower($1) == "release-version:" { print substr($0, index($0, ":") + 2) }')
[[ $trailer != *$'\n'* ]] || fail 'Multiple Release-Version trailers are not allowed.'
requested=${RELEASE_VERSION:-$trailer}
[[ -z $trailer || $requested == "$trailer" ]] || fail 'Pipeline version conflicts with the commit trailer.'
if [[ -n $requested && ! $requested =~ $stable_pattern ]]; then
    fail 'RELEASE_VERSION must be a stable vMAJOR.MINOR.PATCH tag.'
fi

if [[ -n $existing ]]; then
    [[ -z $requested || $requested == "$existing" ]] || fail 'This commit already has a stable version.'
    if [[ $existing != "$latest" ]]; then
        echo 'Skipping commit already tagged with a superseded release.'
        exit 0
    fi
    version=$existing
elif [[ -n $requested ]]; then
    version=$requested
    if [[ -n $latest ]]; then
        greatest=$(printf '%s\n%s\n' "$latest" "$version" | sort -V | tail -n 1)
        [[ $version != "$latest" && $greatest == "$version" ]] || fail 'Requested version must exceed the latest stable tag.'
    fi
elif [[ -n $latest ]]; then
    IFS=. read -r major minor patch <<< "${latest#v}"
    version="v${major}.${minor}.$((patch + 1))"
else
    version=v1.0.0
fi

# Verify actual remote tag target (peel annotated tags when present).
verify_remote_tag() {
    local refs target peeled
    refs=$(git ls-remote --exit-code origin "refs/tags/$version" "refs/tags/$version^{}") || return 1
    target=$(awk -v ref="refs/tags/$version" '$2 == ref { print $1 }' <<< "$refs")
    peeled=$(awk -v ref="refs/tags/$version^{}" '$2 == ref { print $1 }' <<< "$refs")
    [[ ${peeled:-$target} == "$sha" ]]
}

if [[ -z $existing ]]; then
    [[ $(remote_main_sha) == "$sha" ]] || fail 'main advanced before release creation; rerun on the latest commit.'
    # Push the exact tested commit as a new tag. A real Git push also triggers Packagist's push webhook.
    # The credential helper gets GH_TOKEN from the environment; the token is never put in the URL.
    if ! GIT_TERMINAL_PROMPT=0 git -c credential.helper= \
        -c 'credential.helper=!gh auth git-credential' \
        push "https://github.com/$repo.git" "$sha:refs/tags/$version"; then
        verify_remote_tag || fail 'Tag push failed or tag points to a different commit.'
    fi
fi
verify_remote_tag || fail 'Remote release tag does not point to the tested commit.'

# Re-running a release must not create another version or overwrite published notes.
if state=$(gh release view "$version" --repo "$repo" --json isDraft,isPrerelease \
    --jq 'if .isDraft or .isPrerelease then "unpublished" else "published" end' 2>/dev/null); then
    [[ $state == published ]] || fail 'A draft or prerelease already exists for this stable tag; review it manually.'
    echo "$version is already published. Nothing to do."
    exit 0
fi

gh release create "$version" --repo "$repo" --verify-tag --title "$version" --generate-notes
printf 'Published https://github.com/%s/releases/tag/%s\n' "$repo" "$version"
