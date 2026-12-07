#!/usr/bin/env bash
set -Eeuo pipefail
main_pid=$BASHPID
umask 077
stage=${1:?stage} commit=${2:?commit} mode=${3:---check}
base=af7994b94fede1d33bad53705b23e788d4d08076
root=/srv/apps/shopsbox app=/srv/apps/shopsbox/backend repo=/srv/repos/shopsbox.git
flag="$app/var/editor-maintenance.flag" worker=shopsbox-commerce-heavy
[[ "$commit" =~ ^[a-f0-9]{40}$ ]]
test "$stage" = "/root/shopsbox-style-presets-${commit:0:12}"
case "$mode" in --check|--backup|--apply) ;; *) exit 1;; esac
autoload_files=(backend/vendor/composer/autoload_classmap.php backend/vendor/composer/autoload_static.php)
g(){ git --git-dir="$repo" "$@"; }
console(){ docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php bin/console "$@" --env=prod --no-debug --no-interaction; }
pg(){ docker exec -i projects-postgres-1 psql -XAtq -v ON_ERROR_STOP=1 -U postgres -d shopsbox "$@"; }
tree(){
 local snapshot="$stage/tree-$1" manifest="$stage/tree-$1.sha256"
 if test ! -f "$manifest";then
  test ! -e "$snapshot";mkdir -m700 "$snapshot"
  g archive "$1" backend/src backend/templates backend/config backend/public backend/migrations backend/composer.json backend/composer.lock backend/symfony.lock | tar -x -C "$snapshot"
  (cd "$snapshot";find . -type f ! -path './backend/config/services_test.yaml' -print0 | sort -z | xargs -0 sha256sum) > "$manifest"
 fi
 test "$(wc -l < "$manifest")" = "$2"
 (cd "$root";sha256sum -c "$manifest" >/dev/null)
 echo "PASS $2 exact runtime files"
}
publish(){ local tmp directory;directory=$(dirname "$root/$2");if test ! -d "$directory";then install -d -m755 "$directory";fi;tmp=$(mktemp "$directory/.style-presets.XXXXXXXX");install -m644 "$1" "$tmp";if test -f "$root/$2";then chown --reference="$root/$2" "$tmp";chmod --reference="$root/$2" "$tmp";fi;mv -fT "$tmp" "$root/$2"; }
mapfile -t files < <(g show "$commit:ops/releases/style-presets-20261207.files")
prepare_autoload(){
 local image path relative
 if test ! -f "$stage/autoload-ready.sha256";then
  test ! -e "$stage/project";mkdir -m700 "$stage/project"
  g archive "$commit" backend/src backend/composer.json backend/composer.lock backend/symfony.lock | tar -x -C "$stage/project"
  cp -a "$app/vendor" "$stage/project/backend/vendor"
  g show "$commit:ops/releases/verify-style-presets-autoload.php" > "$stage/verify-autoload.php"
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
 local current path;current=$(g rev-parse refs/heads/production);test "$current" = "$base" || test "$current" = "$commit" || return 1
 test "$(cat "$flag")" = "$commit" || return 1
 for path in "${files[@]}" "${autoload_files[@]}";do
  if test -f "$stage/backup/$path";then cmp -s "$root/$path" "$stage/candidate/$path" || cmp -s "$root/$path" "$stage/backup/$path" || return 1;publish "$stage/backup/$path" "$path" || return 1
  elif test -e "$root/$path";then cmp -s "$root/$path" "$stage/candidate/$path" || return 1;g cat-file -e "$base:$path" 2>/dev/null && return 1;rm -- "$root/$path";fi
 done
 cp "$stage/backup/deployed-release.json" "$app/var/deployed-release.json"
 if test "$current" = "$commit";then g update-ref refs/heads/production "$base" "$commit";fi
 console cache:clear && tree "$base" 669 && systemctl start "$worker" && systemctl is-active --quiet "$worker" && close_gate
}
failure(){ local code=$?;test "$code" != 0 || code=1;if test "$BASHPID" != "$main_pid";then exit "$code";fi;echo "Release stopped at line ${BASH_LINENO[0]}" >&2;trap - ERR INT TERM;rollback || echo 'Rollback needs inspection; maintenance retained' >&2;exit "$code"; }
exec 9>"$app/var/shopsbox-git-deploy.lock";flock -n 9
test "$(g rev-parse refs/heads/production)" = "$base"
test "$(g rev-parse refs/heads/staged-style-presets-${commit:0:12})" = "$commit"
test ! -e "$flag"
systemctl is-active --quiet "$worker"
test "$(pg -c 'SELECT count(*) FROM doctrine_migration_versions')" = 54
g diff --name-only "$base" "$commit" -- backend/src backend/templates backend/config backend/public backend/migrations backend/composer.json backend/composer.lock backend/symfony.lock > "$stage/runtime.txt"
printf '%s\n' "${files[@]}" | cmp -s - "$stage/runtime.txt"
g show "$commit:ops/releases/deploy-style-presets-20261207.sh" | cmp -s - "${BASH_SOURCE[0]}"
for path in "${files[@]}" "${autoload_files[@]}";do test ! -L "$root/$path";if ! g cat-file -e "$base:$path" 2>/dev/null && [[ "$path" != backend/vendor/* ]];then test ! -e "$root/$path";fi;done
tree "$base" 669
prepare_autoload
if test "$mode" = --check;then echo 'PASS buyers/style presets preflight';exit;fi
if test "$mode" = --backup;then
 test ! -e "$stage/backup";mkdir -m700 "$stage/backup"
 for path in "${files[@]}" "${autoload_files[@]}";do if test -f "$root/$path";then mkdir -p "$stage/backup/$(dirname "$path")";cp -p "$root/$path" "$stage/backup/$path";fi;done
 cp "$app/var/deployed-release.json" "$stage/backup/deployed-release.json"
 sha256sum "$app/.env.local" "$app/.env.prod.local" "$app/var/private/sitewidget-help-token" "$app/var/private/service-information.json" > "$stage/backup/protected.sha256"
 docker exec projects-postgres-1 pg_dump -Fc -U postgres -d shopsbox > "$stage/backup/shopsbox-before.dump"
 docker exec -i projects-postgres-1 pg_restore --list < "$stage/backup/shopsbox-before.dump" > "$stage/backup/db-restore-list.txt"
 (cd "$stage/backup";find . -type f -exec sha256sum {} \; > "$stage/backup.sha256")
 tar -czf "$stage/backup.tar.gz" -C "$stage" backup backup.sha256
 echo 'PASS source/autoload/protected/database backup';exit
fi
test "$(cat "$stage/backup-download-verified")" = "$(sha256sum "$stage/backup.tar.gz" | cut -d' ' -f1)"
(cd "$stage/backup";sha256sum -c "$stage/backup.sha256")
sha256sum -c "$stage/backup/protected.sha256" >/dev/null
for path in "${files[@]}";do mkdir -p "$stage/candidate/$(dirname "$path")";g show "$commit:$path" > "$stage/candidate/$path";done
for path in "${autoload_files[@]}";do mkdir -p "$stage/candidate/$(dirname "$path")";cp "$stage/project/$path" "$stage/candidate/$path";done
trap failure ERR INT TERM
(set -o noclobber;printf '%s\n' "$commit" > "$flag")
test "$(curl -sS --connect-timeout 3 --max-time 20 --resolve shopsbox.ru:443:127.0.0.1 -o /dev/null -w '%{http_code}' https://shopsbox.ru/owner)" = 503
systemctl stop "$worker"
if docker inspect "$worker" >/dev/null 2>&1;then docker stop --time 30 "$worker" >/dev/null;fi
case "$(systemctl is-active "$worker" || true)" in inactive|failed) ;; *) exit 1;; esac
test "$(systemctl show --property=MainPID --value "$worker")" = 0
test "$(docker inspect --format '{{.State.Running}}' "$worker" 2>/dev/null || true)" != true
receipt="$app/var/private/style-presets-${commit:0:12}"
install -d -m700 "$receipt"
g show "$commit:ops/releases/style-presets-snapshot.sql" > "$receipt/snapshot.sql"
pg < "$receipt/snapshot.sql" > "$receipt/before.json"
for name in verify-style-presets.php verify-variant-creation.php;do g show "$commit:ops/releases/$name" > "$receipt/$name";done
chown -R "$(docker exec projects-shopsbox-1 id -u www-data):$(docker exec projects-shopsbox-1 id -g www-data)" "$receipt"
install -d -m755 "$app/public/assets/system-media/banners"
for path in "${files[@]}" "${autoload_files[@]}";do publish "$stage/candidate/$path" "$path";done
console cache:clear
console lint:twig templates/commerce templates/tenant templates/storefront
docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php "/var/www/shopsbox/backend/var/private/style-presets-${commit:0:12}/verify-style-presets.php" "/var/www/shopsbox/backend/var/private/style-presets-${commit:0:12}/before.json" "/var/www/shopsbox/backend/var/private/style-presets-${commit:0:12}/snapshot.sql"
tree "$commit" 683
sha256sum -c "$stage/backup/protected.sha256" >/dev/null
for path in "${autoload_files[@]}";do cmp -s "$root/$path" "$stage/project/$path";done
g update-ref refs/heads/production "$commit" "$base"
docker exec -i -u root -w /var/www/shopsbox/backend projects-shopsbox-1 php /dev/stdin "$commit" "$base" <<'PHP'
<?php
$p='var/deployed-release.json';$d=json_decode(file_get_contents($p),true,512,JSON_THROW_ON_ERROR);$d['commit']=$argv[1];$d['baseline']=$argv[2];$d['published_at']=gmdate('Y-m-d\TH:i:s\Z');$d['style_presets']=true;$t=$p.'.style-presets-tmp';file_put_contents($t,json_encode($d,JSON_THROW_ON_ERROR)."\n");chmod($t,0644);rename($t,$p);
PHP
systemctl start "$worker"
systemctl is-active --quiet "$worker"
close_gate
trap - ERR INT TERM
for host in shopsbox.ru demo-store.shopsbox.ru;do test "$(curl -sS --connect-timeout 3 --max-time 20 --resolve "$host:443:127.0.0.1" -o /dev/null -w '%{http_code}' "https://$host/")" = 200;done
echo "PASS buyers/style presets $commit; 54 migrations; 683 runtime files; worker running; maintenance OFF"
