#!/usr/bin/env bash
set -Eeuo pipefail
umask 077
root=/srv/apps/shopsbox app=/srv/apps/shopsbox/backend
dir="$app/var/private/delete-tea-account-20261208"
inside=/var/www/shopsbox/backend/var/private/delete-tea-account-20261208
flag="$app/var/editor-maintenance.flag" token=delete-tea-account-20261208
workers=(shopsbox-commerce-heavy shopsbox-commerce-notifications)
mode=${1:?mode}
case "$mode" in backup|apply) ;; *) exit 1;; esac
exec 9>"$app/var/shopsbox-git-deploy.lock";flock -n 9
php(){ docker exec -u root -w /var/www/shopsbox/backend projects-shopsbox-1 php "$inside/reset.php" "$@"; }
workers_start(){ local worker;for worker in "${workers[@]}";do systemctl start "$worker";systemctl is-active --quiet "$worker";done; }
workers_stop(){ local worker;for worker in "${workers[@]}";do systemctl stop "$worker";if docker inspect "$worker" >/dev/null 2>&1;then docker stop --time 30 "$worker" >/dev/null;fi;case "$(systemctl is-active "$worker" || true)" in inactive|failed) ;; *) return 1;; esac;test "$(systemctl show --property=MainPID --value "$worker")" = 0;test "$(docker inspect --format '{{.State.Running}}' "$worker" 2>/dev/null || true)" != true;done; }
if test "$mode" = backup;then
 test ! -e "$flag";test ! -e "$dir/backup";test ! -e "$dir/quarantine"
 for worker in "${workers[@]}";do systemctl is-active --quiet "$worker";done
 (set -o noclobber;printf '%s\n' "$token" > "$flag")
 workers_stop
 mkdir -m700 "$dir/backup" "$dir/backup/sessions"
 git --git-dir=/srv/repos/shopsbox.git rev-parse refs/heads/production > "$dir/backup/production-commit"
 php backup-files
 store=$(docker exec -u root -w /var/www/shopsbox/backend projects-shopsbox-1 php -r '$v=json_decode(file_get_contents("var/private/delete-tea-account-20261208/expected-ids.json"),true,512,JSON_THROW_ON_ERROR);echo $v["store"];')
 [[ "$store" =~ ^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$ ]]
 target="$app/var/storage/files/stores/$store"
 test "$(readlink -f "$target")" = "$target";test -d "$target";test ! -L "$target"
 tar -czf "$dir/backup/tea-media.tar.gz" -C "$app/var/storage/files" "stores/$store"
 docker exec projects-postgres-1 pg_dump -Fc -U postgres -d shopsbox > "$dir/backup/shopsbox-before.dump"
 docker exec -i projects-postgres-1 pg_restore --list < "$dir/backup/shopsbox-before.dump" > "$dir/backup/restore-list.txt"
 (cd "$dir/backup";find . -type f -print0 | sort -z | xargs -0 sha256sum) > "$dir/backup.sha256"
 tar -czf "$dir/backup.tar.gz" -C "$dir" backup backup.sha256
 echo 'PASS full database, scoped media and target-session backup ready; maintenance retained until verified apply'
 exit
fi
test "$(cat "$flag")" = "$token"
test "$(cat "$dir/backup-download-verified")" = "$(sha256sum "$dir/backup.tar.gz" | cut -d' ' -f1)"
(cd "$dir/backup";sha256sum -c "$dir/backup.sha256" >/dev/null)
test "$(git --git-dir=/srv/repos/shopsbox.git rev-parse refs/heads/production)" = "$(cat "$dir/backup/production-commit")"
for worker in "${workers[@]}";do test "$(systemctl show --property=MainPID --value "$worker")" = 0;done
php rehearse
php apply
php verify
workers_start
test "$(cat "$flag")" = "$token";rm -- "$flag"
test "$(curl -A ShopsBoxReleaseVerifierBot/1.0 -sS --max-time 20 --resolve shopsbox.ru:443:127.0.0.1 -o /dev/null -w '%{http_code}' https://shopsbox.ru/register)" = 200
test "$(curl -A ShopsBoxReleaseVerifierBot/1.0 -sS --max-time 20 --resolve tea.shopsbox.ru:443:127.0.0.1 -o /dev/null -w '%{http_code}' https://tea.shopsbox.ru/)" = 404
echo 'PASS fresh registration reachable; old tea host closed; workers active; maintenance OFF; runtime unchanged'
