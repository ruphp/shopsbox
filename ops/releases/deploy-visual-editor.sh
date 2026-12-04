#!/usr/bin/env bash
set -Eeuo pipefail
main_pid=$BASHPID
umask 077
stage=${1:?Stage required}
commit=${2:?Commit required}
mode=${3:---check}
base=eec6ebfe9904d7b11ac94d1f48c5264024f0376e
[[ "$commit" =~ ^[a-f0-9]{40}$ ]]
case "$mode" in --check|--apply|--rollback) ;; *) exit 1 ;; esac
test "$stage" = "/root/shopsbox-editor-${commit:0:12}"
test -d "$stage" && test ! -L "$stage"
root=/srv/apps/shopsbox
app="$root/backend"
repo=/srv/repos/shopsbox.git
backup="$stage/cutover-backup"
flag="$app/var/editor-maintenance.flag"
vhost=/etc/nginx/sites-available/shopsbox-recovery
snippet=/etc/nginx/snippets/shopsbox-editor-maintenance.conf
nginx_base=7f80d491d2f81acdf9ddf9be4dbcffb5dac8ca4ffe7c035fc0cfb762a00a1ed6
g() { git --git-dir="$repo" "$@"; }
console() { docker compose -p projects -f /srv/apps/compose.json run --rm --no-deps -T --user www-data --workdir /var/www/shopsbox/backend --env 'PGOPTIONS=-c lock_timeout=10s -c statement_timeout=60s' --entrypoint php shopsbox bin/console "$@" --env=prod --no-debug --no-interaction; }
php_verify() { docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php "$@"; }
phase() { printf '%s\n' "$1" > "$stage/cutover-phase"; }
internal_health() {
    local host path status attempt healthy
    for attempt in {1..8}; do
        healthy=1
        for host in shopsbox.ru demo-store.shopsbox.ru; do
            path=/; test "$host" = shopsbox.ru || path=/products
            status=$(curl -sS --connect-timeout 1 --max-time 5 -H "Host: $host" -o "$stage/health-${host}.html" -w '%{http_code}' "http://127.0.0.1:8082$path") || status=000
            test "$status" = 200 || healthy=0
        done
        test "$healthy" = 0 || return 0
        sleep 1
    done
    return 1
}
public_status() {
    curl -sS --connect-timeout 5 --max-time 30 --resolve "$1:443:127.0.0.1" -o /dev/null -w '%{http_code}' "https://$1$2"
}
maintenance_health() {
    local attempt primary storefront
    for attempt in {1..8}; do
        primary=$(public_status shopsbox.ru /) || primary=000
        storefront=$(public_status demo-store.shopsbox.ru /products) || storefront=000
        if test "$primary" = 503 && test "$storefront" = 503; then return 0; fi
        sleep 1
    done
    echo "Maintenance not ready: platform=$primary storefront=$storefront" >&2
    return 1
}
nginx_check() {
    test ! -L "$vhost" && test ! -L "$snippet"
    awk '$0 != " include /etc/nginx/snippets/shopsbox-editor-maintenance.conf;" {print}' "$vhost" > "$stage/nginx-unmanaged.conf"
    test "$(sha256sum "$stage/nginx-unmanaged.conf" | cut -d' ' -f1)" = "$nginx_base"
    test "$(grep -Fxc ' root /srv/apps/shopsbox/backend/public;' "$vhost")" = 1
    test "$(grep -Fc ' include /etc/nginx/snippets/shopsbox-editor-maintenance.conf;' "$vhost")" -le 1
    if test -e "$snippet"; then cmp "$stage/source/ops/releases/visual-editor-maintenance.conf" "$snippet"; fi
    nginx -t
}
nginx_install() {
    cp "$vhost" "$stage/nginx-before.conf"
    if ! grep -Fxq ' include /etc/nginx/snippets/shopsbox-editor-maintenance.conf;' "$vhost"; then
        awk '{print; if ($0 == " root /srv/apps/shopsbox/backend/public;") print " include /etc/nginx/snippets/shopsbox-editor-maintenance.conf;"}' "$vhost" > "$stage/nginx-maintained.conf"
        install -m 644 "$stage/source/ops/releases/visual-editor-maintenance.conf" "$snippet"
        install -m 644 "$stage/nginx-maintained.conf" "$vhost"
        if ! nginx -t || ! systemctl reload nginx; then
            install -m 644 "$stage/nginx-before.conf" "$vhost"
            nginx -t && systemctl reload nginx
            return 1
        fi
    fi
}
known_runtime() {
    local file
    while IFS= read -r file; do
        editor_file_path "$root" "$file" || return 1
        if test -f "$root/$file"; then
            if g show "$commit:$file" | cmp -s - "$root/$file"; then continue; fi
            g cat-file -e "$base:$file" 2>/dev/null || return 1
            g show "$base:$file" | cmp -s - "$root/$file" || return 1
        else
            grep -Fxq "$file" "$backup/new.txt" || return 1
        fi
    done < "$stage/runtime.txt"
}
rollback_code() {
    trap - ERR INT TERM
    local current
    current=$(g rev-parse refs/heads/production)
    test "$current" = "$base" || test "$current" = "$commit" || return 1
    phase rolling-back || return 1
    touch "$flag" || return 1
    test "$(public_status shopsbox.ru /)" = 503 || return 1
    test "$(public_status demo-store.shopsbox.ru /products)" = 503 || return 1
    docker stop --time 65 projects-shopsbox-1 >/dev/null || return 1
    if test -f "$backup/complete"; then
        (cd "$backup" && sha256sum -c SHA256SUMS) || return 1
        known_runtime || return 1
        editor_restore_files "$root" "$backup" "$stage" || return 1
        cp "$backup/deployed-release.json" "$app/var/deployed-release.json" || return 1
    elif test "${code_touched:-0}" = 1; then
        echo 'Incomplete backup; maintenance remains active for manual recovery' >&2; return 1
    fi
    console cache:clear || return 1
    docker start projects-shopsbox-1 >/dev/null || return 1
    internal_health || return 1
    (cd "$app" && sha256sum -c "$stage/protected.sha256") || return 1
    if test "$current" = "$commit"; then g update-ref refs/heads/production "$base" "$commit" || return 1; fi
    phase rolled-back || return 1
    printf '{"code":"%s","schema_retained":true,"at":"%s"}\n' "$base" "$(date -u +%FT%TZ)" > "$stage/rollback.json" || return 1
    rm -f -- "$flag" || return 1
    test "$(public_status shopsbox.ru /)" = 200 || { touch "$flag"; return 1; }
    test "$(public_status demo-store.shopsbox.ru /products)" = 200 || { touch "$flag"; return 1; }
    printf 'PASS old code restored; additive database changes retained; no database restore or down migrations\n'
}
failure() {
    local status=$?
    test "$status" != 0 || status=1
    if test "$BASHPID" != "$main_pid"; then exit "$status"; fi
    if ! rollback_code; then touch "$flag"; echo "Recovery incomplete; maintenance retained. Inspect $stage" >&2; fi
    exit "$status"
}

