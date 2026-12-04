#!/usr/bin/env bash
set -Eeuo pipefail
main_pid=$BASHPID
umask 077
stage=${1:?Stage required}
commit=${2:?Commit required}
mode=${3:---check}
base=fb950d3329c6fc8b67e5a8419408f0ac95bc633c
[[ "$commit" =~ ^[a-f0-9]{40}$ ]]
test "$stage" = "/root/shopsbox-landing-${commit:0:12}"
test -d "$stage" && test ! -L "$stage"
case "$mode" in --check|--backup|--apply|--rollback) ;; *) exit 1 ;; esac
root=/srv/apps/shopsbox
app="$root/backend"
repo=/srv/repos/shopsbox.git
backup="$stage/backup"
g() { git --git-dir="$repo" "$@"; }
console() { docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php bin/console "$@" --env=prod --no-debug --no-interaction; }
check_tree() {
    local expected=$1 file count=0
    while IFS= read -r file; do
        test "$file" != backend/config/services_test.yaml || continue
        test -f "$root/$file" && test ! -L "$root/$file"
        g show "$expected:$file" | cmp -s - "$root/$file"
        count=$((count+1))
    done < <(g ls-tree -r --name-only "$expected" -- backend/src backend/templates backend/config backend/public backend/migrations)
    echo "PASS $count exact runtime files"
}
publish() {
    local source=$1 file=$2 parent="$root/${2%/*}" tmp
    test -d "$parent" && test ! -L "$parent" && test ! -L "$root/$file"
    tmp=$(mktemp "$parent/.landing-release.XXXXXXXX")
    install -m 644 "$source" "$tmp"
    mv -fT -- "$tmp" "$root/$file"
    cmp "$source" "$root/$file"
}
rollback() {
    trap - ERR INT TERM
    local file current
    current=$(g rev-parse refs/heads/production)
    test "$current" = "$base" || test "$current" = "$commit" || return 1
    (cd "$backup" && sha256sum -c SHA256SUMS) || return 1
    for file in backend/templates/site/home.html.twig backend/public/assets/site/shopsbox-landing-hero.css; do
        if ! g show "$commit:$file" | cmp -s - "$root/$file"; then g show "$base:$file" | cmp -s - "$root/$file" || return 1; fi
    done
    for file in backend/templates/site/home.html.twig backend/public/assets/site/shopsbox-landing-hero.css; do publish "$backup/source/$file" "$file" || return 1; done
    console cache:clear || return 1
    cp "$backup/deployed-release.json" "$app/var/deployed-release.json" || return 1
    if test "$current" = "$commit"; then g update-ref refs/heads/production "$base" "$commit" || return 1; fi
    check_tree "$base" || return 1
    echo 'PASS source-only rollback; versioned image assets retained for cached clients; no database/env/service changes'
}
failure() {
    local status=$?
    test "$status" != 0 || status=1
    if test "$BASHPID" != "$main_pid"; then exit "$status"; fi
    rollback || echo 'Rollback incomplete: inspect release stage' >&2
    exit "$status"
}
exec 9>"$app/var/shopsbox-git-deploy.lock"
flock -n 9
g bundle verify "$stage/release.bundle"
g fetch --no-tags "$stage/release.bundle" "refs/heads/firstAfterRuphp/landing-builder-refresh-20261204:refs/heads/staged-landing-${commit:0:12}"
test "$(g rev-parse "refs/heads/staged-landing-${commit:0:12}")" = "$commit"
g merge-base --is-ancestor "$base" "$commit"
g show "$commit:ops/releases/deploy-landing-builder.sh" | cmp -s - "${BASH_SOURCE[0]}"
printf '%s\n' backend/public/assets/site/shopsbox-builder-structure-20261204.jpg backend/public/assets/site/shopsbox-builder-style-20261204.jpg backend/public/assets/site/shopsbox-landing-hero.css backend/templates/site/home.html.twig > "$stage/runtime.txt"
g diff --name-only "$base" "$commit" -- backend/src backend/templates backend/config backend/public backend/migrations | LC_ALL=C sort > "$stage/actual.txt"
LC_ALL=C sort "$stage/runtime.txt" > "$stage/expected.txt"
cmp "$stage/actual.txt" "$stage/expected.txt"
if test ! -e "$stage/source"; then mkdir "$stage/source"; g archive "$commit" | tar -x -C "$stage/source"; fi
while IFS= read -r file; do
    test ! -L "$stage/source/$file"
    g show "$commit:$file" | cmp -s - "$stage/source/$file"
