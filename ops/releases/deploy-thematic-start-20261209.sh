#!/usr/bin/env bash
set -Eeuo pipefail
main_pid=$BASHPID
umask 077
stage=${1:?stage} commit=${2:?commit} mode=${3:---check}
base=5613c68d6fbc39c620ea6b488a62aa49915348e9
root=/srv/apps/shopsbox app=/srv/apps/shopsbox/backend repo=/srv/repos/shopsbox.git
flag="$app/var/editor-maintenance.flag"
workers=(shopsbox-commerce-heavy shopsbox-commerce-notifications)
runtime=(backend/src backend/templates backend/config backend/public backend/migrations backend/resources backend/composer.json backend/composer.lock backend/symfony.lock)
[[ "$commit" =~ ^[a-f0-9]{40}$ ]]
test "$stage" = "/root/shopsbox-thematic-start-${commit:0:12}"
test -d "$stage" && test ! -L "$stage"
case "$mode" in --check|--backup|--apply) ;; *) exit 1;; esac
g(){ git --git-dir="$repo" "$@"; }
console(){ docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php bin/console "$@" --env=prod --no-debug --no-interaction; }
pg(){ docker exec -i projects-postgres-1 psql -XAtq -v ON_ERROR_STOP=1 -U postgres -d shopsbox "$@"; }
active(){ local worker;for worker in "${workers[@]}";do systemctl is-active --quiet "$worker" || return 1;done; }
start(){ local worker;for worker in "${workers[@]}";do systemctl start "$worker" || return 1;done;active; }
stop(){ local worker;for worker in "${workers[@]}";do systemctl stop "$worker";if docker inspect "$worker" >/dev/null 2>&1;then docker stop --time 30 "$worker" >/dev/null;fi;test "$(systemctl show --property=MainPID --value "$worker")" = 0;done; }
tree(){ local snapshot="$stage/tree-$1" manifest="$stage/tree-$1.sha256" path;if test ! -f "$manifest";then mkdir -m700 "$snapshot";g archive "$1" backend | tar -x -C "$snapshot";while IFS= read -r path;do test "$path" = backend/config/services_test.yaml && continue;(cd "$snapshot";sha256sum "$path");done < <(g ls-tree -r --name-only "$1" -- "${runtime[@]}") > "$manifest";fi;(cd "$root";sha256sum -c "$manifest" >/dev/null);echo "PASS $(wc -l < "$manifest") exact runtime files"; }
publish(){ local directory tmp;directory=$(dirname "$root/$2");test -d "$directory" || install -d -m755 "$directory";tmp=$(mktemp "$directory/.thematic-start.XXXXXXXX");install -m644 "$1" "$tmp";if test -f "$root/$2";then chown --reference="$root/$2" "$tmp";chmod --reference="$root/$2" "$tmp";fi;mv -fT "$tmp" "$root/$2"; }
health(){ test "$(curl -sS --connect-timeout 3 --max-time 30 -H 'Host: shopsbox.ru' -o /dev/null -w '%{http_code}' "http://127.0.0.1:8082$1")" = 200; }
close_gate(){ test "$(cat "$flag")" = "$commit" && rm -- "$flag"; }
rollback(){
 trap - ERR INT TERM;local path current;current=$(g rev-parse refs/heads/production);test "$current" = "$base" || test "$current" = "$commit" || return 1
 for path in "${files[@]}";do
  if test -f "$stage/backup/$path";then cmp -s "$root/$path" "$stage/candidate/$path" || cmp -s "$root/$path" "$stage/backup/$path" || return 1;publish "$stage/backup/$path" "$path" || return 1
  elif test -e "$root/$path";then cmp -s "$root/$path" "$stage/candidate/$path" || return 1;g cat-file -e "$base:$path" 2>/dev/null && return 1;rm -- "$root/$path";fi
 done
 cp "$stage/backup/deployed-release.json" "$app/var/deployed-release.json"
 if test "$current" = "$commit";then g update-ref refs/heads/production "$base" "$commit";fi
 console cache:clear && tree "$base" && health / && start && close_gate
}
failure(){ local code=$?;test "$code" != 0 || code=1;if test "$BASHPID" != "$main_pid";then exit "$code";fi;echo "Release stopped at line ${BASH_LINENO[0]}" >&2;rollback || echo 'Rollback needs inspection; maintenance retained' >&2;exit "$code"; }
exec 9>"$app/var/shopsbox-git-deploy.lock";flock -n 9
test "$(g rev-parse refs/heads/production)" = "$base"
test "$(g rev-parse refs/heads/staged-thematic-start-${commit:0:12})" = "$commit"
test ! -e "$flag";active
test "$(pg -c 'SELECT count(*) FROM doctrine_migration_versions')" = 60
test "$(df -B1 --output=avail / | tail -1)" -gt 5368709120
test -z "$(g diff --name-only --diff-filter=D "$base" "$commit" -- "${runtime[@]}")"
g diff --quiet "$base" "$commit" -- backend/config backend/migrations backend/composer.json backend/composer.lock backend/symfony.lock
mapfile -t files < <(g diff --name-only "$base" "$commit" -- "${runtime[@]}")
test "${#files[@]}" -gt 15 && test "${#files[@]}" -lt 30
for path in "${files[@]}";do
 case "$path" in backend/src/Storefront/Infrastructure/Persistence/Doctrine/Repository/DoctrineStorefrontProductRepository.php|backend/src/Tenant/Application/Dto/StoreLaunchProgress.php|backend/src/Tenant/Application/UseCase/UpdateStoreAppearanceUseCase.php|backend/src/Tenant/Application/UseCase/UpdateStoreSettingsUseCase.php|backend/src/Tenant/Infrastructure/Persistence/Doctrine/Repository/DoctrineOwnerRegistrationRepository.php|backend/src/Tenant/Infrastructure/Persistence/Doctrine/Repository/DoctrineStoreRepository.php|backend/src/Tenant/Infrastructure/Persistence/Doctrine/StoreStarterContent.php|backend/src/Tenant/Presentation/Http/Controller/OwnerDashboardController.php|backend/src/Tenant/Presentation/Http/Controller/RegisterOwnerController.php|backend/src/Tenant/Presentation/Http/Controller/StoreAppearanceController.php|backend/public/assets/editor-navigation.js|backend/public/assets/landing-section-presets.js|backend/public/assets/layout-editor.css|backend/public/assets/store-start.css|backend/public/assets/store-start.js|backend/templates/tenant/_appearance_presets.html.twig|backend/templates/tenant/owner_dashboard.html.twig|backend/templates/tenant/store_appearance.html.twig|backend/templates/tenant/_thematic_launch_steps.html.twig|backend/templates/tenant/store_start.html.twig) ;; *) echo "Unexpected runtime file: $path" >&2;exit 1;; esac
 test ! -L "$root/$path";if ! g cat-file -e "$base:$path" 2>/dev/null;then test ! -e "$root/$path";fi
