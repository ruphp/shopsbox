#!/usr/bin/env bash
set -Eeuo pipefail
main_pid=$BASHPID
umask 077
stage=${1:?Stage required}
commit=${2:?Commit required}
mode=${3:---check}
intro=${4:-0}
base=cdef7d205715846e87f3d7fd97edad09433cd4b7
[[ "$commit" =~ ^[a-f0-9]{40}$ ]] && [[ "$intro" =~ ^[1-9][0-9]*$ ]]
case "$mode" in --check|--apply|--rollback) ;; *) exit 1 ;; esac
test "$stage" = "/root/shopsbox-help-${commit:0:12}"
test -d "$stage" && test ! -L "$stage"
root=/srv/apps/shopsbox
app="$root/backend"
repo=/srv/repos/shopsbox.git
backup="$stage/cutover-backup"
flag="$app/var/editor-maintenance.flag"
envfile="$app/.env.prod.local"
g() { git --git-dir="$repo" "$@"; }
console() { docker compose -p projects -f /srv/apps/compose.json run --rm --no-deps -T --user www-data --workdir /var/www/shopsbox/backend --entrypoint php shopsbox bin/console "$@" --env=prod --no-debug --no-interaction; }
phase() { printf '%s\n' "$1" > "$stage/cutover-phase"; }
public_status() { curl -sS --connect-timeout 3 --max-time 20 --resolve "$1:443:127.0.0.1" -o /dev/null -w '%{http_code}' "https://$1$2"; }
maintenance_health() {
    local attempt
    for attempt in {1..8}; do
        if test "$(public_status shopsbox.ru /)" = 503 && test "$(public_status demo-store.shopsbox.ru /products)" = 503; then return 0; fi
        sleep 1
    done
    return 1
}
internal_health() {
    local attempt
    for attempt in {1..8}; do
        if test "$(curl -sS --connect-timeout 2 --max-time 10 -H 'Host: shopsbox.ru' -o /dev/null -w '%{http_code}' http://127.0.0.1:8082/)" = 200 && test "$(curl -sS --connect-timeout 2 --max-time 10 -H 'Host: demo-store.shopsbox.ru' -o /dev/null -w '%{http_code}' http://127.0.0.1:8082/products)" = 200; then return 0; fi
        sleep 1
    done
    return 1
}
known_runtime() {
    local file
    while IFS= read -r file; do
        help_file_path "$root" "$file" || return 1
        if test -f "$root/$file"; then
            if g show "$commit:$file" | cmp -s - "$root/$file"; then continue; fi
            g cat-file -e "$base:$file" 2>/dev/null || return 1
            g show "$base:$file" | cmp -s - "$root/$file" || return 1
        else grep -Fxq "$file" "$backup/new.txt" || return 1; fi
    done < "$stage/runtime.txt"
}
rollback_code() {
    trap - ERR INT TERM
    local current
    current=$(g rev-parse refs/heads/production)
    test "$current" = "$base" || test "$current" = "$commit" || return 1
    phase rolling-back || return 1
    touch "$flag" || return 1
    maintenance_health || return 1
    docker stop --time 65 projects-shopsbox-1 >/dev/null || return 1
    if test -e "$envfile" || test -L "$envfile"; then
        test ! -L "$envfile" && cmp "$stage/help.env" "$envfile" || return 1
        rm -- "$envfile" || return 1
    fi
    if test -f "$backup/complete"; then
        (cd "$backup" && sha256sum -c SHA256SUMS) || return 1
        known_runtime || return 1
        help_restore_files "$root" "$backup" "$stage" || return 1
        cp "$backup/deployed-release.json" "$app/var/deployed-release.json" || return 1
    elif test "${code_touched:-0}" = 1; then return 1; fi
    console cache:clear || return 1
    docker start projects-shopsbox-1 >/dev/null || return 1
    internal_health || return 1
    (cd "$app" && sha256sum -c "$stage/protected.sha256") || return 1
    if test "$current" = "$commit"; then g update-ref refs/heads/production "$base" "$commit" || return 1; fi
    phase rolled-back || return 1
    rm -f -- "$flag" || return 1
    test "$(public_status shopsbox.ru /)" = 200 || { touch "$flag"; return 1; }
    test "$(public_status demo-store.shopsbox.ru /products)" = 200 || { touch "$flag"; return 1; }
    echo 'PASS help code/flags rolled back; provider/history data retained; no database restoration'
}
failure() {
    local status=$?
    test "$status" != 0 || status=1
    if test "$BASHPID" != "$main_pid"; then exit "$status"; fi
    if ! rollback_code; then touch "$flag"; echo "Recovery incomplete; maintenance retained: $stage" >&2; fi
    exit "$status"
}
exec 9>"$app/var/shopsbox-git-deploy.lock"
flock -n 9
if test "$mode" != --rollback; then
    SHOPSBOX_RELEASE_LOCK_HELD=1 bash "$stage/prepare.sh" "$stage" "$commit" --check
