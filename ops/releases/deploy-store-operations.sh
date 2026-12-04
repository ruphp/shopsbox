#!/usr/bin/env bash
set -Eeuo pipefail
main_pid=$BASHPID
umask 077
stage=${1:?stage} commit=${2:?commit} mode=${3:---check}
base=85c220a9fce4ef68b5291f93ee4f5eee900664b1
[[ "$commit" =~ ^[a-f0-9]{40}$ ]]
test "$stage" = "/root/shopsbox-operations-${commit:0:12}"
case "$mode" in --check|--backup|--apply|--rollback) ;; *) exit 1;; esac
root=/srv/apps/shopsbox app=/srv/apps/shopsbox/backend repo=/srv/repos/shopsbox.git
flag="$app/var/editor-maintenance.flag"
backup="$stage/backup"
g() { git --git-dir="$repo" "$@"; }
console() { docker compose -p projects -f /srv/apps/compose.json run --rm --no-deps -T --user www-data --workdir /var/www/shopsbox/backend --entrypoint php shopsbox bin/console "$@" --env=prod --no-debug --no-interaction; }
status() { curl -sS --connect-timeout 3 --max-time 20 --resolve "$1:443:127.0.0.1" -o /dev/null -w '%{http_code}' "https://$1$2"; }
health() { test "$(status shopsbox.ru /)" = "$1" && test "$(status demo-store.shopsbox.ru /products)" = "$1"; }
safe() {
    local file=$1 current=$root part
    [[ "$file" =~ ^backend/[a-zA-Z0-9_./-]+$ ]] && [[ "$file" != *..* ]]
    case "$file" in backend/src/*|backend/templates/*|backend/config/packages/messenger.yaml|backend/public/assets/commerce.css|backend/public/assets/commerce.js|backend/public/assets/editor-navigation.css|backend/migrations/Version202612040[1-5]0000.php|backend/composer.json|backend/composer.lock|backend/symfony.lock) ;; *) return 1;; esac
    local IFS=/;for part in $file;do current="$current/$part";test ! -L "$current" || return 1;done
}
write_files() {
    local file parent tmp
    while IFS= read -r file;do
        safe "$file";parent="$root/${file%/*}";install -d -m 755 "$parent"
        tmp=$(mktemp "$parent/.operations.XXXXXXXX");install -m 644 "$stage/source/$file" "$tmp";mv -fT "$tmp" "$root/$file"
        cmp "$stage/source/$file" "$root/$file"
    done < "$stage/runtime.txt"
}
protected() {
    (cd "$app";sha256sum .env.local .env.prod.local var/private/service-information.json var/private/sitewidget-help-token)
    docker exec projects-postgres-1 psql -XAtq -U postgres -d shopsbox -c "SELECT 'stores|'||md5(COALESCE(string_agg(row_to_json(s)::text,'|' ORDER BY id),'')) FROM stores s; SELECT 'users|'||md5(COALESCE(string_agg(row_to_json(u)::text,'|' ORDER BY id),'')) FROM users u; SELECT 'roles|'||md5(COALESCE(string_agg(row_to_json(r)::text,'|' ORDER BY id),'')) FROM user_roles r;"
}
stop_workers() {
    for unit in shopsbox-commerce-notifications.service shopsbox-commerce-heavy.service shopsbox-commerce-cleanup.timer;do systemctl stop "$unit" 2>/dev/null || true;done
}
rollback() {
    trap - ERR INT TERM
    test -f "$backup/complete" || return 1
    touch "$flag";stop_workers
    for unit in shopsbox-commerce-notifications.service shopsbox-commerce-heavy.service shopsbox-commerce-cleanup.service shopsbox-commerce-cleanup.timer;do
        if test -f "/etc/systemd/system/$unit" && cmp -s "$stage/$unit" "/etc/systemd/system/$unit";then systemctl disable "$unit" 2>/dev/null || true;rm -f "/etc/systemd/system/$unit";fi
    done
    if test -f /etc/shopsbox-commerce/worker.env && cmp -s "$stage/worker.env" /etc/shopsbox-commerce/worker.env;then rm -f /etc/shopsbox-commerce/worker.env;fi
    if test -f /usr/local/lib/shopsbox-commerce/worker.sh && cmp -s "$stage/source/ops/releases/shopsbox-commerce-worker.sh" /usr/local/lib/shopsbox-commerce/worker.sh;then rm -f /usr/local/lib/shopsbox-commerce/worker.sh;fi
    systemctl daemon-reload
    docker stop --time 65 projects-shopsbox-1 >/dev/null || return 1
    local file
    while IFS= read -r file;do
        safe "$file" || return 1
        if test -f "$root/$file";then
            if ! cmp -s "$stage/source/$file" "$root/$file";then test -f "$backup/source/$file" && cmp -s "$backup/source/$file" "$root/$file" || return 1;fi
        fi
    done < "$stage/runtime.txt"
    while IFS= read -r file;do
        if test -f "$backup/source/$file";then install -m 644 "$backup/source/$file" "$root/$file" || return 1;else rm -f -- "$root/$file" || return 1;fi
    done < "$stage/runtime.txt"
    if test -d "$app/vendor.before-${commit:0:12}";then
        test ! -L "$app/vendor" || return 1
        if test -d "$app/vendor";then mv "$app/vendor" "$stage/vendor-rolled-back" || return 1;fi
        mv "$app/vendor.before-${commit:0:12}" "$app/vendor" || return 1
    fi
    cp "$backup/deployed-release.json" "$app/var/deployed-release.json" || return 1
    console cache:clear || return 1
    docker start projects-shopsbox-1 >/dev/null || return 1
    sleep 2
    test "$(curl -sS -H 'Host: shopsbox.ru' -o /dev/null -w '%{http_code}' http://127.0.0.1:8082/)" = 200 || return 1
    if test "$(g rev-parse refs/heads/production)" = "$commit";then g update-ref refs/heads/production "$base" "$commit" || return 1;fi
    rm -f "$flag";health 200 || { touch "$flag";return 1; }
    echo 'PASS code/vendor rollback; additive tables/history retained; workers stopped'
}
failed() { local code=$?;test "$code" != 0 || code=1;if test "$BASHPID" != "$main_pid";then exit "$code";fi;if ! rollback;then touch "$flag";echo "Rollback incomplete, maintenance retained: $stage" >&2;fi;exit "$code"; }
exec 9>"$app/var/shopsbox-git-deploy.lock"
flock -n 9
test -d "$stage" && test ! -L "$stage"
test "$(g rev-parse refs/heads/staged-store-operations-${commit:0:12})" = "$commit"
g show "$commit:ops/releases/deploy-store-operations.sh" | cmp -s - "${BASH_SOURCE[0]}"
if test "$mode" = --rollback;then rollback;exit;fi
test "$(g rev-parse refs/heads/production)" = "$base"
test ! -e "$flag"
test -s "$stage/runtime.txt"
test -f "$stage/source/backend/composer.lock"
while IFS= read -r file;do
    safe "$file";g show "$commit:$file" | cmp -s - "$stage/source/$file"
    if g cat-file -e "$base:$file" 2>/dev/null;then g show "$base:$file" | cmp -s - "$root/$file";else test ! -e "$root/$file";fi
done < "$stage/runtime.txt"
count=0
while IFS= read -r file;do
    test "$file" != backend/config/services_test.yaml || continue
    g show "$base:$file" | cmp -s - "$root/$file";count=$((count+1))
done < <(g ls-tree -r --name-only "$base" -- backend/src backend/templates backend/config backend/public backend/migrations)
test "$count" = 591
test "$(docker exec projects-postgres-1 psql -XAtq -U postgres -d shopsbox -c 'SELECT count(*) FROM doctrine_migration_versions')" = 42
test "$(docker inspect projects-shopsbox-1 --format '{{.Config.StopSignal}}')" = SIGQUIT
nginx -t
health 200
if test "$mode" = --check;then echo "PASS baseline $base, $count exact runtime files, schema42; no application changes";exit;fi
if test "$mode" = --backup;then
    test ! -e "$backup";install -d -m 700 "$backup/source"
    while IFS= read -r file;do if test -f "$root/$file";then install -d -m 700 "$backup/source/${file%/*}";cp -p "$root/$file" "$backup/source/$file";fi;done < "$stage/runtime.txt"
    cp "$app/var/deployed-release.json" "$backup/deployed-release.json"
    protected > "$backup/protected.before"
    docker exec projects-postgres-1 pg_dump -U postgres -d shopsbox -Fc > "$backup/shopsbox.dump"
    docker exec -i projects-postgres-1 pg_restore --list < "$backup/shopsbox.dump" > "$backup/restore-list.txt"
    test -s "$backup/restore-list.txt"
    tar -czf "$backup/vendor-before.tar.gz" -C "$app" vendor
    (cd "$backup";sha256sum shopsbox.dump vendor-before.tar.gz deployed-release.json > SHA256SUMS;sha256sum -c SHA256SUMS)
    touch "$backup/complete"
    tar -czf "$stage/backup.tar.gz" -C "$stage" backup
    sha256sum "$stage/backup.tar.gz" > "$stage/backup.tar.gz.sha256"
    echo 'PASS protected database/source/vendor backup; no application changes';exit
fi
test -f "$stage/backup-downloaded" && test -f "$backup/complete"
(cd "$stage";sha256sum -c vendor.tar.gz.sha256)
test -f "$stage/vendor-ready/composer/installed.json" && test -f "$stage/vendor-ready/autoload_runtime.php"
test ! -e "$app/vendor.before-${commit:0:12}"
test ! -e /etc/shopsbox-commerce/worker.env
for unit in shopsbox-commerce-notifications.service shopsbox-commerce-heavy.service shopsbox-commerce-cleanup.service shopsbox-commerce-cleanup.timer;do test ! -e "/etc/systemd/system/$unit";done
trap failed ERR INT TERM
touch "$flag"
for attempt in {1..8};do if health 503;then break;fi;sleep 1;done
health 503
docker stop --time 65 projects-shopsbox-1 >/dev/null
write_files
mv "$app/vendor" "$app/vendor.before-${commit:0:12}"
mv "$stage/vendor-ready" "$app/vendor"
chmod -R u=rwX,go=rX "$app/vendor"
for version in 010000 020000 030000 040000 050000;do console doctrine:migrations:execute "DoctrineMigrations\\Version20261204$version" --up;done
console cache:clear
console lint:container
console lint:twig templates/commerce
test "$(docker exec projects-postgres-1 psql -XAtq -U postgres -d shopsbox -c 'SELECT count(*) FROM doctrine_migration_versions')" = 47
docker start projects-shopsbox-1 >/dev/null
sleep 2
docker exec -i -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php < "$stage/source/ops/releases/verify-store-operations.php"
test "$(curl -sS -H 'Host: shopsbox.ru' -o /dev/null -w '%{http_code}' http://127.0.0.1:8082/)" = 200
test "$(curl -sS -H 'Host: demo-store.shopsbox.ru' -o /dev/null -w '%{http_code}' http://127.0.0.1:8082/products)" = 200
protected > "$backup/protected.after"
cmp "$backup/protected.before" "$backup/protected.after"
install -d -m 700 /etc/shopsbox-commerce
install -m 600 "$stage/worker.env" /etc/shopsbox-commerce/worker.env
install -d -m 755 /usr/local/lib/shopsbox-commerce
install -m 755 "$stage/source/ops/releases/shopsbox-commerce-worker.sh" /usr/local/lib/shopsbox-commerce/worker.sh
for unit in shopsbox-commerce-notifications.service shopsbox-commerce-heavy.service shopsbox-commerce-cleanup.service shopsbox-commerce-cleanup.timer;do install -m 644 "$stage/$unit" "/etc/systemd/system/$unit";done
systemd-analyze verify /etc/systemd/system/shopsbox-commerce-notifications.service /etc/systemd/system/shopsbox-commerce-heavy.service /etc/systemd/system/shopsbox-commerce-cleanup.service /etc/systemd/system/shopsbox-commerce-cleanup.timer
systemctl daemon-reload
systemctl enable --now shopsbox-commerce-notifications.service shopsbox-commerce-heavy.service shopsbox-commerce-cleanup.timer
while IFS= read -r file;do cmp "$stage/source/$file" "$root/$file";done < "$stage/runtime.txt"
g update-ref refs/heads/production "$commit" "$base"
printf '{"commit":"%s","baseline":"%s","published_at":"%s","schema_versions":47,"help_key":14,"help_intro":5,"account_history":true,"seller_notifications":"email-only"}\n' "$commit" "$base" "$(date -u +%FT%TZ)" > "$app/var/deployed-release.json"
chmod 644 "$app/var/deployed-release.json"
rm "$flag"
health 200
trap - ERR INT TERM
echo "PASS store operations release $commit; schema47; email-only workers; no existing business data changed"
