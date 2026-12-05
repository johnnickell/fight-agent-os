#!/bin/sh
set -eu

source_dir=$(cd "$(dirname "$0")" && pwd -P)
case $(uname -s) in Darwin) ;; *) printf '%s\n' 'Native publisher check requires macOS/APFS' >&2; exit 1;; esac
scratch=$(mktemp -d "${TMPDIR:-/tmp}/fight-marker-check.XXXXXXXX")
clean() {
    rm -rf -- "$scratch"
    test ! -e "$scratch"
}
trap clean EXIT
trap 'exit 1' HUP INT TERM
scratch=$(cd "$scratch" && pwd -P)
umask 077

xcrun clang -std=c17 -D_DARWIN_C_SOURCE -Wall -Wextra -Werror -g \
    -fsanitize=address,undefined "$source_dir/publisher.c" "$source_dir/check.c" -o "$scratch/check"
fixture_git() {
    env -i LC_ALL=C HOME="$scratch" GIT_CONFIG_NOSYSTEM=1 /Library/Developer/CommandLineTools/usr/bin/git "$@"
}
fixture_git init -q --template= "$scratch/repo"
fixture_git -C "$scratch/repo" -c user.name=Fixture -c user.email=fixture@example.invalid commit -q --allow-empty -m fixture
fixture_git -C "$scratch/repo" remote add origin https://example.invalid/project.git
"$scratch/check" "$scratch" observe-primary
fixture_git -C "$scratch/repo" worktree add -q -b fixture-linked "$scratch/linked"
chmod 0644 "$scratch/repo/.git/config"
printf '\n# Preserve spacing and quoting\n[user]\n\tname = "Fixture Name" # comment\n' >> "$scratch/repo/.git/config"

uuid() { /usr/bin/uuidgen | tr '[:upper:]' '[:lower:]'; }
marker=$(printf '{"version":1,"workspace_id":"%s","repository_id":"%s","host_id":"%s","checkout_id":"%s","link_generation":1,"operation_id":"%s"}' \
    "$(uuid)" "$(uuid)" "$(uuid)" "$(uuid)" "$(uuid)")

observations() {
    for tree in repo linked; do
        fixture_git -C "$scratch/$tree" rev-parse HEAD
        fixture_git -C "$scratch/$tree" symbolic-ref HEAD
        fixture_git -C "$scratch/$tree" remote -v
        fixture_git --no-optional-locks -C "$scratch/$tree" status --porcelain=v1 --untracked-files=all
    done
}
observations > "$scratch/before"
"$scratch/check" "$scratch" "$marker"
for tree in repo linked; do
    test "$(fixture_git -C "$scratch/$tree" config --local --no-includes --get-all fightagentos.checkoutlink)" = "$marker"
done
observations > "$scratch/after"
cmp "$scratch/before" "$scratch/after"
cp -R "$scratch/repo" "$scratch/copy"
rm -- "$scratch/copy/.git/fightagentos-checkoutlink.lock"
cmp "$scratch/repo/.git/config" "$scratch/copy/.git/config"
"$scratch/check" "$scratch"
cmp "$scratch/repo/.git/config" "$scratch/copy/.git/config"
clean
trap - EXIT
printf '%s\n' 'Original, linked worktree and copied repository removed; copied marker was refused.'