test "$(docker inspect projects-shopsbox-1 --format '{{.Config.StopSignal}}')" = SIGQUIT
test "$(docker inspect projects-shopsbox-1 --format '{{index .Config.Labels "com.docker.compose.service"}}')" = shopsbox
exec 9>"$app/var/shopsbox-git-deploy.lock"
flock -n 9
if test "$mode" != --rollback; then
    test ! -e "$flag"
    SHOPSBOX_RELEASE_LOCK_HELD=1 bash "$stage/prepare.sh" "$stage" "$commit" --check
fi
g show "$commit:ops/releases/deploy-visual-editor.sh" | cmp -s - "${BASH_SOURCE[0]}"
test "$(g rev-parse "refs/heads/staged-visual-editor-${commit:0:12}")" = "$commit"
test ! -e "$stage/source" || test -d "$stage/source"
if test ! -e "$stage/source"; then mkdir "$stage/source"; g archive "$commit" | tar -x -C "$stage/source"; fi
while IFS= read -r file; do g show "$commit:$file" | cmp -s - "$stage/source/$file"; done < "$stage/runtime.txt"
for file in ops/releases/visual-editor-files.sh ops/releases/visual-editor-maintenance.conf ops/releases/verify-commerce-templates.php; do
    g show "$commit:$file" | cmp -s - "$stage/source/$file"
done
source "$stage/source/ops/releases/visual-editor-files.sh"
nginx_check
if test "$mode" = --check; then echo 'PASS cutover prerequisites; no maintenance, runtime, schema or service changes'; exit; fi
if test "$mode" = --rollback; then test -f "$backup/complete"; rollback_code; exit; fi
test ! -e "$backup"
test "$(g rev-parse refs/heads/production)" = "$base"
test "$(docker inspect projects-shopsbox-1 --format '{{.State.Running}}')" = true
nginx_install
trap failure ERR INT TERM
touch "$flag"; phase maintenance
maintenance_health
docker stop --time 65 projects-shopsbox-1 >/dev/null; phase stopped
mkdir -m 700 "$backup"
cp "$stage/existing.txt" "$stage/new.txt" "$app/var/deployed-release.json" "$backup/"
tar -czf "$backup/original-files.tar.gz" -C "$root" -T "$stage/existing.txt"
docker exec projects-postgres-1 pg_dump -U postgres -d shopsbox -Fc > "$backup/shopsbox-before.dump"
docker exec -i projects-postgres-1 pg_restore --list < "$backup/shopsbox-before.dump" > "$backup/restore-list.txt"
test -s "$backup/restore-list.txt"
(cd "$backup" && sha256sum original-files.tar.gz shopsbox-before.dump deployed-release.json existing.txt new.txt > SHA256SUMS && sha256sum -c SHA256SUMS)
touch "$backup/complete"; phase backup-complete
code_touched=1; phase installing
editor_write_files "$root" "$stage/source" "$stage/runtime.txt"
phase migrating
console doctrine:migrations:migrate
test "$(docker exec projects-postgres-1 psql -XAtq -U postgres -d shopsbox -c 'SELECT count(*) FROM doctrine_migration_versions')" = 42
console cache:clear
console lint:container
console lint:twig templates/tenant templates/storefront
install -d -m 755 "$app/var/releases/editor-${commit:0:12}"
install -m 644 "$stage/source/ops/releases/verify-commerce-templates.php" "$app/var/releases/editor-${commit:0:12}/verify.php"
docker start projects-shopsbox-1 >/dev/null; phase verifying
php_verify "var/releases/editor-${commit:0:12}/verify.php"
internal_health
while IFS= read -r file; do cmp "$stage/source/$file" "$root/$file"; done < "$stage/runtime.txt"
(cd "$app" && sha256sum -c "$stage/protected.sha256")
g update-ref refs/heads/production "$commit" "$base"
printf '{"commit":"%s","baseline":"%s","published_at":"%s","schema_versions":42}\n' "$commit" "$base" "$(date -u +%FT%TZ)" > "$app/var/deployed-release.json"
chmod 644 "$app/var/deployed-release.json"
phase ready
rm -f -- "$flag"
test "$(public_status shopsbox.ru /)" = 200
test "$(public_status demo-store.shopsbox.ru /products)" = 200
phase published
trap - ERR INT TERM
echo "PASS exact visual editor release $commit; maintenance ended; source/database rollback snapshot retained"
