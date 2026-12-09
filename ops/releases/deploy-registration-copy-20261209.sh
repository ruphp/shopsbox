#!/usr/bin/env bash
set -Eeuo pipefail
main_pid=$BASHPID
umask 077
stage=${1:?stage} commit=${2:?commit} mode=${3:---check}
base=fd438ab791ffba60333c179d85c5761d8d97d5c3
root=/srv/apps/shopsbox app=/srv/apps/shopsbox/backend repo=/srv/repos/shopsbox.git
files=(backend/src/Tenant/Presentation/Http/Controller/RegisterOwnerController.php backend/templates/tenant/register_owner.html.twig)
runtime=(backend/src backend/templates backend/config backend/public backend/migrations backend/resources backend/composer.json backend/composer.lock backend/symfony.lock)
[[ "$commit" =~ ^[a-f0-9]{40}$ ]]
test "$stage" = "/root/shopsbox-registration-copy-${commit:0:12}"
case "$mode" in --check|--backup|--apply) ;; *) exit 1;; esac
g(){ git --git-dir="$repo" "$@"; }
console(){ docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php bin/console "$@" --env=prod --no-debug --no-interaction; }
tree(){ local snapshot="$stage/tree-$1" manifest="$stage/tree-$1.sha256" path;if test ! -f "$manifest";then mkdir -m700 "$snapshot";g archive "$1" backend | tar -x -C "$snapshot";while IFS= read -r path;do test "$path" = backend/config/services_test.yaml && continue;(cd "$snapshot";sha256sum "$path");done < <(g ls-tree -r --name-only "$1" -- "${runtime[@]}") > "$manifest";fi;test "$(wc -l < "$manifest")" = 857;(cd "$root";sha256sum -c "$manifest" >/dev/null);echo 'PASS 857 exact runtime files'; }
publish(){ local directory tmp;directory=$(dirname "$root/$2");tmp=$(mktemp "$directory/.registration-copy.XXXXXXXX");install -m644 "$1" "$tmp";chown --reference="$root/$2" "$tmp";chmod --reference="$root/$2" "$tmp";mv -fT "$tmp" "$root/$2"; }
rollback(){ trap - ERR INT TERM;local path current;current=$(g rev-parse refs/heads/production);test "$current" = "$base" || test "$current" = "$commit" || return 1;for path in "${files[@]}";do cmp -s "$root/$path" "$stage/candidate/$path" || cmp -s "$root/$path" "$stage/backup/$path" || return 1;publish "$stage/backup/$path" "$path" || return 1;done;console cache:clear || return 1;cp "$stage/backup/deployed-release.json" "$app/var/deployed-release.json";if test "$current" = "$commit";then g update-ref refs/heads/production "$base" "$commit";fi;tree "$base"; }
failure(){ local code=$?;test "$code" != 0 || code=1;if test "$BASHPID" != "$main_pid";then exit "$code";fi;rollback || echo 'Copy rollback requires inspection' >&2;exit "$code"; }
exec 9>"$app/var/shopsbox-git-deploy.lock";flock -n 9
test "$(g rev-parse refs/heads/production)" = "$base"
test "$(g rev-parse refs/heads/staged-registration-copy-${commit:0:12})" = "$commit"
test ! -e "$app/var/editor-maintenance.flag"
for path in "${files[@]}";do test ! -L "$root/$path";done
g diff --name-only "$base" "$commit" -- "${runtime[@]}" > "$stage/runtime.txt"
printf '%s\n' "${files[@]}" | cmp -s - "$stage/runtime.txt"
g show "$commit:ops/releases/deploy-registration-copy-20261209.sh" | cmp -s - "${BASH_SOURCE[0]}"
tree "$base"
if test "$mode" = --check;then echo 'PASS two-file copy-only preflight';exit;fi
if test "$mode" = --backup;then
 test ! -e "$stage/backup";mkdir -m700 "$stage/backup"
 for path in "${files[@]}";do mkdir -p "$stage/backup/$(dirname "$path")";cp -p "$root/$path" "$stage/backup/$path";done
 cp "$app/var/deployed-release.json" "$stage/backup/deployed-release.json"
 sha256sum "$app/.env.local" "$app/.env.prod.local" "$app/var/private/sitewidget-help-token" "$app/var/private/service-information.json" > "$stage/backup/protected.sha256"
 (cd "$stage/backup";find . -type f -exec sha256sum {} \; > "$stage/backup.sha256")
 tar -czf "$stage/backup.tar.gz" -C "$stage" backup backup.sha256;sha256sum "$stage/backup.tar.gz" > "$stage/backup.tar.gz.sha256"
 echo 'PASS source and settings-hash backup; no database or dependency changes';exit
fi
test "$(cat "$stage/backup-download-verified")" = "$(sha256sum "$stage/backup.tar.gz" | cut -d' ' -f1)"
(cd "$stage/backup";sha256sum -c "$stage/backup.sha256" >/dev/null);sha256sum -c "$stage/backup/protected.sha256" >/dev/null
mkdir -m700 "$stage/candidate";g archive "$commit" "${files[@]}" | tar -x -C "$stage/candidate"
trap failure ERR INT TERM
for path in "${files[@]}";do publish "$stage/candidate/$path" "$path";done
docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php -l src/Tenant/Presentation/Http/Controller/RegisterOwnerController.php
console lint:twig templates/tenant/register_owner.html.twig
console cache:clear
tree "$commit";sha256sum -c "$stage/backup/protected.sha256" >/dev/null
test "$(curl -sS --max-time 30 --resolve shopsbox.ru:443:127.0.0.1 'https://shopsbox.ru/owner/registration/slug/check?slug=admin')" = '{"available":false,"message":"\u042d\u0442\u043e \u0438\u043c\u044f \u0434\u043b\u044f \u043f\u043e\u0434\u0434\u043e\u043c\u0435\u043d\u0430 \u0437\u0430\u0440\u0435\u0437\u0435\u0440\u0432\u0438\u0440\u043e\u0432\u0430\u043d\u043e."}'
test "$(curl -sS --max-time 30 --resolve shopsbox.ru:443:127.0.0.1 -o /dev/null -w '%{http_code}' https://shopsbox.ru/register)" = 200
g update-ref refs/heads/production "$commit" "$base"
docker exec -i -u root -w /var/www/shopsbox/backend projects-shopsbox-1 php /dev/stdin "$commit" "$base" <<'PHP'
<?php
$p='var/deployed-release.json';$d=json_decode(file_get_contents($p),true,512,JSON_THROW_ON_ERROR);$d['commit']=$argv[1];$d['baseline']=$argv[2];$d['published_at']=gmdate('Y-m-d\TH:i:s\Z');$d['registration_subdomain_copy']=true;$t=$p.'.registration-tmp';file_put_contents($t,json_encode($d,JSON_THROW_ON_ERROR)."\n");chmod($t,0644);rename($t,$p);
PHP
trap - ERR INT TERM
echo "PASS subdomain copy $commit; 857 runtime files; no schema, business data, dependencies or worker changes"