done < "$stage/runtime.txt"
if test "$mode" = --rollback; then rollback; exit; fi
test "$(g rev-parse refs/heads/production)" = "$base"
test ! -e "$app/var/editor-maintenance.flag"
test "$(docker inspect projects-shopsbox-1 --format '{{.State.Running}}')" = true
check_tree "$base"
for file in backend/public/assets/site/shopsbox-builder-structure-20261204.jpg backend/public/assets/site/shopsbox-builder-style-20261204.jpg; do
    test ! -L "$root/$file"
    if test -e "$root/$file"; then g show "$commit:$file" | cmp -s - "$root/$file"; fi
done
test "$(docker exec projects-postgres-1 psql -XAtq -U postgres -d shopsbox -c 'SELECT count(*) FROM doctrine_migration_versions')" = 42
if test "$mode" = --check; then echo 'PASS four-file landing preflight; no app changes'; exit; fi
if test "$mode" = --backup; then
    test ! -e "$backup"
    mkdir -m 700 "$backup"
    for file in backend/templates/site/home.html.twig backend/public/assets/site/shopsbox-landing-hero.css; do
        mkdir -p "$backup/source/${file%/*}"; cp -p "$root/$file" "$backup/source/$file"
    done
    cp "$app/var/deployed-release.json" "$backup/"
    sha256sum "$app/.env.local" "$app/.env.prod.local" "$app/var/private/sitewidget-help-token" "$app/var/private/service-information.json" > "$backup/protected.sha256"
    docker exec projects-postgres-1 pg_dump -U postgres -d shopsbox -Fc > "$backup/shopsbox-before.dump"
    docker exec -i projects-postgres-1 pg_restore --list < "$backup/shopsbox-before.dump" > "$backup/restore-list.txt"
    test -s "$backup/restore-list.txt"
    (cd "$backup" && sha256sum source/backend/templates/site/home.html.twig source/backend/public/assets/site/shopsbox-landing-hero.css deployed-release.json shopsbox-before.dump protected.sha256 > SHA256SUMS && sha256sum -c SHA256SUMS)
    tar -czf "$stage/backup.tar.gz" -C "$stage" backup
    (cd "$stage" && sha256sum backup.tar.gz > backup.tar.gz.sha256)
    echo 'PASS protected source/database backup; no app changes'; exit
fi
test -f "$stage/backup-download-verified"
(cd "$backup" && sha256sum -c SHA256SUMS)
sha256sum -c "$backup/protected.sha256" >/dev/null
trap failure ERR INT TERM
# Publish immutable assets before the template references them.
while IFS= read -r file; do publish "$stage/source/$file" "$file"; done < "$stage/runtime.txt"
console lint:twig templates/site
console cache:clear
check_tree "$commit"
sha256sum -c "$backup/protected.sha256" >/dev/null
for host in shopsbox.ru demo-store.shopsbox.ru; do
    test "$(curl -fsS --connect-timeout 3 --max-time 20 --resolve "$host:443:127.0.0.1" -A ShopsBox-landing-release-bot/1.0 -o /dev/null -w '%{http_code}' "https://$host/")" = 200
done
curl -fsS --connect-timeout 3 --max-time 20 --resolve shopsbox.ru:443:127.0.0.1 -A ShopsBox-landing-release-bot/1.0 https://shopsbox.ru/ > "$stage/published.html"
grep -Fq 'shopsbox-builder-structure-20261204.jpg' "$stage/published.html"
grep -Fq 'shopsbox-builder-style-20261204.jpg' "$stage/published.html"
g update-ref refs/heads/production "$commit" "$base"
python3 - "$app/var/deployed-release.json" "$commit" "$base" <<'PY'
import json,sys,datetime
file,commit,base=sys.argv[1:]
with open(file) as stream: data=json.load(stream)
data.update(commit=commit,baseline=base,published_at=datetime.datetime.now(datetime.timezone.utc).strftime('%Y-%m-%dT%H:%M:%SZ'),landing_builder_refresh=True)
with open(file,'w') as stream:json.dump(data,stream);stream.write('\n')
PY
chmod 644 "$app/var/deployed-release.json"
trap - ERR INT TERM
echo "PASS exact four-file landing release $commit; account help retained; no migrations/restarts/env/business writes"
