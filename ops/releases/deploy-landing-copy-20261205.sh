#!/usr/bin/env bash
set -Eeuo pipefail
main_pid=$BASHPID
umask 077
stage=${1:?stage} commit=${2:?commit} mode=${3:---check}
base=f2874b6edb8d0c796cd58e966d7d9eda61f96a8f
[[ "$commit" =~ ^[a-f0-9]{40}$ ]]
test "$stage" = "/root/shopsbox-operations-copy-${commit:0:12}"
case "$mode" in --check|--backup|--apply) ;; *) exit 1;; esac
root=/srv/apps/shopsbox app=/srv/apps/shopsbox/backend repo=/srv/repos/shopsbox.git
file=backend/templates/site/home.html.twig
backup="$stage/backup"
g() { git --git-dir="$repo" "$@"; }
console() { docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php bin/console "$@" --env=prod --no-debug --no-interaction; }
tree() {
    local path count=0
    while IFS= read -r path;do
        test "$path" != backend/config/services_test.yaml || continue
        g show "$1:$path" | cmp -s - "$root/$path";count=$((count+1))
    done < <(g ls-tree -r --name-only "$1" -- backend/src backend/templates backend/config backend/public backend/migrations backend/composer.json backend/composer.lock backend/symfony.lock)
    test "$count" = 631;echo "PASS $count exact runtime files"
}
publish() { local tmp;tmp=$(mktemp "$root/backend/templates/site/.copy.XXXXXXXX");install -m644 "$1" "$tmp";mv -fT "$tmp" "$root/$file"; }
rollback() {
    trap - ERR INT TERM
    local current
    current=$(g rev-parse refs/heads/production);test "$current" = "$base" || test "$current" = "$commit" || return 1
    if ! cmp -s "$stage/home.html.twig" "$root/$file";then cmp -s "$backup/home.html.twig" "$root/$file" || return 1;fi
    publish "$backup/home.html.twig" || return 1;console cache:clear || return 1
    cp "$backup/deployed-release.json" "$app/var/deployed-release.json" || return 1
    if test "$current" = "$commit";then g update-ref refs/heads/production "$base" "$commit" || return 1;fi
    echo 'PASS landing text rollback; no business data changes'
}
failure() { local code=$?;test "$code" != 0 || code=1;if test "$BASHPID" != "$main_pid";then exit "$code";fi;rollback || echo 'Rollback incomplete; inspect stage' >&2;exit "$code"; }
exec 9>"$app/var/shopsbox-git-deploy.lock";flock -n 9
test "$(g rev-parse refs/heads/production)" = "$base"
test "$(g rev-parse refs/heads/staged-operations-copy-${commit:0:12})" = "$commit"
test "$(g diff --name-only "$base" "$commit" -- backend/src backend/templates backend/config backend/public backend/migrations)" = "$file"
g show "$commit:ops/releases/deploy-landing-copy-20261205.sh" | cmp -s - "${BASH_SOURCE[0]}"
g show "$commit:$file" > "$stage/home.html.twig"
test ! -L "$root/$file" && test ! -e "$app/var/editor-maintenance.flag"
tree "$base"
if test "$mode" = --check;then echo 'PASS template-only preflight';exit;fi
if test "$mode" = --backup;then
    test ! -e "$backup";mkdir -m700 "$backup"
    cp -p "$root/$file" "$backup/home.html.twig";cp "$app/var/deployed-release.json" "$backup/deployed-release.json"
    sha256sum "$app/.env.local" "$app/.env.prod.local" "$app/var/private/sitewidget-help-token" "$app/var/private/service-information.json" > "$backup/protected.sha256"
    (cd "$backup";sha256sum home.html.twig deployed-release.json protected.sha256 > SHA256SUMS)
    tar -czf "$stage/backup.tar.gz" -C "$stage" backup
    (cd "$stage";sha256sum backup.tar.gz > backup.tar.gz.sha256)
    echo 'PASS template backup';exit
fi
test -f "$stage/backup-download-verified"
(cd "$backup";sha256sum -c SHA256SUMS)
sha256sum -c "$backup/protected.sha256" >/dev/null
trap failure ERR INT TERM
publish "$stage/home.html.twig"
console lint:twig templates/site
console cache:clear
tree "$commit"
sha256sum -c "$backup/protected.sha256" >/dev/null
for host in shopsbox.ru demo-store.shopsbox.ru;do test "$(curl -sS --connect-timeout 3 --max-time 20 --resolve "$host:443:127.0.0.1" -o /dev/null -w '%{http_code}' "https://$host/")" = 200;done
g update-ref refs/heads/production "$commit" "$base"
docker exec -i -u root -w /var/www/shopsbox/backend projects-shopsbox-1 php /dev/stdin "$commit" "$base" <<'PHP'
<?php
$p='var/deployed-release.json';$d=json_decode(file_get_contents($p),true,512,JSON_THROW_ON_ERROR);$d['commit']=$argv[1];$d['baseline']=$argv[2];$d['published_at']=gmdate('Y-m-d\TH:i:s\Z');$d['landing_operations_copy']=true;
$t=$p.'.copy-tmp';file_put_contents($t,json_encode($d,JSON_THROW_ON_ERROR)."\n");chmod($t,0644);rename($t,$p);
PHP
trap - ERR INT TERM
echo "PASS landing copy release $commit; new screenshots, old SEO, schema47 and workers preserved"