done
g show "$commit:ops/releases/deploy-thematic-start-20261209.sh" | cmp -s - "${BASH_SOURCE[0]}"
tree "$base"
if test "$mode" = --check;then echo 'PASS thematic-start preflight; no schema/dependency changes';exit;fi
if test "$mode" = --backup;then
 test ! -e "$stage/backup";mkdir -m700 "$stage/backup"
 for path in "${files[@]}";do if test -f "$root/$path";then mkdir -p "$stage/backup/$(dirname "$path")";cp -p "$root/$path" "$stage/backup/$path";fi;done
 cp "$app/var/deployed-release.json" "$stage/backup/deployed-release.json"
 sha256sum "$app/.env.local" "$app/.env.prod.local" "$app/var/private/sitewidget-help-token" "$app/var/private/service-information.json" > "$stage/backup/protected.sha256"
 find "$app/vendor" -type f -print0 | sort -z | xargs -0 sha256sum > "$stage/backup/vendor.sha256"
 (cd "$stage/backup";find . -type f -exec sha256sum {} \; > "$stage/backup.sha256")
 tar -czf "$stage/backup.tar.gz" -C "$stage" backup backup.sha256;sha256sum "$stage/backup.tar.gz" > "$stage/backup.tar.gz.sha256"
 echo 'PASS source backup and protected/vendor hashes';exit
fi
test "$(cat "$stage/backup-download-verified")" = "$(sha256sum "$stage/backup.tar.gz" | cut -d' ' -f1)"
(cd "$stage/backup";sha256sum -c "$stage/backup.sha256" >/dev/null);sha256sum -c "$stage/backup/protected.sha256" >/dev/null;sha256sum -c "$stage/backup/vendor.sha256" >/dev/null
mkdir -m700 "$stage/candidate";g archive "$commit" "${files[@]}" | tar -x -C "$stage/candidate"
trap failure ERR INT TERM
(set -o noclobber;printf '%s\n' "$commit" > "$flag")
stop;sleep 65
pg -c "SELECT format('SELECT %L,md5(COALESCE(jsonb_agg(to_jsonb(t) ORDER BY to_jsonb(t)::text),''[]''::jsonb)::text) FROM %I t;',tablename,tablename) FROM pg_tables WHERE schemaname='public' ORDER BY tablename" > "$stage/business-snapshot.sql"
pg < "$stage/business-snapshot.sql" > "$stage/business-before.txt"
for path in "${files[@]}";do publish "$stage/candidate/$path" "$path";done
console cache:clear;console lint:twig templates;console lint:container
receipt="$app/var/private/thematic-start-${commit:0:12}";install -d -m755 "$receipt";g show "$commit:ops/releases/verify-thematic-start-release.php" > "$receipt/verify.php";chmod 644 "$receipt/verify.php"
docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php "/var/www/shopsbox/backend/var/private/thematic-start-${commit:0:12}/verify.php"
pg < "$stage/business-snapshot.sql" > "$stage/business-after.txt";cmp "$stage/business-before.txt" "$stage/business-after.txt"
tree "$commit";sha256sum -c "$stage/backup/protected.sha256" >/dev/null;sha256sum -c "$stage/backup/vendor.sha256" >/dev/null
for path in / /templates /templates/demo/cosmetics--dew /templates/demo/cosmetics--ink;do health "$path";done
g update-ref refs/heads/production "$commit" "$base"
docker exec -i -u root -w /var/www/shopsbox/backend projects-shopsbox-1 php /dev/stdin "$commit" "$base" <<'PHP'
<?php
$p='var/deployed-release.json';$d=json_decode(file_get_contents($p),true,512,JSON_THROW_ON_ERROR);$d['commit']=$argv[1];$d['baseline']=$argv[2];$d['published_at']=gmdate('Y-m-d\TH:i:s\Z');$d['thematic_start']=true;$t=$p.'.thematic-start-tmp';file_put_contents($t,json_encode($d,JSON_THROW_ON_ERROR)."\n");chmod($t,0644);rename($t,$p);
PHP
start;close_gate;trap - ERR INT TERM
test "$(curl -sS --max-time 30 --resolve shopsbox.ru:443:127.0.0.1 -o /dev/null -w '%{http_code}' https://shopsbox.ru/templates)" = 200
echo "PASS thematic-start $commit; business data unchanged; 60 migrations; vendor unchanged; workers active; maintenance OFF"
