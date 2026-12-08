#!/usr/bin/env bash
set -Eeuo pipefail
main_pid=$BASHPID
umask 077
stage=${1:?stage} commit=${2:?commit} mode=${3:---check}
base=4da3a52222c73285cc4f830c45fa6cae316e43f7
root=/srv/apps/shopsbox app=/srv/apps/shopsbox/backend repo=/srv/repos/shopsbox.git
flag="$app/var/editor-maintenance.flag"
workers=(shopsbox-commerce-heavy shopsbox-commerce-notifications)
autoload_files=(backend/vendor/composer/autoload_classmap.php backend/vendor/composer/autoload_static.php)
[[ "$commit" =~ ^[a-f0-9]{40}$ ]]
test "$stage" = "/root/shopsbox-starter-content-${commit:0:12}"
case "$mode" in --check|--backup|--apply) ;; *) exit 1;; esac
g(){ git --git-dir="$repo" "$@"; }
console(){ docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php bin/console "$@" --env=prod --no-debug --no-interaction; }
pg(){ docker exec -i projects-postgres-1 psql -XAtq -v ON_ERROR_STOP=1 -U postgres -d shopsbox "$@"; }
workers_active(){ local worker;for worker in "${workers[@]}";do systemctl is-active --quiet "$worker" || return 1;done; }
workers_start(){ local worker;for worker in "${workers[@]}";do systemctl start "$worker" || return 1;done;workers_active; }
workers_stop(){ local worker;for worker in "${workers[@]}";do systemctl stop "$worker";if docker inspect "$worker" >/dev/null 2>&1;then docker stop --time 30 "$worker" >/dev/null;fi;case "$(systemctl is-active "$worker" || true)" in inactive|failed) ;; *) return 1;; esac;test "$(systemctl show --property=MainPID --value "$worker")" = 0;test "$(docker inspect --format '{{.State.Running}}' "$worker" 2>/dev/null || true)" != true;done; }
tree(){
 local snapshot="$stage/tree-$1" manifest="$stage/tree-$1.sha256"
 if test ! -f "$manifest";then test ! -e "$snapshot";mkdir -m700 "$snapshot";g archive "$1" backend/src backend/templates backend/config backend/public backend/migrations backend/composer.json backend/composer.lock backend/symfony.lock | tar -x -C "$snapshot";(cd "$snapshot";find . -type f ! -path './backend/config/services_test.yaml' -print0 | sort -z | xargs -0 sha256sum) > "$manifest";fi
 test "$(wc -l < "$manifest")" = "$2";(cd "$root";sha256sum -c "$manifest" >/dev/null);echo "PASS $2 exact runtime files"
}
publish(){ local tmp directory;directory=$(dirname "$root/$2");test -d "$directory" || install -d -m755 "$directory";tmp=$(mktemp "$directory/.owner-ui.XXXXXXXX");install -m644 "$1" "$tmp";if test -f "$root/$2";then chown --reference="$root/$2" "$tmp";chmod --reference="$root/$2" "$tmp";fi;mv -fT "$tmp" "$root/$2"; }
mapfile -t files < <(g show "$commit:ops/releases/starter-content-20261208.files")
prepare_autoload(){
 local image path relative
 if test ! -f "$stage/autoload-ready.sha256";then
  test ! -e "$stage/project";mkdir -m700 "$stage/project"
  g archive "$commit" backend/src backend/composer.json backend/composer.lock backend/symfony.lock | tar -x -C "$stage/project"
  cp -a "$app/vendor" "$stage/project/backend/vendor"
  g show "$commit:ops/releases/verify-starter-autoload.php" > "$stage/verify-autoload.php"
  image=$(docker inspect --format '{{.Image}}' projects-shopsbox-1)
  docker run --rm --network none --entrypoint php -e COMPOSER_ALLOW_SUPERUSER=1 --mount "type=bind,source=$stage/project,target=/var/www/shopsbox" -w /var/www/shopsbox/backend "$image" /usr/local/bin/composer dump-autoload --classmap-authoritative --no-dev --no-scripts --no-plugins --no-interaction
  docker run --rm --network none --entrypoint php --mount "type=bind,source=$stage/project,target=/var/www/shopsbox,readonly" --mount "type=bind,source=$app/vendor,target=/baseline/vendor,readonly" --mount "type=bind,source=$stage/verify-autoload.php,target=/verify.php,readonly" -w /var/www/shopsbox/backend "$image" /verify.php /baseline /var/www/shopsbox/backend
  : > "$stage/autoload-diff.txt"
  for path in "$app/vendor/composer/"*.php "$app/vendor/composer/"*.json "$app/vendor/autoload.php" "$app/vendor/autoload_runtime.php";do relative=${path#"$app/"};if ! cmp -s "$path" "$stage/project/backend/$relative";then printf 'backend/%s\n' "$relative" >> "$stage/autoload-diff.txt";fi;done
  printf '%s\n' "${autoload_files[@]}" | cmp -s - "$stage/autoload-diff.txt"
  sha256sum "$app/vendor/autoload.php" "$app/vendor/autoload_runtime.php" "$app/vendor/composer/"*.php "$app/vendor/composer/"*.json > "$stage/autoload-before.sha256"
  for path in "${autoload_files[@]}";do sha256sum "$stage/project/$path";done > "$stage/autoload-ready.sha256"
 fi
 sha256sum -c "$stage/autoload-before.sha256" >/dev/null
 sha256sum -c "$stage/autoload-ready.sha256" >/dev/null
}
close_gate(){ test "$(cat "$flag")" = "$commit" && rm -- "$flag"; }
rollback(){
 trap - ERR INT TERM
 local path current;current=$(g rev-parse refs/heads/production);test "$current" = "$base" || test "$current" = "$commit" || return 1;test "$(cat "$flag")" = "$commit" || return 1
 for path in "${files[@]}" "${autoload_files[@]}";do if test -f "$stage/backup/$path";then cmp -s "$root/$path" "$stage/candidate/$path" || cmp -s "$root/$path" "$stage/backup/$path" || return 1;publish "$stage/backup/$path" "$path" || return 1;elif test -e "$root/$path";then cmp -s "$root/$path" "$stage/candidate/$path" || return 1;g cat-file -e "$base:$path" 2>/dev/null && return 1;rm -- "$root/$path";fi;done
 cp "$stage/backup/deployed-release.json" "$app/var/deployed-release.json";if test "$current" = "$commit";then g update-ref refs/heads/production "$base" "$commit";fi
 console cache:clear && tree "$base" 704 && sha256sum -c "$stage/backup/vendor.sha256" >/dev/null && workers_start && close_gate
}
failure(){ local code=$?;test "$code" != 0 || code=1;if test "$BASHPID" != "$main_pid";then exit "$code";fi;trap - ERR INT TERM;rollback || echo 'Rollback needs inspection; maintenance retained' >&2;exit "$code"; }
exec 9>"$app/var/shopsbox-git-deploy.lock";flock -n 9
test "$(g rev-parse refs/heads/production)" = "$base"
test "$(g rev-parse refs/heads/staged-starter-content-${commit:0:12})" = "$commit"
test ! -e "$flag";workers_active
test "$(pg -c 'SELECT count(*) FROM doctrine_migration_versions')" = 55
g diff --name-only "$base" "$commit" -- backend/src backend/templates backend/config backend/public backend/migrations backend/composer.json backend/composer.lock backend/symfony.lock > "$stage/runtime.txt"
printf '%s\n' "${files[@]}" | cmp -s - "$stage/runtime.txt"
g show "$commit:ops/releases/deploy-starter-content-20261208.sh" | cmp -s - "${BASH_SOURCE[0]}"
for path in "${files[@]}" "${autoload_files[@]}";do test ! -L "$root/$path";if ! g cat-file -e "$base:$path" 2>/dev/null && [[ "$path" != backend/vendor/* ]];then test ! -e "$root/$path";fi;done
tree "$base" 704
prepare_autoload
if test "$mode" = --check;then echo 'PASS starter content preflight';exit;fi
if test "$mode" = --backup;then
 test ! -e "$stage/backup";mkdir -m700 "$stage/backup"
 for path in "${files[@]}" "${autoload_files[@]}";do if test -f "$root/$path";then mkdir -p "$stage/backup/$(dirname "$path")";cp -p "$root/$path" "$stage/backup/$path";fi;done
 cp "$app/var/deployed-release.json" "$stage/backup/deployed-release.json"
 sha256sum "$app/.env.local" "$app/.env.prod.local" "$app/var/private/sitewidget-help-token" "$app/var/private/service-information.json" > "$stage/backup/protected.sha256"
 find "$app/vendor" -type f ! -path "$app/vendor/composer/autoload_classmap.php" ! -path "$app/vendor/composer/autoload_static.php" -print0 | sort -z | xargs -0 sha256sum > "$stage/backup/vendor.sha256"
 docker exec projects-postgres-1 pg_dump -Fc -U postgres -d shopsbox > "$stage/backup/shopsbox-before.dump"
 docker exec -i projects-postgres-1 pg_restore --list < "$stage/backup/shopsbox-before.dump" > "$stage/backup/db-restore-list.txt"
 (cd "$stage/backup";find . -type f -exec sha256sum {} \; > "$stage/backup.sha256");tar -czf "$stage/backup.tar.gz" -C "$stage" backup backup.sha256
 echo 'PASS source/vendor/protected/database backup';exit
fi
test "$(cat "$stage/backup-download-verified")" = "$(sha256sum "$stage/backup.tar.gz" | cut -d' ' -f1)"
(cd "$stage/backup";sha256sum -c "$stage/backup.sha256" >/dev/null);sha256sum -c "$stage/backup/protected.sha256" >/dev/null;sha256sum -c "$stage/backup/vendor.sha256" >/dev/null
for path in "${files[@]}";do mkdir -p "$stage/candidate/$(dirname "$path")";g show "$commit:$path" > "$stage/candidate/$path";done
for path in "${autoload_files[@]}";do mkdir -p "$stage/candidate/$(dirname "$path")";cp "$stage/project/$path" "$stage/candidate/$path";done
trap failure ERR INT TERM
(set -o noclobber;printf '%s\n' "$commit" > "$flag")
workers_stop
receipt="$app/var/private/starter-content-${commit:0:12}";install -d -m700 "$receipt"
g show "$commit:ops/releases/owner-ui-followup-snapshot.sql" > "$receipt/snapshot.sql";pg < "$receipt/snapshot.sql" > "$receipt/before.json"
g show "$commit:ops/releases/verify-owner-support-user.php" > "$receipt/verify-owner-support-user.php"
g show "$commit:ops/releases/verify-variant-visibility.php" > "$receipt/verify-variant-visibility.php"
g show "$commit:ops/releases/verify-product-panel.php" > "$receipt/verify-product-panel.php"
g show "$commit:ops/releases/verify-storefront-scripts.php" > "$receipt/verify-storefront-scripts.php"
g show "$commit:ops/releases/verify-storefront-tools.php" > "$receipt/verify-storefront-tools.php"
g show "$commit:ops/releases/verify-starter-content.php" > "$receipt/verify-starter-content.php"
chown -R "$(docker exec projects-shopsbox-1 id -u www-data):$(docker exec projects-shopsbox-1 id -g www-data)" "$receipt"
for path in "${files[@]}" "${autoload_files[@]}";do publish "$stage/candidate/$path" "$path";done
console cache:clear
console lint:twig templates/tenant templates/storefront
docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php "/var/www/shopsbox/backend/var/private/starter-content-${commit:0:12}/verify-starter-content.php" "/var/www/shopsbox/backend/var/private/starter-content-${commit:0:12}/before.json" "/var/www/shopsbox/backend/var/private/starter-content-${commit:0:12}/snapshot.sql"
tree "$commit" 705
sha256sum -c "$stage/backup/protected.sha256" >/dev/null;sha256sum -c "$stage/backup/vendor.sha256" >/dev/null
g update-ref refs/heads/production "$commit" "$base"
docker exec -i -u root -w /var/www/shopsbox/backend projects-shopsbox-1 php /dev/stdin "$commit" "$base" <<'PHP'
<?php
$p='var/deployed-release.json';$d=json_decode(file_get_contents($p),true,512,JSON_THROW_ON_ERROR);$d['commit']=$argv[1];$d['baseline']=$argv[2];$d['published_at']=gmdate('Y-m-d\TH:i:s\Z');$d['starter_content']=true;$t=$p.'.panel-tmp';file_put_contents($t,json_encode($d,JSON_THROW_ON_ERROR)."\n");chmod($t,0644);rename($t,$p);
PHP
workers_start;close_gate;trap - ERR INT TERM
for host in shopsbox.ru demo-store.shopsbox.ru;do test "$(curl -sS --connect-timeout 3 --max-time 20 --resolve "$host:443:127.0.0.1" -o /dev/null -w '%{http_code}' "https://$host/")" = 200;done
echo "PASS starter content $commit; 55 migrations; 705 exact runtime files; dependency code unchanged; workers active; maintenance OFF"
