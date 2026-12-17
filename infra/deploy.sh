#!/usr/bin/env bash
set -euo pipefail
umask 022

release_dir=$(cd -- "$(dirname -- "$0")/.." && pwd -P)
release=$(basename -- "$release_dir")
releases=$(dirname -- "$release_dir")
root=$(dirname -- "$releases")
shared="$root/shared"
php=/usr/bin/php8.5

if [[ $(basename -- "$releases") != releases || ! "$release" =~ ^[0-9]{14}-[0-9]+-[0-9]+$ ]]; then
    echo 'Run this script from an uploaded, timestamped release.' >&2
    exit 1
fi

exec 9>"$root/.deploy.lock"
flock -x 9

cd "$release_dir"
test -f vendor/autoload.php
test -f public/build/manifest.json
"$php" -r 'require "vendor/autoload.php";'

mkdir -p "$shared/storage/app/private/permissions/modules" "$shared/storage/app/public" \
    "$shared/storage/framework/"{cache/data,sessions,testing,views} "$shared/storage/logs"

if [[ ! -f "$shared/.env" ]]; then
    (
        umask 077
        sed -e 's/^APP_ENV=.*/APP_ENV=production/' \
            -e 's/^APP_DEBUG=.*/APP_DEBUG=false/' \
            -e 's|^APP_URL=.*|APP_URL=https://busara.sm.ke|' \
            -e 's/^LOG_LEVEL=.*/LOG_LEVEL=info/' \
            .env.example > "$shared/.env"
        printf '\nSESSION_SECURE_COOKIE=true\n' >> "$shared/.env"
        printf 'DB_DATABASE=%s\n' "$shared/database.sqlite" >> "$shared/.env"
    )
fi

(umask 077; touch "$shared/database.sqlite")
rsync -a storage/app/private/permissions/modules/ "$shared/storage/app/private/permissions/modules/"
rm -rf -- storage
ln -s "$shared/storage" storage
ln -s "$shared/.env" .env

if grep -qx 'APP_KEY=' "$shared/.env"; then
    "$php" artisan key:generate --force --no-interaction
fi

"$php" artisan migrate --force --no-interaction
"$php" artisan storage:link
"$php" artisan optimize

ln -sfn "$release_dir" "$root/.current-$release"
mv -Tf "$root/.current-$release" "$root/current"
"$php" artisan queue:restart

# Keep the active release and four previous successful releases.
touch "$release_dir/.deployed"
previous=0
while IFS= read -r deployed; do
    old_release=${deployed%/.deployed}
    if [[ "$old_release" == "$release_dir" ]]; then
        continue
    fi
    previous=$((previous + 1))
    if (( previous > 4 )); then
        rm -rf -- "$old_release"
    fi
done < <(find "$releases" -mindepth 2 -maxdepth 2 -name .deployed -type f | sort -r)
