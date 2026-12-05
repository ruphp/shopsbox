#!/usr/bin/env bash
set -Eeuo pipefail
main_pid=$BASHPID
umask 077
stage=${1:?stage} commit=${2:?commit} mode=${3:---check}
base=7560801ca81a23f95188b19ce6aa6cd4d48ac86b
[[ "$commit" =~ ^[a-f0-9]{40}$ ]]
test "$stage" = "/root/shopsbox-catalog-actions-${commit:0:12}"
case "$mode" in --check|--backup|--apply) ;; *) exit 1;; esac
root=/srv/apps/shopsbox app=/srv/apps/shopsbox/backend repo=/srv/repos/shopsbox.git
file=backend/templates/tenant/products.html.twig
g() { git --git-dir="$repo" "$@"; }
console() { docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php bin/console "$@" --env=prod --no-debug --no-interaction; }
tree() {
    local path count=0
    while IFS= read -r path;do
        test "$path" != backend/config/services_test.yaml || continue
        g show "$1:$path" | cmp -s - "$root/$path";count=$((count+1))
    done < <(g ls-tree -r --name-only "$1" -- backend/src backend/templates backend/config backend/public backend/migrations backend/composer.json backend/composer.lock backend/symfony.lock)
    test "$count" = 634;echo "PASS $count exact runtime files"
}
publish() { local tmp;tmp=$(mktemp "$root/backend/templates/tenant/.actions.XXXXXXXX");install -m644 "$1" "$tmp";mv -fT "$tmp" "$root/$file"; }
rollback() {
    trap - ERR INT TERM
    local current
    current=$(g rev-parse refs/heads/production);test "$current" = "$base" || test "$current" = "$commit" || return 1
    cmp -s "$root/$file" "$stage/products.html.twig" || cmp -s "$root/$file" "$stage/backup/products.html.twig" || return 1
    publish "$stage/backup/products.html.twig" || return 1
    cp "$stage/backup/deployed-release.json" "$app/var/deployed-release.json" || return 1
    if test "$current" = "$commit";then g update-ref refs/heads/production "$base" "$commit" || return 1;fi
    console cache:clear
}
failure() { local code=$?;test "$code" != 0 || code=1;if test "$BASHPID" != "$main_pid";then exit "$code";fi;trap - ERR INT TERM;rollback || echo 'Rollback requires inspection' >&2;exit "$code"; }
exec 9>"$app/var/shopsbox-git-deploy.lock";flock -n 9
test "$(g rev-parse refs/heads/production)" = "$base"
test "$(g rev-parse refs/heads/staged-catalog-actions-${commit:0:12})" = "$commit"
test ! -e "$app/var/editor-maintenance.flag"
test "$(g diff --name-only "$base" "$commit" -- backend/src backend/templates backend/config backend/public backend/migrations backend/composer.json backend/composer.lock backend/symfony.lock)" = "$file"
g show "$commit:ops/releases/deploy-catalog-actions-20261205.sh" | cmp -s - "${BASH_SOURCE[0]}"
g show "$commit:$file" > "$stage/products.html.twig"
tree "$base"
if test "$mode" = --check;then echo 'PASS catalog template-only preflight';exit;fi
if test "$mode" = --backup;then
    test ! -e "$stage/backup";mkdir -m700 "$stage/backup"
    cp -p "$root/$file" "$stage/backup/products.html.twig";cp "$app/var/deployed-release.json" "$stage/backup/deployed-release.json"
    sha256sum "$app/.env.local" "$app/.env.prod.local" "$app/var/private/sitewidget-help-token" "$app/var/private/service-information.json" > "$stage/backup/protected.sha256"
    (cd "$stage/backup";sha256sum products.html.twig deployed-release.json protected.sha256 > SHA256SUMS)
    tar -czf "$stage/backup.tar.gz" -C "$stage" backup
    echo 'PASS catalog template backup';exit
fi
test -f "$stage/backup-download-verified"
(cd "$stage/backup";sha256sum -c SHA256SUMS)
sha256sum -c "$stage/backup/protected.sha256" >/dev/null
trap failure ERR INT TERM
publish "$stage/products.html.twig"
console lint:twig templates/tenant/products.html.twig
console cache:clear
tree "$commit"
sha256sum -c "$stage/backup/protected.sha256" >/dev/null
for host in shopsbox.ru demo-store.shopsbox.ru;do test "$(curl -sS --connect-timeout 3 --max-time 20 --resolve "$host:443:127.0.0.1" -o /dev/null -w '%{http_code}' "https://$host/")" = 200;done
g update-ref refs/heads/production "$commit" "$base"
docker exec -i -u root -w /var/www/shopsbox/backend projects-shopsbox-1 php /dev/stdin "$commit" "$base" <<'PHP'
<?php
$p='var/deployed-release.json';$d=json_decode(file_get_contents($p),true,512,JSON_THROW_ON_ERROR);$d['commit']=$argv[1];$d['baseline']=$argv[2];$d['published_at']=gmdate('Y-m-d\TH:i:s\Z');$d['catalog_add_actions']=true;
$t=$p.'.actions-tmp';file_put_contents($t,json_encode($d,JSON_THROW_ON_ERROR)."\n");chmod($t,0644);rename($t,$p);
PHP
trap - ERR INT TERM
echo "PASS catalog actions release $commit; native SiteWidget/INN/private files/public design preserved"
