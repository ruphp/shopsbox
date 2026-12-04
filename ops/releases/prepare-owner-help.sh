#!/usr/bin/env bash
set -Eeuo pipefail
umask 077
stage=${1:?Stage required}
commit=${2:?Commit required}
mode=${3:---check}
base=cdef7d205715846e87f3d7fd97edad09433cd4b7
[[ "$commit" =~ ^[a-f0-9]{40}$ ]]
test "$mode" = --check || test "$mode" = --backup
test "$stage" = "/root/shopsbox-help-${commit:0:12}"
test -d "$stage" && test ! -L "$stage"
root=/srv/apps/shopsbox
app="$root/backend"
repo=/srv/repos/shopsbox.git
backup="$stage/backup"
g() { git --git-dir="$repo" "$@"; }
if test "${SHOPSBOX_RELEASE_LOCK_HELD:-0}" = 1; then
    test "$(readlink -f "/proc/$$/fd/9")" = "$(readlink -f "$app/var/shopsbox-git-deploy.lock")"
else
    exec 9>"$app/var/shopsbox-git-deploy.lock"
fi
flock -n 9
test "$(g rev-parse refs/heads/production)" = "$base"
test ! -e "$app/var/editor-maintenance.flag"
test ! -e "$app/.env.prod.local" && test ! -L "$app/.env.prod.local"
test ! -e "$app/.env.local.php"
test "$(docker exec projects-shopsbox-1 php -r 'echo json_decode(file_get_contents("/var/www/shopsbox/backend/var/deployed-release.json"),true,512,JSON_THROW_ON_ERROR)["commit"];')" = "$base"
g bundle verify "$stage/release.bundle"
ref="refs/heads/staged-owner-help-${commit:0:12}"
g fetch --no-tags "$stage/release.bundle" "refs/heads/firstAfterRuphp/owner-help-tours-20261204:$ref"
test "$(g rev-parse "$ref")" = "$commit"
g merge-base --is-ancestor "$base" "$commit"
g show "$commit:ops/releases/prepare-owner-help.sh" | cmp -s - "${BASH_SOURCE[0]}"
g show "$commit:ops/releases/owner-help-files.txt" > "$stage/runtime.txt"
test "$(wc -l < "$stage/runtime.txt")" = 31
test "$(sort -u "$stage/runtime.txt" | wc -l)" = 31
: > "$stage/existing.txt"; : > "$stage/new.txt"
g diff --name-only "$base" "$commit" > "$stage/changed.txt"
while IFS= read -r file; do
    if grep -Fxq "$file" "$stage/runtime.txt"; then
        case "$file" in backend/src/Sales/*|backend/templates/site/*|backend/public/assets/site/*|backend/public/assets/brand/*|*..*) exit 1 ;; esac
        case "$file" in backend/src/System/*|backend/templates/tenant/*|backend/public/assets/*|backend/config/services.yaml|backend/config/packages/twig.yaml) ;; *) exit 1 ;; esac
        test "$(g ls-tree "$commit" -- "$file" | awk '{print $1}')" = 100644
        if g cat-file -e "$base:$file" 2>/dev/null; then
            test ! -L "$root/$file"
            g show "$base:$file" | cmp -s - "$root/$file"
            echo "$file" >> "$stage/existing.txt"
        else
            test ! -e "$root/$file" && test ! -L "$root/$file"
            echo "$file" >> "$stage/new.txt"
        fi
    else
        case "$file" in backend/tests/*|docs/product/13-visual-builder.md|ops/releases/*) ;; *) echo "Unexpected release path: $file" >&2; exit 1 ;; esac
    fi
done < "$stage/changed.txt"
test "$(( $(wc -l < "$stage/existing.txt") + $(wc -l < "$stage/new.txt") ))" = 31
checked=0
while IFS= read -r file; do
    test "$file" != backend/config/services_test.yaml || continue
    test -f "$root/$file" && test ! -L "$root/$file"
    g show "$base:$file" | cmp -s - "$root/$file"
    checked=$((checked+1))
done < <(g ls-tree -r --name-only "$base" -- backend/src backend/templates backend/config backend/public backend/migrations)
test "$checked" = 572
g ls-tree -r --name-only "$base" -- backend/migrations | sed -n 's@^backend/migrations/\(Version[0-9]*\)\.php$@DoctrineMigrations\\\1@p' | sort > "$stage/expected-migrations.txt"
docker exec projects-postgres-1 psql -XAtq -U postgres -d shopsbox -c 'SELECT version FROM doctrine_migration_versions ORDER BY version' > "$stage/actual-migrations.txt"
test "$(wc -l < "$stage/expected-migrations.txt")" = 42
cmp "$stage/expected-migrations.txt" "$stage/actual-migrations.txt"
g show "$commit:backend/public/assets/vendor/sitewidget-help-v1.manifest.json" | docker exec -i projects-shopsbox-1 php -r '$m=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);if(($m["capabilities"]["accountHistory"]??false)!==true)exit(1);'
cd "$app"
find src/Sales templates/site public/assets/site public/assets/brand -type f -print0 | sort -z | xargs -0 sha256sum > "$stage/protected.sha256"
sha256sum templates/base.html.twig var/private/service-information.json .env.local >> "$stage/protected.sha256"
printf 'PASS exact 31-file help release; 572 baseline files and 42 migrations match; account SDK required; no runtime/configuration/service changes\n'
if test "$mode" = --backup; then
    test ! -e "$backup"
    mkdir -m 700 "$backup"
    cp "$stage/runtime.txt" "$stage/existing.txt" "$stage/new.txt" "$stage/protected.sha256" "$backup/"
    cp var/deployed-release.json "$backup/"
    g bundle create "$backup/production.bundle" refs/heads/production
    tar -czf "$backup/original-files.tar.gz" -C "$root" -T "$stage/existing.txt"
    docker exec projects-postgres-1 pg_dump -U postgres -d shopsbox -Fc > "$backup/shopsbox-before.dump"
    docker exec -i projects-postgres-1 pg_restore --list < "$backup/shopsbox-before.dump" > "$backup/restore-list.txt"
    tar -tzf "$backup/original-files.tar.gz" > "$backup/source-list.txt"
    test -s "$backup/restore-list.txt" && test -s "$backup/source-list.txt"
    printf '{"base":"%s","candidate":"%s","at":"%s","schema_versions":42,"applied":false}\n' "$base" "$commit" "$(date -u +%FT%TZ)" > "$backup/metadata.json"
    sha256sum -c "$stage/protected.sha256" > "$backup/protected-verified.txt"
    cd "$backup"
    sha256sum production.bundle original-files.tar.gz shopsbox-before.dump metadata.json > SHA256SUMS
    sha256sum -c SHA256SUMS
    cd "$stage"
    tar -czf release-backup.tar.gz backup
    sha256sum release-backup.tar.gz > release-backup.tar.gz.sha256
    echo 'PASS source/database rollback snapshot; no new Shop schema, flags, credentials or service changes'
fi