fi
g show "$commit:ops/releases/deploy-owner-help.sh" | cmp -s - "${BASH_SOURCE[0]}"
test "$(g rev-parse "refs/heads/staged-owner-help-${commit:0:12}")" = "$commit"
if test ! -e "$stage/source"; then mkdir "$stage/source"; g archive "$commit" | tar -x -C "$stage/source"; fi
for file in ops/releases/owner-help-files.sh ops/releases/verify-owner-help.php; do g show "$commit:$file" | cmp -s - "$stage/source/$file"; done
source "$stage/source/ops/releases/owner-help-files.sh"
while IFS= read -r file; do g show "$commit:$file" | cmp -s - "$stage/source/$file"; done < "$stage/runtime.txt"
test "$(docker inspect projects-shopsbox-1 --format '{{.Config.StopSignal}}')" = SIGQUIT
nginx -t
test "$(grep -Fxc ' include /etc/nginx/snippets/shopsbox-editor-maintenance.conf;' /etc/nginx/sites-available/shopsbox-recovery)" = 1
test ! -L "$flag"
printf 'SHOPSBOX_HELP_PUBLIC_KEY=14\nSHOPSBOX_HELP_INTRO_TOUR_ID=%s\nSHOPSBOX_HELP_HISTORY_ENABLED=1\n' "$intro" > "$stage/help.env"
if test "$mode" = --rollback; then test -f "$backup/complete"; rollback_code; exit; fi
docker exec -u www-data projects-shopsbox-1 php -r '$p="/var/www/shopsbox/backend/var/private/sitewidget-help-token";if(!is_file($p)||is_link($p)||!is_readable($p)||!preg_match("/^[a-f0-9]{64}$/D",file_get_contents($p)))exit(1);echo "PASS private gateway credential readable\n";'
if test "$mode" = --check; then echo 'PASS cutover preflight; no runtime/configuration/service changes'; exit; fi
test -f "$stage/backup/metadata.json" && test -f "$stage/backup/SHA256SUMS"
(cd "$stage/backup" && sha256sum -c SHA256SUMS)
test ! -e "$backup"
test "$(docker inspect projects-shopsbox-1 --format '{{.State.Running}}')" = true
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
code_touched=1
help_write_files "$root" "$stage/source" "$stage/runtime.txt"; phase installed
install -m 640 -o root -g 33 "$stage/help.env" "$stage/help.env.ready"
ln "$stage/help.env.ready" "$envfile"
console cache:clear
console lint:container
console lint:twig templates/tenant
test "$(docker exec projects-postgres-1 psql -XAtq -U postgres -d shopsbox -c 'SELECT count(*) FROM doctrine_migration_versions')" = 42
install -d -m 755 "$app/var/releases/help-${commit:0:12}"
install -m 644 "$stage/source/ops/releases/verify-owner-help.php" "$app/var/releases/help-${commit:0:12}/verify.php"
docker start projects-shopsbox-1 >/dev/null; phase verifying
docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php "var/releases/help-${commit:0:12}/verify.php"
internal_health
while IFS= read -r file; do cmp "$stage/source/$file" "$root/$file"; done < "$stage/runtime.txt"
(cd "$app" && sha256sum -c "$stage/protected.sha256")
g update-ref refs/heads/production "$commit" "$base"
printf '{"commit":"%s","baseline":"%s","published_at":"%s","schema_versions":42,"help_key":14,"help_intro":%s,"account_history":true}\n' "$commit" "$base" "$(date -u +%FT%TZ)" "$intro" > "$app/var/deployed-release.json"
chmod 644 "$app/var/deployed-release.json"
phase ready
rm -- "$flag"
test "$(public_status shopsbox.ru /)" = 200
test "$(public_status demo-store.shopsbox.ru /products)" = 200
phase published
trap - ERR INT TERM
echo "PASS exact help release $commit; account history active; no ShopsBox migrations or business writes"
