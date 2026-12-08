#!/usr/bin/env bash
set -Eeuo pipefail
main_pid=$BASHPID
umask 077
stage=${1:?stage} commit=${2:?commit} mode=${3:---check}
base=ec8d484f618838e648a8908f7193bf40258d4519
root=/srv/apps/shopsbox app=/srv/apps/shopsbox/backend repo=/srv/repos/shopsbox.git
flag="$app/var/editor-maintenance.flag"
workers=(shopsbox-commerce-heavy shopsbox-commerce-notifications)
[[ "$commit" =~ ^[a-f0-9]{40}$ ]]
test "$stage" = "/root/shopsbox-storefront-tools-${commit:0:12}"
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
mapfile -t files < <(g show "$commit:ops/releases/storefront-tools-20261208.files")
close_gate(){ test "$(cat "$flag")" = "$commit" && rm -- "$flag"; }
rollback(){
 trap - ERR INT TERM
 local path current;current=$(g rev-parse refs/heads/production);test "$current" = "$base" || test "$current" = "$commit" || return 1;test "$(cat "$flag")" = "$commit" || return 1
 for path in "${files[@]}";do if test -f "$stage/backup/$path";then cmp -s "$root/$path" "$stage/candidate/$path" || cmp -s "$root/$path" "$stage/backup/$path" || return 1;publish "$stage/backup/$path" "$path" || return 1;elif test -e "$root/$path";then cmp -s "$root/$path" "$stage/candidate/$path" || return 1;g cat-file -e "$base:$path" 2>/dev/null && return 1;rm -- "$root/$path";fi;done
 cp "$stage/backup/deployed-release.json" "$app/var/deployed-release.json";if test "$current" = "$commit";then g update-ref refs/heads/production "$base" "$commit";fi
 console cache:clear && tree "$base" 699 && sha256sum -c "$stage/backup/vendor.sha256" >/dev/null && workers_start && close_gate
}
failure(){ local code=$?;test "$code" != 0 || code=1;if test "$BASHPID" != "$main_pid";then exit "$code";fi;trap - ERR INT TERM;rollback || echo 'Rollback needs inspection; maintenance retained' >&2;exit "$code"; }
exec 9>"$app/var/shopsbox-git-deploy.lock";flock -n 9
test "$(g rev-parse refs/heads/production)" = "$base"
test "$(g rev-parse refs/heads/staged-storefront-tools-${commit:0:12})" = "$commit"
test ! -e "$flag";workers_active
test "$(pg -c 'SELECT count(*) FROM doctrine_migration_versions')" = 55
g diff --name-only "$base" "$commit" -- backend/src backend/templates backend/config backend/public backend/migrations backend/composer.json backend/composer.lock backend/symfony.lock > "$stage/runtime.txt"
printf '%s\n' "${files[@]}" | cmp -s - "$stage/runtime.txt"
g show "$commit:ops/releases/deploy-storefront-tools-20261208.sh" | cmp -s - "${BASH_SOURCE[0]}"
for path in "${files[@]}";do test ! -L "$root/$path";if ! g cat-file -e "$base:$path" 2>/dev/null;then test ! -e "$root/$path";fi;done
tree "$base" 699
if test "$mode" = --check;then echo 'PASS storefront tools preflight';exit;fi
if test "$mode" = --backup;then
 test ! -e "$stage/backup";mkdir -m700 "$stage/backup"
 for path in "${files[@]}";do if test -f "$root/$path";then mkdir -p "$stage/backup/$(dirname "$path")";cp -p "$root/$path" "$stage/backup/$path";fi;done
 cp "$app/var/deployed-release.json" "$stage/backup/deployed-release.json"
 sha256sum "$app/.env.local" "$app/.env.prod.local" "$app/var/private/sitewidget-help-token" "$app/var/private/service-information.json" > "$stage/backup/protected.sha256"
 find "$app/vendor" -type f -print0 | sort -z | xargs -0 sha256sum > "$stage/backup/vendor.sha256"
 docker exec projects-postgres-1 pg_dump -Fc -U postgres -d shopsbox > "$stage/backup/shopsbox-before.dump"
 docker exec -i projects-postgres-1 pg_restore --list < "$stage/backup/shopsbox-before.dump" > "$stage/backup/db-restore-list.txt"
 (cd "$stage/backup";find . -type f -exec sha256sum {} \; > "$stage/backup.sha256");tar -czf "$stage/backup.tar.gz" -C "$stage" backup backup.sha256
 echo 'PASS source/vendor/protected/database backup';exit
