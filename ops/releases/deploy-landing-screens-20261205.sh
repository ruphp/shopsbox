#!/usr/bin/env bash
set -Eeuo pipefail
main_pid=$BASHPID
umask 077
stage=${1:?stage} commit=${2:?commit} mode=${3:---check}
base=939bc43f33b969a473fff71523c4d702c699e35a
[[ "$commit" =~ ^[a-f0-9]{40}$ ]]
test "$stage" = "/root/shopsbox-screens-${commit:0:12}"
case "$mode" in --check|--backup|--apply) ;; *) exit 1;; esac
root=/srv/apps/shopsbox app=/srv/apps/shopsbox/backend repo=/srv/repos/shopsbox.git
backup="$stage/backup"
template=backend/templates/site/home.html.twig
g() { git --git-dir="$repo" "$@"; }
console() { docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php bin/console "$@" --env=prod --no-debug --no-interaction; }
check_tree() {
    local file count=0
    while IFS= read -r file;do
        test "$file" != backend/config/services_test.yaml || continue
        test -f "$root/$file" && test ! -L "$root/$file"
        g show "$1:$file" | cmp -s - "$root/$file";count=$((count+1))
    done < <(g ls-tree -r --name-only "$1" -- backend/src backend/templates backend/config backend/public backend/migrations backend/composer.json backend/composer.lock backend/symfony.lock)
    echo "PASS $count exact Git runtime files"
}
publish() {
    local file=$1 source=$2 tmp parent="$root/${1%/*}"
    test -d "$parent" && test ! -L "$parent" && test ! -L "$root/$file"
    tmp=$(mktemp "$parent/.screens.XXXXXXXX");install -m 644 "$source" "$tmp";mv -fT "$tmp" "$root/$file";cmp "$source" "$root/$file"
}
rollback() {
    trap - ERR INT TERM
    local current
    current=$(g rev-parse refs/heads/production)
    test "$current" = "$base" || test "$current" = "$commit" || return 1
    if ! cmp -s "$stage/source/$template" "$root/$template";then cmp -s "$backup/home.html.twig" "$root/$template" || return 1;fi
    publish "$template" "$backup/home.html.twig" || return 1
    console cache:clear || return 1
    cp "$backup/deployed-release.json" "$app/var/deployed-release.json" || return 1
    if test "$current" = "$commit";then g update-ref refs/heads/production "$base" "$commit" || return 1;fi
    echo 'PASS template rollback; immutable image assets retained; no database changes'
}
failure() { local code=$?;test "$code" != 0 || code=1;if test "$BASHPID" != "$main_pid";then exit "$code";fi;rollback || echo 'Rollback incomplete; inspect release stage' >&2;exit "$code"; }
exec 9>"$app/var/shopsbox-git-deploy.lock";flock -n 9
test "$(g rev-parse refs/heads/production)" = "$base"
test "$(g rev-parse refs/heads/staged-screens-${commit:0:12})" = "$commit"
g merge-base --is-ancestor "$base" "$commit"
g show "$commit:ops/releases/deploy-landing-screens-20261205.sh" | cmp -s - "${BASH_SOURCE[0]}"
printf '%s\n' backend/public/assets/site/shopsbox-builder-structure-20261205.jpg backend/public/assets/site/shopsbox-builder-style-20261205.jpg "$template" > "$stage/runtime.txt"
g diff --name-only "$base" "$commit" -- backend/src backend/templates backend/config backend/public backend/migrations | LC_ALL=C sort > "$stage/actual.txt"
LC_ALL=C sort "$stage/runtime.txt" > "$stage/expected.txt";cmp "$stage/actual.txt" "$stage/expected.txt"
if test ! -d "$stage/source";then mkdir "$stage/source";g archive "$commit" | tar -x -C "$stage/source";fi
while IFS= read -r file;do g show "$commit:$file" | cmp -s - "$stage/source/$file";done < "$stage/runtime.txt"
check_tree "$base"
for file in backend/public/assets/site/shopsbox-builder-structure-20261205.jpg backend/public/assets/site/shopsbox-builder-style-20261205.jpg;do
    test ! -L "$root/$file"
    if test -e "$root/$file";then g show "$commit:$file" | cmp -s - "$root/$file";fi
done
test ! -e "$app/var/editor-maintenance.flag"
test "$(docker exec projects-postgres-1 psql -XAtq -U postgres -d shopsbox -c 'SELECT count(*) FROM doctrine_migration_versions')" = 47
if test "$mode" = --check;then echo 'PASS three-file screenshot preflight';exit;fi
if test "$mode" = --backup;then
    test ! -e "$backup";mkdir -m 700 "$backup"
    cp -p "$root/$template" "$backup/home.html.twig";cp "$app/var/deployed-release.json" "$backup/deployed-release.json"
    sha256sum "$app/.env.local" "$app/.env.prod.local" "$app/var/private/sitewidget-help-token" "$app/var/private/service-information.json" > "$backup/protected.sha256"
    (cd "$backup";sha256sum home.html.twig deployed-release.json protected.sha256 > SHA256SUMS)
    tar -czf "$stage/backup.tar.gz" -C "$stage" backup
    (cd "$stage";sha256sum backup.tar.gz > backup.tar.gz.sha256)
    echo 'PASS source backup; no database/env/service changes';exit
fi
test -f "$stage/backup-download-verified"
(cd "$backup";sha256sum -c SHA256SUMS)
sha256sum -c "$backup/protected.sha256" >/dev/null
trap failure ERR INT TERM
while IFS= read -r file;do publish "$file" "$stage/source/$file";done < "$stage/runtime.txt"
console lint:twig templates/site
console cache:clear
check_tree "$commit"
sha256sum -c "$backup/protected.sha256" >/dev/null
for host in shopsbox.ru demo-store.shopsbox.ru;do
    test "$(curl -sS --connect-timeout 3 --max-time 20 --resolve "$host:443:127.0.0.1" -o /dev/null -w '%{http_code}' "https://$host/")" = 200
done
g update-ref refs/heads/production "$commit" "$base"
docker exec -i -u root -w /var/www/shopsbox/backend projects-shopsbox-1 php /dev/stdin "$commit" "$base" <<'PHP'
<?php
$path='var/deployed-release.json';$data=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
$data['commit']=$argv[1];$data['baseline']=$argv[2];$data['published_at']=gmdate('Y-m-d\TH:i:s\Z');$data['landing_builder_screens']='20261205';
$tmp=$path.'.screens-tmp';file_put_contents($tmp,json_encode($data,JSON_THROW_ON_ERROR)."\n");chmod($tmp,0644);rename($tmp,$path);
PHP
trap - ERR INT TERM
echo "PASS screenshot release $commit; schema47/help/email workers preserved; no restarts or business writes"
