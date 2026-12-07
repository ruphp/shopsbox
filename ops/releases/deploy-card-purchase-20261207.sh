#!/usr/bin/env bash
set -Eeuo pipefail
umask 077
stage=${1:?stage} commit=${2:?commit} mode=${3:---check}
base=1f49ed3aa40943ee08e2c694be37f1a2321b2bff
root=/srv/apps/shopsbox app=/srv/apps/shopsbox/backend repo=/srv/repos/shopsbox.git
[[ "$commit" =~ ^[a-f0-9]{40}$ ]]
test "$stage" = "/root/shopsbox-card-purchase-${commit:0:12}"
case "$mode" in --check|--backup|--apply) ;; *) exit 1;; esac
files=(backend/public/assets/commerce-templates.css backend/public/assets/storefront-purchase.js backend/public/assets/storefront.css backend/src/Storefront/Presentation/Http/CatalogResponse.php backend/src/Tenant/Application/Service/CommerceTemplateSettings.php backend/templates/storefront/_card_purchase.html.twig backend/templates/storefront/_catalog_component.html.twig backend/templates/storefront/_layout.html.twig backend/templates/storefront/_product_cards.html.twig backend/templates/tenant/_commerce_template_fields.html.twig)
g(){ git --git-dir="$repo" "$@"; }
console(){ docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php bin/console "$@" --env=prod --no-debug --no-interaction; }
tree(){ local path count=0;while IFS= read -r path;do test "$path" != backend/config/services_test.yaml || continue;g show "$1:$path" | cmp -s - "$root/$path";count=$((count+1));done < <(g ls-tree -r --name-only "$1" -- backend/src backend/templates backend/config backend/public backend/migrations backend/composer.json backend/composer.lock backend/symfony.lock);test "$count" = "$2";echo "PASS $count exact runtime files"; }
publish(){ local tmp;tmp=$(mktemp "$(dirname "$root/$2")/.card-purchase.XXXXXXXX");install -m644 "$1" "$tmp";if test -f "$root/$2";then chown --reference="$root/$2" "$tmp";chmod --reference="$root/$2" "$tmp";fi;mv -fT "$tmp" "$root/$2"; }
rollback(){
 trap - ERR INT TERM
 local path current;current=$(g rev-parse refs/heads/production);test "$current" = "$base" || test "$current" = "$commit" || return 1
 for path in "${files[@]}";do if test -f "$stage/backup/$path";then cmp -s "$root/$path" "$stage/candidate/$path" || cmp -s "$root/$path" "$stage/backup/$path" || return 1;publish "$stage/backup/$path" "$path" || return 1;elif test -e "$root/$path";then cmp -s "$root/$path" "$stage/candidate/$path" || return 1;rm -- "$root/$path";fi;done
 cp "$stage/backup/deployed-release.json" "$app/var/deployed-release.json";if test "$current" = "$commit";then g update-ref refs/heads/production "$base" "$commit";fi
 console cache:clear && tree "$base" 651
 test "$(cat "$app/var/editor-maintenance.flag")" = "$commit" && rm -- "$app/var/editor-maintenance.flag"
}
exec 9>"$app/var/shopsbox-git-deploy.lock";flock -n 9
test "$(g rev-parse refs/heads/production)" = "$base";test "$(g rev-parse refs/heads/staged-card-purchase-${commit:0:12})" = "$commit"
test ! -e "$app/var/editor-maintenance.flag";test ! -e "$root/backend/public/assets/storefront-purchase.js";test ! -e "$root/backend/templates/storefront/_card_purchase.html.twig"
g diff --name-only "$base" "$commit" -- backend/src backend/templates backend/config backend/public backend/migrations backend/composer.json backend/composer.lock backend/symfony.lock > "$stage/runtime.txt"
printf '%s\n' "${files[@]}" | cmp -s - "$stage/runtime.txt";tree "$base" 651
if test "$mode" = --check;then exit;fi
if test "$mode" = --backup;then
 test ! -e "$stage/backup";mkdir -m700 "$stage/backup"
 for path in "${files[@]}";do if test -f "$root/$path";then mkdir -p "$stage/backup/$(dirname "$path")";cp -p "$root/$path" "$stage/backup/$path";fi;done
 cp "$app/var/deployed-release.json" "$stage/backup/deployed-release.json"
 sha256sum "$app/.env.local" "$app/.env.prod.local" "$app/var/private/sitewidget-help-token" "$app/var/private/service-information.json" "$app/vendor/composer/autoload_classmap.php" "$app/vendor/composer/autoload_static.php" > "$stage/backup/protected.sha256"
 (cd "$stage/backup";find . -type f -exec sha256sum {} \; > "$stage/backup.sha256");tar -czf "$stage/backup.tar.gz" -C "$stage" backup backup.sha256;exit
fi
test -f "$stage/backup-download-verified";(cd "$stage/backup";sha256sum -c "$stage/backup.sha256");sha256sum -c "$stage/backup/protected.sha256" >/dev/null
for path in "${files[@]}";do mkdir -p "$stage/candidate/$(dirname "$path")";g show "$commit:$path" > "$stage/candidate/$path";done
trap 'code=$?;trap - ERR INT TERM;rollback || echo "Rollback requires inspection" >&2;exit "$code"' ERR INT TERM
(set -o noclobber;printf '%s\n' "$commit" > "$app/var/editor-maintenance.flag")
for path in "${files[@]}";do publish "$stage/candidate/$path" "$path";done
console lint:twig templates/storefront templates/tenant/_commerce_template_fields.html.twig
console cache:clear;tree "$commit" 653;sha256sum -c "$stage/backup/protected.sha256" >/dev/null
g show "$commit:ops/releases/verify-card-purchase.php" | docker exec -i -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php
g show "$commit:ops/releases/verify-owner-storefront-preview.php" | docker exec -i -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php
g update-ref refs/heads/production "$commit" "$base"
docker exec -i -u root -w /var/www/shopsbox/backend projects-shopsbox-1 php /dev/stdin "$commit" "$base" <<'PHP'
<?php
$p='var/deployed-release.json';$d=json_decode(file_get_contents($p),true,512,JSON_THROW_ON_ERROR);$d['commit']=$argv[1];$d['baseline']=$argv[2];$d['published_at']=gmdate('Y-m-d\TH:i:s\Z');$d['configurable_card_purchase']=true;$t=$p.'.cards-tmp';file_put_contents($t,json_encode($d,JSON_THROW_ON_ERROR)."\n");chmod($t,0644);rename($t,$p);
PHP
test "$(cat "$app/var/editor-maintenance.flag")" = "$commit";rm -- "$app/var/editor-maintenance.flag"
for host in shopsbox.ru demo-store.shopsbox.ru;do test "$(curl -sS --connect-timeout 3 --max-time 20 --resolve "$host:443:127.0.0.1" -o /dev/null -w '%{http_code}' "https://$host/")" = 200;done
trap - ERR INT TERM
echo "PASS card purchase $commit; no DB/private settings changes; maintenance OFF"
