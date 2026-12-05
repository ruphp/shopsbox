#!/usr/bin/env bash
set -Eeuo pipefail
main_pid=$BASHPID
umask 077
stage=${1:?stage} commit=${2:?commit} mode=${3:---check}
base=ea065ab04aea063688542ecf83350aff0d8f9bc9
[[ "$commit" =~ ^[a-f0-9]{40}$ ]]
test "$stage" = "/root/shopsbox-standard-widget-${commit:0:12}"
case "$mode" in --check|--backup|--apply) ;; *) exit 1;; esac
root=/srv/apps/shopsbox app=/srv/apps/shopsbox/backend repo=/srv/repos/shopsbox.git
files=(backend/public/assets/sitewidget-embed.js backend/src/Sales/Presentation/Http/Controller/OwnerApiShipController.php backend/src/System/Presentation/Http/Controller/ServiceInformationController.php backend/src/Tenant/Presentation/Http/Controller/StoreAppearanceController.php backend/templates/base.html.twig backend/templates/tenant/_owner_help_button.html.twig backend/templates/tenant/_owner_help_scripts.html.twig)
g() { git --git-dir="$repo" "$@"; }
console() { docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php bin/console "$@" --env=prod --no-debug --no-interaction; }
tree() {
    local path count=0
    while IFS= read -r path;do
        test "$path" != backend/config/services_test.yaml || continue
        g show "$1:$path" | cmp -s - "$root/$path";count=$((count+1))
    done < <(g ls-tree -r --name-only "$1" -- backend/src backend/templates backend/config backend/public backend/migrations backend/composer.json backend/composer.lock backend/symfony.lock)
    test "$count" = "$2";echo "PASS $count exact runtime files"
}
publish() { local tmp;tmp=$(mktemp "$(dirname "$root/$2")/.standard-widget.XXXXXXXX");install -m644 "$1" "$tmp";mv -fT "$tmp" "$root/$2"; }
rollback() {
    trap - ERR INT TERM
    local current path
    current=$(g rev-parse refs/heads/production);test "$current" = "$base" || test "$current" = "$commit" || return 1
    for path in "${files[@]}";do
        if test -f "$stage/backup/$path";then
            cmp -s "$root/$path" "$stage/candidate/$path" || cmp -s "$root/$path" "$stage/backup/$path" || return 1
            publish "$stage/backup/$path" "$path" || return 1
        elif test -e "$root/$path";then
            cmp -s "$root/$path" "$stage/candidate/$path" || return 1;rm -- "$root/$path"
        fi
    done
    cp "$stage/backup/deployed-release.json" "$app/var/deployed-release.json"
    if test "$current" = "$commit";then g update-ref refs/heads/production "$base" "$commit";fi
    console cache:clear
}
failure() { local code=$?;test "$code" != 0 || code=1;if test "$BASHPID" != "$main_pid";then exit "$code";fi;trap - ERR INT TERM;rollback || echo 'Rollback requires inspection' >&2;exit "$code"; }
exec 9>"$app/var/shopsbox-git-deploy.lock";flock -n 9
test "$(g rev-parse refs/heads/production)" = "$base"
test "$(g rev-parse refs/heads/staged-standard-widget-${commit:0:12})" = "$commit"
test ! -e "$app/var/editor-maintenance.flag"
test ! -e "$root/${files[0]}"
g diff --name-only "$base" "$commit" -- backend/src backend/templates backend/config backend/public backend/migrations backend/composer.json backend/composer.lock backend/symfony.lock > "$stage/runtime.txt"
printf '%s\n' "${files[@]}" | cmp -s - "$stage/runtime.txt"
g show "$commit:ops/releases/deploy-standard-sitewidget-20261205.sh" | cmp -s - "${BASH_SOURCE[0]}"
tree "$base" 634
if test "$mode" = --check;then echo 'PASS exact seven-file standard embed preflight';exit;fi
if test "$mode" = --backup;then
    test ! -e "$stage/backup";mkdir -m700 "$stage/backup"
    for path in "${files[@]}";do test ! -L "$root/$path";if test -f "$root/$path";then mkdir -p "$stage/backup/$(dirname "$path")";cp -p "$root/$path" "$stage/backup/$path";fi;done
    cp "$app/var/deployed-release.json" "$stage/backup/deployed-release.json"
    sha256sum "$app/.env.local" "$app/.env.prod.local" "$app/var/private/sitewidget-help-token" "$app/var/private/service-information.json" > "$stage/backup/protected.sha256"
    (cd "$stage/backup";find . -type f -exec sha256sum {} \; > "$stage/backup.sha256")
    tar -czf "$stage/backup.tar.gz" -C "$stage" backup backup.sha256
    echo 'PASS standard embed source backup';exit
fi
test -f "$stage/backup-download-verified"
(cd "$stage/backup";sha256sum -c "$stage/backup.sha256")
sha256sum -c "$stage/backup/protected.sha256" >/dev/null
curl --fail --silent --show-error --proto '=https' --max-redirs 0 --connect-timeout 5 --max-time 30 -o "$stage/public-lib.js" https://sitewidget.ru/static/lib.js
test "$(sha256sum "$stage/public-lib.js" | cut -d ' ' -f1)" = 2988ebff7373b985c4388091ea7cbe7c9698b7b48e8c666cf20680539e236a7f
for path in "${files[@]}";do mkdir -p "$stage/candidate/$(dirname "$path")";g show "$commit:$path" > "$stage/candidate/$path";done
trap failure ERR INT TERM
for path in "${files[@]}";do publish "$stage/candidate/$path" "$path";done
console lint:twig templates
console cache:clear
tree "$commit" 635
sha256sum -c "$stage/backup/protected.sha256" >/dev/null
for host in shopsbox.ru demo-store.shopsbox.ru;do test "$(curl -sS --connect-timeout 3 --max-time 20 --resolve "$host:443:127.0.0.1" -o /dev/null -w '%{http_code}' "https://$host/")" = 200;done
g update-ref refs/heads/production "$commit" "$base"
docker exec -i -u root -w /var/www/shopsbox/backend projects-shopsbox-1 php /dev/stdin "$commit" "$base" <<'PHP'
<?php
$p='var/deployed-release.json';$d=json_decode(file_get_contents($p),true,512,JSON_THROW_ON_ERROR);$d['commit']=$argv[1];$d['baseline']=$argv[2];$d['published_at']=gmdate('Y-m-d\TH:i:s\Z');$d['sitewidget_embed']='https://sitewidget.ru/static/lib.js';$d['sitewidget_approved_sha256']='2988ebff7373b985c4388091ea7cbe7c9698b7b48e8c666cf20680539e236a7f';$d['sitewidget_mode']='standard-public';$d['sitewidget_user_mode']='anonymous-public';$d['separate_help_runtime_loaded']=false;
$t=$p.'.standard-tmp';file_put_contents($t,json_encode($d,JSON_THROW_ON_ERROR)."\n");chmod($t,0644);rename($t,$p);
PHP
trap - ERR INT TERM
echo "PASS standard SiteWidget release $commit; existing help data/INN/catalog actions/private files preserved"
