#!/usr/bin/env bash
set -Eeuo pipefail
main_pid=$BASHPID
umask 077
stage=${1:?stage} commit=${2:?commit} mode=${3:---check}
base=93d4c98df592f1d1df1b9f6bfd650039d8d68f73
root=/srv/apps/shopsbox app=/srv/apps/shopsbox/backend repo=/srv/repos/shopsbox.git
flag="$app/var/editor-maintenance.flag"
[[ "$commit" =~ ^[a-f0-9]{40}$ ]]
test "$stage" = "/root/shopsbox-owner-overview-${commit:0:12}"
case "$mode" in --check|--backup|--apply) ;; *) exit 1;; esac
migration=backend/migrations/Version20261207010000.php
files=(
backend/migrations/Version20261207010000.php
backend/public/assets/appearance-history.js
backend/public/assets/commerce-templates.css
backend/public/assets/editor-navigation.css
backend/public/assets/owner-overview.css
backend/public/assets/owner.css
backend/public/assets/sitewidget-embed.js
backend/src/Catalog/Presentation/Http/Controller/OwnerProductController.php
backend/src/Commerce/Dashboard/StoreDashboard.php
backend/src/Tenant/Application/Dto/StoreLaunchProgress.php
backend/src/Tenant/Application/Service/StoreLaunchFlow.php
backend/src/Tenant/Presentation/Http/Controller/OwnerDashboardController.php
backend/src/Tenant/Presentation/Http/Controller/StoreAppearanceController.php
backend/src/Tenant/Presentation/Http/Controller/StorePublicationController.php
backend/src/Tenant/Presentation/Http/Controller/StoreSettingsController.php
backend/src/Tenant/Presentation/Twig/StoreLaunchExtension.php
backend/templates/storefront/_card_purchase.html.twig
backend/templates/storefront/_layout.html.twig
backend/templates/tenant/_owner_help_scripts.html.twig
backend/templates/tenant/_owner_launch_state.html.twig
backend/templates/tenant/_owner_layout.html.twig
backend/templates/tenant/_owner_navigation.html.twig
backend/templates/tenant/_owner_overview_intro.html.twig
backend/templates/tenant/owner_dashboard.html.twig
backend/templates/tenant/owner_overview.html.twig
backend/templates/tenant/store_appearance.html.twig
)
new_files=("$migration" backend/public/assets/owner-overview.css backend/src/Commerce/Dashboard/StoreDashboard.php backend/src/Tenant/Application/Service/StoreLaunchFlow.php backend/templates/tenant/_owner_overview_intro.html.twig backend/templates/tenant/owner_overview.html.twig)
autoload_files=(backend/vendor/composer/autoload_classmap.php backend/vendor/composer/autoload_static.php)
g(){ git --git-dir="$repo" "$@"; }
console(){ docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php bin/console "$@" --env=prod --no-debug --no-interaction; }
tree(){ local path count=0;while IFS= read -r path;do test "$path" != backend/config/services_test.yaml || continue;g show "$1:$path" | cmp -s - "$root/$path";count=$((count+1));done < <(g ls-tree -r --name-only "$1" -- backend/src backend/templates backend/config backend/public backend/migrations backend/composer.json backend/composer.lock backend/symfony.lock);test "$count" = "$2";echo "PASS $count exact runtime files"; }
publish(){ local tmp;install -d -m755 "$(dirname "$root/$2")";tmp=$(mktemp "$(dirname "$root/$2")/.overview.XXXXXXXX");install -m644 "$1" "$tmp";if test -f "$root/$2";then chown --reference="$root/$2" "$tmp";chmod --reference="$root/$2" "$tmp";fi;mv -fT "$tmp" "$root/$2"; }
prepare_autoload(){
 local image path relative
 if test ! -f "$stage/autoload-ready.sha256";then
  test ! -e "$stage/project";mkdir -m700 "$stage/project"
  g archive "$commit" backend/src backend/composer.json backend/composer.lock backend/symfony.lock | tar -x -C "$stage/project"
  cp -a "$app/vendor" "$stage/project/backend/vendor"
  g show "$commit:ops/releases/verify-overview-autoload.php" > "$stage/verify-autoload.php"
  image=$(docker inspect --format '{{.Image}}' projects-shopsbox-1)
  docker run --rm --network none --user root --entrypoint php -e COMPOSER_ALLOW_SUPERUSER=1 --mount "type=bind,source=$stage/project,target=/var/www/shopsbox" -w /var/www/shopsbox/backend "$image" /usr/local/bin/composer dump-autoload --classmap-authoritative --no-dev --no-scripts --no-plugins --no-interaction
  docker run --rm --network none --user root --entrypoint php --mount "type=bind,source=$stage/project,target=/var/www/shopsbox,readonly" --mount "type=bind,source=$app/vendor,target=/baseline/vendor,readonly" --mount "type=bind,source=$stage/verify-autoload.php,target=/verify.php,readonly" -w /var/www/shopsbox/backend "$image" /verify.php /baseline /var/www/shopsbox/backend
  : > "$stage/autoload-diff.txt"
  for path in "$app/vendor/composer/"*.php "$app/vendor/composer/"*.json "$app/vendor/autoload.php" "$app/vendor/autoload_runtime.php";do relative=${path#"$app/"};if ! cmp -s "$path" "$stage/project/backend/$relative";then printf 'backend/%s\n' "$relative" >> "$stage/autoload-diff.txt";fi;done
  printf '%s\n' "${autoload_files[@]}" | cmp -s - "$stage/autoload-diff.txt"
  sha256sum "$app/vendor/autoload.php" "$app/vendor/autoload_runtime.php" "$app/vendor/composer/"*.php "$app/vendor/composer/"*.json > "$stage/autoload-before.sha256"
  for path in "${autoload_files[@]}";do sha256sum "$stage/project/$path";done > "$stage/autoload-ready.sha256"
 fi
 sha256sum -c "$stage/autoload-before.sha256" >/dev/null;sha256sum -c "$stage/autoload-ready.sha256" >/dev/null
}
close_gate(){ test "$(cat "$flag")" = "$commit" && rm -- "$flag"; }
rollback(){
 trap - ERR INT TERM
 local current path
 current=$(g rev-parse refs/heads/production);test "$current" = "$base" || test "$current" = "$commit" || return 1
 if test ! -e "$flag";then printf '%s\n' "$commit" > "$flag";fi
 test "$(cat "$flag")" = "$commit" || return 1
 for path in "${files[@]}" "${autoload_files[@]}";do
  if test -f "$stage/backup/$path";then
   cmp -s "$root/$path" "$stage/candidate/$path" || cmp -s "$root/$path" "$stage/backup/$path" || return 1
   publish "$stage/backup/$path" "$path" || return 1
  elif test -e "$root/$path";then
   cmp -s "$root/$path" "$stage/candidate/$path" || return 1
   if test "$path" != "$migration";then rm -- "$root/$path";fi
  fi
 done
 cp "$stage/backup/deployed-release.json" "$app/var/deployed-release.json"
 if test "$current" = "$commit";then g update-ref refs/heads/production "$base" "$commit";fi
 console cache:clear && tree "$base" 653 && close_gate
 echo 'Source rolled back; additive launch table and metadata retained, no automatic database restore'
}
failure(){ local code=$?;test "$code" != 0 || code=1;if test "$BASHPID" != "$main_pid";then exit "$code";fi;trap - ERR INT TERM;rollback || echo 'Rollback requires inspection; maintenance retained' >&2;exit "$code"; }
exec 9>"$app/var/shopsbox-git-deploy.lock";flock -n 9
test "$(g rev-parse refs/heads/production)" = "$base"
test "$(g rev-parse refs/heads/staged-owner-overview-${commit:0:12})" = "$commit"
test ! -e "$flag"
for path in "${files[@]}" "${autoload_files[@]}";do test ! -L "$root/$path";done
for path in "${new_files[@]}";do test ! -e "$root/$path";done
test "$(docker exec projects-postgres-1 psql -XAtq -U postgres -d shopsbox -c 'SELECT count(*) FROM doctrine_migration_versions')" = 50
test "$(docker exec projects-postgres-1 psql -XAtq -U postgres -d shopsbox -c "SELECT to_regclass('public.store_launch_state') IS NULL")" = t
g diff --name-only "$base" "$commit" -- backend/src backend/templates backend/config backend/public backend/migrations backend/composer.json backend/composer.lock backend/symfony.lock > "$stage/runtime.txt"
printf '%s\n' "${files[@]}" | cmp -s - "$stage/runtime.txt"
g show "$commit:ops/releases/deploy-owner-overview-20261207.sh" | cmp -s - "${BASH_SOURCE[0]}"
tree "$base" 653;prepare_autoload
if test "$mode" = --check;then echo 'PASS exact 26 runtime files and two autoload additions';exit;fi
if test "$mode" = --backup;then
 test ! -e "$stage/backup";mkdir -m700 "$stage/backup"
 for path in "${files[@]}" "${autoload_files[@]}";do if test -f "$root/$path";then mkdir -p "$stage/backup/$(dirname "$path")";cp -p "$root/$path" "$stage/backup/$path";fi;done
 cp "$app/var/deployed-release.json" "$stage/backup/deployed-release.json"
 cp -p "$app/.env.local" "$stage/backup/env.local";cp -p "$app/.env.prod.local" "$stage/backup/env.prod.local"
 sha256sum "$app/.env.local" "$app/.env.prod.local" "$app/var/private/sitewidget-help-token" "$app/var/private/service-information.json" > "$stage/backup/protected.sha256"
 docker exec projects-postgres-1 pg_dump -Fc -U postgres -d shopsbox > "$stage/backup/shopsbox-before.dump"
 docker exec -i projects-postgres-1 pg_restore --list < "$stage/backup/shopsbox-before.dump" > "$stage/backup/db-restore-list.txt"
 (cd "$stage/backup";find . -type f -exec sha256sum {} \; > "$stage/backup.sha256")
 tar -czf "$stage/backup.tar.gz" -C "$stage" backup backup.sha256
 echo 'PASS source, authoritative autoload, environment and full database backup';exit
fi
test -f "$stage/backup-download-verified"
(cd "$stage/backup";sha256sum -c "$stage/backup.sha256")
sha256sum -c "$stage/backup/protected.sha256" >/dev/null
for path in "${files[@]}";do mkdir -p "$stage/candidate/$(dirname "$path")";g show "$commit:$path" > "$stage/candidate/$path";done
for path in "${autoload_files[@]}";do mkdir -p "$stage/candidate/$(dirname "$path")";cp "$stage/project/$path" "$stage/candidate/$path";done
trap failure ERR INT TERM
(set -o noclobber;printf '%s\n' "$commit" > "$flag")
test "$(curl -sS --connect-timeout 3 --max-time 20 --resolve shopsbox.ru:443:127.0.0.1 -o /dev/null -w '%{http_code}' https://shopsbox.ru/owner)" = 503
publish "$stage/candidate/$migration" "$migration"
console doctrine:migrations:execute 'DoctrineMigrations\Version20261207010000' --up
for path in "${files[@]}" "${autoload_files[@]}";do publish "$stage/candidate/$path" "$path";done
for path in "${files[@]}";do if [[ "$path" = *.php ]];then docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php -l "${path#backend/}";fi;done
console cache:clear;console lint:twig templates/tenant templates/storefront
receipt="/var/www/shopsbox/backend/var/private/owner-overview-${commit:0:12}/launch-backfill.json"
install -d -m700 "$app/var/private/owner-overview-${commit:0:12}"
g show "$commit:ops/releases/backfill-store-launch.php" | docker exec -i -u root -w /var/www/shopsbox/backend projects-shopsbox-1 php /dev/stdin "$receipt"
cp "$app/var/private/owner-overview-${commit:0:12}/launch-backfill.json" "$stage/launch-backfill.json"
g show "$commit:ops/releases/verify-owner-overview.php" | docker exec -i -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php /dev/stdin
tree "$commit" 659;sha256sum -c "$stage/backup/protected.sha256" >/dev/null
g update-ref refs/heads/production "$commit" "$base"
docker exec -i -u root -w /var/www/shopsbox/backend projects-shopsbox-1 php /dev/stdin "$commit" "$base" <<'PHP'
<?php
$p='var/deployed-release.json';$d=json_decode(file_get_contents($p),true,512,JSON_THROW_ON_ERROR);$d['commit']=$argv[1];$d['baseline']=$argv[2];$d['published_at']=gmdate('Y-m-d\TH:i:s\Z');$d['owner_overview']=true;$t=$p.'.overview-tmp';file_put_contents($t,json_encode($d,JSON_THROW_ON_ERROR)."\n");chmod($t,0644);rename($t,$p);
PHP
close_gate
for host in shopsbox.ru demo-store.shopsbox.ru;do test "$(curl -sS --connect-timeout 3 --max-time 20 --resolve "$host:443:127.0.0.1" -o /dev/null -w '%{http_code}' "https://$host/")" = 200;done
trap - ERR INT TERM
echo "PASS owner overview $commit; 51 migrations; exact 659 runtime files; protected settings unchanged; maintenance OFF"
