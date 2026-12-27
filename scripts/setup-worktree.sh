#!/bin/sh
# Make a new worktree ready to test and serve. Run it inside the worktree:
#
#   sh scripts/setup-worktree.sh
#
# It clones vendor and node_modules from a checkout with the same lock files,
# writes .env with its own key, seeds its own SQLite file and builds the assets
# (the tests read public/images, which only the build makes). It leaves
# everything that is already there alone, so running it again is safe.
set -eu

cd "$(git rev-parse --show-toplevel)"
here=$(pwd -P)

# Print a command's output only when it fails.
run() {
    log=$(mktemp "${TMPDIR:-/tmp}/setup.XXXXXX") # without a template, mktemp ignores TMPDIR on macOS and fails in a sandbox
    "$@" >"$log" 2>&1 || { cat "$log"; echo "Failed: $*"; exit 1; }
    rm -f "$log"
}

# A copy-on-write clone takes no extra disk space until a file changes.
clone() {
    [ ! -e "$1" ] || return 0
    git worktree list --porcelain | sed -n 's/^worktree //p' | while IFS= read -r from; do
        [ "$from" != "$here" ] && [ -d "$from/$1" ] && [ ! -L "$from/$1" ] || continue
        cmp -s "$2" "$from/$2" || continue
        echo "Cloning $1 from $from"
        cp -cR "$from/$1" "$1" 2>/dev/null && break
        rm -rf "./$1"
        cp -R --reflink=auto "$from/$1" "$1" 2>/dev/null && break
        rm -rf "./$1"
    done
}

clone vendor composer.lock
clone node_modules yarn.lock

# Composer only checks a clone, without the network. Yarn would ask for it, so it runs when there was nothing to clone.
[ -f .env ] || cp .env.example .env
run composer install --no-interaction
if [ ! -d node_modules ]; then
    if command -v yarn >/dev/null; then
        run yarn install --frozen-lockfile
    else
        run npx --yes yarn@1.22.22 install --frozen-lockfile
    fi
fi

# With cached config, artisan and the tests would use another database.
run php artisan config:clear
grep -q '^APP_KEY=.' .env || run php artisan key:generate --force
if ! grep -q '^DB_CONNECTION=sqlite' .env || grep -q '^DB_DATABASE=.' .env; then
    echo "Left the database alone: .env names another one than database/database.sqlite."
elif [ ! -s database/database.sqlite ]; then
    touch database/database.sqlite
    run php artisan migrate --seed --force
    run php artisan vat:refresh --skip-download # the seeder leaves out the past rate changes
fi

run npx vite build

echo "Ready: $here"
