#!/usr/bin/env bash
#
# `bin/sync-library.sh` may write under `## Unreleased` and nowhere else.
#
# Until #8 it replaced the first pair of its markers in the whole changelog, so
# a release that shipped with the markers still in its section had that section
# rewritten by the next sync. This runs the script against a scratch copy of the
# plugin and a scratch library with two tags, and compares the released half of
# the changelog byte for byte.
#
# Needs git and python, no node, no WordPress and no network.
#
# Usage: bash tests/test-sync-library.sh
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT

total=0
failures=0
check() {
	local name="$1"
	shift
	total=$((total + 1))
	if "$@"; then
		echo "pass  $name"
	else
		failures=$((failures + 1))
		echo "FAIL  $name"
	fi
}

commit_all() {
	git -C "$1" add -A
	git -C "$1" -c user.name=test -c user.email=test@example.test \
		-c commit.gpgsign=false commit -q --allow-empty -m "$2"
}

# ---- a library with two releases

lib="$work/library"
mkdir -p "$lib/dist"
git -C "$work" init -q library
for v in 98.0.0 99.0.0; do
	echo "/* bundle $v */" > "$lib/dist/bugbottle.js"
	printf '# Changelog\n\n## %s\n\n- Something.\n' "$v" > "$lib/CHANGELOG.md"
	commit_all "$lib" "$v"
	git -C "$lib" -c tag.gpgsign=false tag "v$v"
done

# ---- a copy of the plugin whose released section still has the markers

plugin="$work/plugin"
mkdir -p "$plugin"
cp -R "$root/bin" "$root/assets" "$root/bugbottle.php" "$root/readme.txt" "$root/README.md" "$plugin/"
cat > "$plugin/CHANGELOG.md" <<'MD'
# Changelog

## Unreleased

### Fixed

- Something a human wrote.

## 1.0.0 — 2026-09-08

### Changed

<!-- sync-library: replaced on every run; the prose around it is not -->
- **`assets/bugbottle.js` is bugbottle 1.0.0**, 66,496 bytes.
<!-- /sync-library -->

  Prose about the release.

## 0.9.0

- Older.
MD
git -C "$work" init -q plugin
commit_all "$plugin" "fixture"

released() { sed -n '/^## 1\.0\.0/,$p' "$1"; }
unreleased() { sed -n '/^## Unreleased/,/^## 1\.0\.0/p' "$1"; }
stubs() { unreleased "$1" | grep -c '^<!-- sync-library:' || true; }
sync() { "$plugin/bin/sync-library.sh" "$1" --source "$lib" --no-bundle > "$work/out.txt" 2>&1 || { cat "$work/out.txt"; exit 1; }; }
log="$plugin/CHANGELOG.md"
cp "$log" "$work/before.md"

sync v98.0.0
cp "$log" "$work/first.md"
check 'the first sync leaves the released sections byte-identical' \
	cmp -s <(released "$work/before.md") <(released "$log")
check 'the first sync writes one stub under Unreleased' test "$(stubs "$log")" = 1
check 'the stub names the new version' grep -q 'is bugbottle 98\.0\.0' <(unreleased "$log")
check 'what a human wrote under Unreleased is still there' \
	grep -q 'Something a human wrote' <(unreleased "$log")

commit_all "$plugin" "first sync"
sync v98.0.0
check 'the same tag again changes nothing' cmp -s "$work/first.md" "$log"

commit_all "$plugin" "second sync"
sync v99.0.0
check 'the next tag leaves the released sections byte-identical' \
	cmp -s <(released "$work/before.md") <(released "$log")
check 'the next tag replaces the stub instead of adding one' test "$(stubs "$log")" = 1
check 'the replaced stub names the next version' grep -q 'is bugbottle 99\.0\.0' <(unreleased "$log")

# ---- --seal takes the markers, and only the markers, out of released sections

grep -v 'sync-library' <(released "$log") > "$work/sealed-released.md"
unreleased "$log" > "$work/sealed-unreleased.md"
if "$plugin/bin/sync-library.sh" --seal > "$work/out.txt" 2>&1; then sealed=0; else sealed=1; fi
check '--seal succeeds on a tree with edits in it' test "$sealed" = 0
check '--seal removes the marker lines and nothing else' \
	cmp -s "$work/sealed-released.md" <(released "$log")
check '--seal leaves Unreleased alone' \
	cmp -s "$work/sealed-unreleased.md" <(unreleased "$log")

# ---- after a release there may be no Unreleased section to write in

sed -i.bak 's/^## Unreleased$/## 1.1.0/' "$log"
rm "$log.bak"
commit_all "$plugin" "release"
if "$plugin/bin/sync-library.sh" v98.0.0 --source "$lib" --no-bundle > "$work/out.txt" 2>&1; then refused=0; else refused=1; fi
check 'a changelog without Unreleased is refused' test "$refused" = 1
check 'the refusal says what is missing' grep -q '^error: .*## Unreleased' "$work/out.txt"
check 'the refusal comes before anything is written' \
	test -z "$(git -C "$plugin" status --porcelain)"

echo
echo "$total checks, $failures failed"
[ "$failures" -eq 0 ]