fi
test "$(cat "$stage/backup-download-verified")" = "$(sha256sum "$stage/backup.tar.gz" | cut -d' ' -f1)"
(cd "$stage/backup";sha256sum -c "$stage/backup.sha256" >/dev/null);sha256sum -c "$stage/backup/protected.sha256" >/dev/null;sha256sum -c "$stage/backup/vendor.sha256" >/dev/null
for path in "${files[@]}";do mkdir -p "$stage/candidate/$(dirname "$path")";g show "$commit:$path" > "$stage/candidate/$path";done
trap failure ERR INT TERM
(set -o noclobber;printf '%s\n' "$commit" > "$flag")
workers_stop
receipt="$app/var/private/storefront-tools-${commit:0:12}";install -d -m700 "$receipt"
g show "$commit:ops/releases/owner-ui-followup-snapshot.sql" > "$receipt/snapshot.sql";pg < "$receipt/snapshot.sql" > "$receipt/before.json"
g show "$commit:ops/releases/verify-owner-support-user.php" > "$receipt/verify-owner-support-user.php"
g show "$commit:ops/releases/verify-variant-visibility.php" > "$receipt/verify-variant-visibility.php"
g show "$commit:ops/releases/verify-product-panel.php" > "$receipt/verify-product-panel.php"
g show "$commit:ops/releases/verify-storefront-scripts.php" > "$receipt/verify-storefront-scripts.php"
g show "$commit:ops/releases/verify-storefront-tools.php" > "$receipt/verify-storefront-tools.php"
chown -R "$(docker exec projects-shopsbox-1 id -u www-data):$(docker exec projects-shopsbox-1 id -g www-data)" "$receipt"
for path in "${files[@]}";do publish "$stage/candidate/$path" "$path";done
console cache:clear
console lint:twig templates/tenant templates/storefront
docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php "/var/www/shopsbox/backend/var/private/storefront-tools-${commit:0:12}/verify-storefront-tools.php" "/var/www/shopsbox/backend/var/private/storefront-tools-${commit:0:12}/before.json" "/var/www/shopsbox/backend/var/private/storefront-tools-${commit:0:12}/snapshot.sql"
tree "$commit" 704
sha256sum -c "$stage/backup/protected.sha256" >/dev/null;sha256sum -c "$stage/backup/vendor.sha256" >/dev/null
g update-ref refs/heads/production "$commit" "$base"
docker exec -i -u root -w /var/www/shopsbox/backend projects-shopsbox-1 php /dev/stdin "$commit" "$base" <<'PHP'
<?php
$p='var/deployed-release.json';$d=json_decode(file_get_contents($p),true,512,JSON_THROW_ON_ERROR);$d['commit']=$argv[1];$d['baseline']=$argv[2];$d['published_at']=gmdate('Y-m-d\TH:i:s\Z');$d['storefront_tools']=true;$t=$p.'.panel-tmp';file_put_contents($t,json_encode($d,JSON_THROW_ON_ERROR)."\n");chmod($t,0644);rename($t,$p);
PHP
workers_start;close_gate;trap - ERR INT TERM
for host in shopsbox.ru demo-store.shopsbox.ru;do test "$(curl -sS --connect-timeout 3 --max-time 20 --resolve "$host:443:127.0.0.1" -o /dev/null -w '%{http_code}' "https://$host/")" = 200;done
echo "PASS storefront tools $commit; 55 migrations; 704 exact runtime files; vendor unchanged; workers active; maintenance OFF"
