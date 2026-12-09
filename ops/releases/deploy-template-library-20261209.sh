#!/usr/bin/env bash
set -Eeuo pipefail
main_pid=$BASHPID
umask 077
stage=${1:?stage} commit=${2:?commit} mode=${3:---check}
base=7c1e2bde86ea600b148be906beaeb338326d6bc1
root=/srv/apps/shopsbox app=/srv/apps/shopsbox/backend repo=/srv/repos/shopsbox.git
flag="$app/var/editor-maintenance.flag"
workers=(shopsbox-commerce-heavy shopsbox-commerce-notifications)
autoload_files=(backend/vendor/composer/autoload_classmap.php backend/vendor/composer/autoload_static.php)
runtime=(backend/src backend/templates backend/config backend/public backend/migrations backend/resources backend/composer.json backend/composer.lock backend/symfony.lock)
[[ "$commit" =~ ^[a-f0-9]{40}$ ]]
test "$stage" = "/root/shopsbox-template-library-${commit:0:12}"
test -d "$stage" && test ! -L "$stage"
case "$mode" in --check|--backup|--apply) ;; *) exit 1;; esac
g(){ git --git-dir="$repo" "$@"; }
console(){ docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php bin/console "$@" --env=prod --no-debug --no-interaction; }
pg(){ docker exec -i projects-postgres-1 psql -XAtq -v ON_ERROR_STOP=1 -U postgres -d shopsbox "$@"; }
workers_active(){ local worker;for worker in "${workers[@]}";do systemctl is-active --quiet "$worker" || return 1;done; }
workers_start(){ local worker;for worker in "${workers[@]}";do systemctl start "$worker" || return 1;done;workers_active; }
workers_stop(){ local worker;for worker in "${workers[@]}";do systemctl stop "$worker";if docker inspect "$worker" >/dev/null 2>&1;then docker stop --time 30 "$worker" >/dev/null;fi;test "$(systemctl show --property=MainPID --value "$worker")" = 0;test "$(docker inspect --format '{{.State.Running}}' "$worker" 2>/dev/null || true)" != true;done; }
tree(){
 local ref=$1 snapshot="$stage/tree-$1" manifest="$stage/tree-$1.sha256" path
 if test ! -f "$manifest";then
  test ! -e "$snapshot";mkdir -m700 "$snapshot";g archive "$ref" backend | tar -x -C "$snapshot"
  : > "$manifest"
  while IFS= read -r path;do test "$path" = backend/config/services_test.yaml && continue;test -f "$snapshot/$path"; (cd "$snapshot";sha256sum "$path") >> "$manifest";done < <(g ls-tree -r --name-only "$ref" -- "${runtime[@]}")
 fi
 (cd "$root";sha256sum -c "$manifest" >/dev/null);echo "PASS $(wc -l < "$manifest") exact runtime files"
}
publish(){ local tmp directory;directory=$(dirname "$root/$2");test -d "$directory" || install -d -m755 "$directory";tmp=$(mktemp "$directory/.template-release.XXXXXXXX");install -m644 "$1" "$tmp";if test -f "$root/$2";then chown --reference="$root/$2" "$tmp";chmod --reference="$root/$2" "$tmp";fi;mv -fT "$tmp" "$root/$2"; }
prepare_autoload(){
 local image path relative
 if test ! -f "$stage/autoload-ready.sha256";then
  test ! -e "$stage/project";mkdir -m700 "$stage/project"
  g archive "$commit" backend/src backend/composer.json backend/composer.lock backend/symfony.lock | tar -x -C "$stage/project"
  cp -a "$app/vendor" "$stage/project/backend/vendor"
  g show "$commit:ops/releases/verify-template-autoload.php" > "$stage/verify-autoload.php"
  image=$(docker inspect --format '{{.Image}}' projects-shopsbox-1)
  docker run --rm --network none --entrypoint php -e COMPOSER_ALLOW_SUPERUSER=1 --mount "type=bind,source=$stage/project,target=/var/www/shopsbox" -w /var/www/shopsbox/backend "$image" /usr/local/bin/composer dump-autoload --classmap-authoritative --no-dev --no-scripts --no-plugins --no-interaction
  docker run --rm --network none --entrypoint php --mount "type=bind,source=$stage/project,target=/var/www/shopsbox,readonly" --mount "type=bind,source=$app/vendor,target=/baseline/vendor,readonly" --mount "type=bind,source=$stage/verify-autoload.php,target=/verify.php,readonly" -w /var/www/shopsbox/backend "$image" /verify.php /baseline /var/www/shopsbox/backend
  : > "$stage/autoload-diff.txt"
  for path in "$app/vendor/composer/"*.php "$app/vendor/composer/"*.json "$app/vendor/autoload.php" "$app/vendor/autoload_runtime.php";do relative=${path#"$app/"};if ! cmp -s "$path" "$stage/project/backend/$relative";then printf 'backend/%s\n' "$relative" >> "$stage/autoload-diff.txt";fi;done
  printf '%s\n' "${autoload_files[@]}" | cmp -s - "$stage/autoload-diff.txt"
  sha256sum "$app/vendor/autoload.php" "$app/vendor/autoload_runtime.php" "$app/vendor/composer/"*.php "$app/vendor/composer/"*.json > "$stage/autoload-before.sha256"
  for path in "${autoload_files[@]}";do sha256sum "$stage/project/$path";done > "$stage/autoload-ready.sha256"
 fi
 sha256sum -c "$stage/autoload-before.sha256" >/dev/null;sha256sum -c "$stage/autoload-ready.sha256" >/dev/null
}
close_gate(){ test "$(cat "$flag")" = "$commit" && rm -- "$flag"; }
health(){ local port=$1 host=$2 path=$3;test "$(curl -sS --connect-timeout 3 --max-time 30 -H "Host: $host" -o /dev/null -w '%{http_code}' "http://127.0.0.1:$port$path")" = 200; }
rollback(){
 trap - ERR INT TERM
 local path current;current=$(g rev-parse refs/heads/production);test "$current" = "$base" || test "$current" = "$commit" || return 1;test "$(cat "$flag")" = "$commit" || return 1
 for path in "${files[@]}" "${autoload_files[@]}";do
  if test -f "$stage/backup/$path";then cmp -s "$root/$path" "$stage/candidate/$path" || cmp -s "$root/$path" "$stage/backup/$path" || return 1;publish "$stage/backup/$path" "$path" || return 1
  elif test -e "$root/$path";then cmp -s "$root/$path" "$stage/candidate/$path" || return 1;g cat-file -e "$base:$path" 2>/dev/null && return 1;rm -- "$root/$path";fi
 done
 # All five migrations are additive/backward-compatible. Retain schema and any history, never restore an old DB over newer orders.
 cp "$stage/backup/deployed-release.json" "$app/var/deployed-release.json"
 if test "$current" = "$commit";then g update-ref refs/heads/production "$base" "$commit";fi
 console cache:clear && tree "$base" && sha256sum -c "$stage/backup/vendor.sha256" >/dev/null && health 8082 shopsbox.ru / && workers_start && close_gate
}
failure(){ local code=$?;test "$code" != 0 || code=1;if test "$BASHPID" != "$main_pid";then exit "$code";fi;echo "Release stopped at line ${BASH_LINENO[0]}" >&2;trap - ERR INT TERM;rollback || echo 'Rollback needs inspection; maintenance retained' >&2;exit "$code"; }
exec 9>"$app/var/shopsbox-git-deploy.lock";flock -n 9
test "$(g rev-parse refs/heads/production)" = "$base"
test "$(g rev-parse refs/heads/staged-template-library-${commit:0:12})" = "$commit"
test ! -e "$flag";workers_active
test "$(pg -c 'SELECT count(*) FROM doctrine_migration_versions')" = 55
test "$(df -B1 --output=avail / | tail -1)" -gt 5368709120
test -z "$(g diff --name-only --diff-filter=D "$base" "$commit" -- "${runtime[@]}")"
g diff --quiet "$base" "$commit" -- backend/composer.json backend/composer.lock backend/symfony.lock
mapfile -t files < <(g diff --name-only "$base" "$commit" -- "${runtime[@]}")
test "${#files[@]}" -gt 100
g show "$commit:ops/releases/deploy-template-library-20261209.sh" | cmp -s - "${BASH_SOURCE[0]}"
for path in "${files[@]}";do test ! -L "$root/$path";if ! g cat-file -e "$base:$path" 2>/dev/null;then test ! -e "$root/$path";fi;done
tree "$base";prepare_autoload
if test "$mode" = --check;then echo 'PASS template release preflight';exit;fi
if test "$mode" = --backup;then
 test ! -e "$stage/backup";mkdir -m700 "$stage/backup"
 for path in "${files[@]}" "${autoload_files[@]}";do if test -f "$root/$path";then mkdir -p "$stage/backup/$(dirname "$path")";cp -p "$root/$path" "$stage/backup/$path";fi;done
 cp "$app/var/deployed-release.json" "$stage/backup/deployed-release.json"
 sha256sum "$app/.env.local" "$app/.env.prod.local" "$app/var/private/sitewidget-help-token" "$app/var/private/service-information.json" > "$stage/backup/protected.sha256"
 find "$app/vendor" -type f ! -path "$app/vendor/composer/autoload_classmap.php" ! -path "$app/vendor/composer/autoload_static.php" -print0 | sort -z | xargs -0 sha256sum > "$stage/backup/vendor.sha256"
 docker exec projects-postgres-1 pg_dump -Fc -U postgres -d shopsbox > "$stage/backup/shopsbox-before.dump"
 docker exec -i projects-postgres-1 pg_restore --list < "$stage/backup/shopsbox-before.dump" > "$stage/backup/db-restore-list.txt"
 (cd "$stage/backup";find . -type f -exec sha256sum {} \; > "$stage/backup.sha256")
 tar -czf "$stage/backup.tar.gz" -C "$stage" backup backup.sha256
 sha256sum "$stage/backup.tar.gz" > "$stage/backup.tar.gz.sha256"
 echo 'PASS source/vendor/protected/database backup';exit
fi
test "$(cat "$stage/backup-download-verified")" = "$(sha256sum "$stage/backup.tar.gz" | cut -d' ' -f1)"
(cd "$stage/backup";sha256sum -c "$stage/backup.sha256" >/dev/null);sha256sum -c "$stage/backup/protected.sha256" >/dev/null;sha256sum -c "$stage/backup/vendor.sha256" >/dev/null
test ! -e "$stage/candidate";mkdir -m700 "$stage/candidate"
g archive "$commit" "${files[@]}" | tar -x -C "$stage/candidate"
for path in "${autoload_files[@]}";do mkdir -p "$stage/candidate/$(dirname "$path")";cp "$stage/project/$path" "$stage/candidate/$path";done
g show "$commit:ops/releases/verify-template-release.php" > "$stage/verify-template-release.php"
trap failure ERR INT TERM
(set -o noclobber;printf '%s\n' "$commit" > "$flag")
for host in shopsbox.ru demo-store.shopsbox.ru;do test "$(curl -sS --connect-timeout 3 --max-time 20 --resolve "$host:443:127.0.0.1" -o /dev/null -w '%{http_code}' "https://$host/")" = 503;done
workers_stop
sleep 65
pg -c "SELECT format('SELECT %L,md5(COALESCE(jsonb_agg(x.row ORDER BY x.row::text),''[]''::jsonb)::text) FROM (SELECT to_jsonb(t)-''merchandising''-''discount_minor''-''discount_snapshot'' AS row FROM %I t) x;',tablename,tablename) FROM pg_tables WHERE schemaname='public' AND tablename<>'doctrine_migration_versions' ORDER BY tablename" > "$stage/business-snapshot.sql"
pg < "$stage/business-snapshot.sql" > "$stage/business-before.txt"
for path in "${files[@]}" "${autoload_files[@]}";do publish "$stage/candidate/$path" "$path";done
console doctrine:migrations:migrate --all-or-nothing
test "$(pg -c 'SELECT count(*) FROM doctrine_migration_versions')" = 60
pg < "$stage/business-snapshot.sql" > "$stage/business-after.txt";cmp "$stage/business-before.txt" "$stage/business-after.txt"
console cache:clear
console lint:twig templates
console lint:container
receipt="$app/var/private/template-library-${commit:0:12}";install -d -m755 "$receipt";install -m644 "$stage/verify-template-release.php" "$receipt/verify.php"
docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php "/var/www/shopsbox/backend/var/private/template-library-${commit:0:12}/verify.php"
tree "$commit"
sha256sum -c "$stage/backup/protected.sha256" >/dev/null;sha256sum -c "$stage/backup/vendor.sha256" >/dev/null
for path in / /templates /templates/demo/flowers--botanical /templates/demo/gifts--workshop;do health 8082 shopsbox.ru "$path";done
health 8082 demo-store.shopsbox.ru /products
g update-ref refs/heads/production "$commit" "$base"
docker exec -i -u root -w /var/www/shopsbox/backend projects-shopsbox-1 php /dev/stdin "$commit" "$base" <<'PHP'
<?php
$p='var/deployed-release.json';$d=json_decode(file_get_contents($p),true,512,JSON_THROW_ON_ERROR);$d['commit']=$argv[1];$d['baseline']=$argv[2];$d['published_at']=gmdate('Y-m-d\TH:i:s\Z');$d['template_library']=true;$t=$p.'.template-tmp';file_put_contents($t,json_encode($d,JSON_THROW_ON_ERROR)."\n");chmod($t,0644);rename($t,$p);
PHP
workers_start;close_gate;trap - ERR INT TERM
for host in shopsbox.ru demo-store.shopsbox.ru;do test "$(curl -sS --connect-timeout 3 --max-time 30 --resolve "$host:443:127.0.0.1" -o /dev/null -w '%{http_code}' "https://$host/")" = 200;done
echo "PASS template library $commit; 60 migrations; existing business data unchanged; workers active; maintenance OFF"
