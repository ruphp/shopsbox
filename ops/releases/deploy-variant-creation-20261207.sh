#!/usr/bin/env bash
set -Eeuo pipefail
main_pid=$BASHPID
umask 077
stage=${1:?stage} commit=${2:?commit} mode=${3:---check}
base=bd543ff17b920ea189f4cbedecf1dac017c8f602
root=/srv/apps/shopsbox app=/srv/apps/shopsbox/backend repo=/srv/repos/shopsbox.git
flag="$app/var/editor-maintenance.flag"
[[ "$commit" =~ ^[a-f0-9]{40}$ ]]
test "$stage" = "/root/shopsbox-variant-creation-${commit:0:12}"
case "$mode" in --check|--backup|--apply) ;; *) exit 1;; esac
files=(backend/public/assets/product-form.js backend/src/Catalog/Application/Contracts/ProductStructureRepository.php backend/src/Catalog/Infrastructure/Persistence/Doctrine/Repository/DoctrineProductStructureRepository.php backend/src/Catalog/Presentation/Http/Controller/OwnerProductController.php backend/src/Storefront/Presentation/Http/Controller/StorefrontController.php backend/templates/tenant/product_form.html.twig backend/templates/tenant/products.html.twig)
worker=shopsbox-commerce-heavy
g(){ git --git-dir="$repo" "$@"; }
console(){ docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php bin/console "$@" --env=prod --no-debug --no-interaction; }
pg(){ docker exec -i projects-postgres-1 psql -XAtq -v ON_ERROR_STOP=1 -U postgres -d shopsbox "$@"; }
tree(){ local path count=0;while IFS= read -r path;do test "$path" != backend/config/services_test.yaml || continue;g show "$1:$path" | cmp -s - "$root/$path";count=$((count+1));done < <(g ls-tree -r --name-only "$1" -- backend/src backend/templates backend/config backend/public backend/migrations backend/composer.json backend/composer.lock backend/symfony.lock);test "$count" = 669;echo 'PASS 669 exact runtime files'; }
publish(){ local tmp;tmp=$(mktemp "$(dirname "$root/$2")/.variant-creation.XXXXXXXX");install -m644 "$1" "$tmp";chown --reference="$root/$2" "$tmp";chmod --reference="$root/$2" "$tmp";mv -fT "$tmp" "$root/$2"; }
close_gate(){ test "$(cat "$flag")" = "$commit" && rm -- "$flag"; }
rollback(){
 trap - ERR INT TERM
 local path current;current=$(g rev-parse refs/heads/production);test "$current" = "$base" || test "$current" = "$commit" || return 1
 test "$(cat "$flag")" = "$commit" || return 1
 for path in "${files[@]}";do cmp -s "$root/$path" "$stage/candidate/$path" || cmp -s "$root/$path" "$stage/backup/$path" || return 1;publish "$stage/backup/$path" "$path" || return 1;done
 cp "$stage/backup/deployed-release.json" "$app/var/deployed-release.json"
 if test "$current" = "$commit";then g update-ref refs/heads/production "$base" "$commit";fi
 console cache:clear && tree "$base" && docker start "$worker" >/dev/null && close_gate
}
failure(){ local code=$?;test "$code" != 0 || code=1;if test "$BASHPID" != "$main_pid";then exit "$code";fi;trap - ERR INT TERM;rollback || echo 'Rollback needs inspection; maintenance retained' >&2;exit "$code"; }
exec 9>"$app/var/shopsbox-git-deploy.lock";flock -n 9
test "$(g rev-parse refs/heads/production)" = "$base"
test "$(g rev-parse refs/heads/staged-variant-creation-${commit:0:12})" = "$commit"
test ! -e "$flag"
test "$(docker inspect --format '{{.State.Running}}' "$worker")" = true
test "$(docker exec projects-postgres-1 psql -XAtq -U postgres -d shopsbox -c 'SELECT count(*) FROM doctrine_migration_versions')" = 54
g diff --name-only "$base" "$commit" -- backend/src backend/templates backend/config backend/public backend/migrations backend/composer.json backend/composer.lock backend/symfony.lock > "$stage/runtime.txt"
printf '%s\n' "${files[@]}" | cmp -s - "$stage/runtime.txt"
g show "$commit:ops/releases/deploy-variant-creation-20261207.sh" | cmp -s - "${BASH_SOURCE[0]}"
tree "$base"
if test "$mode" = --check;then echo 'PASS variant creation preflight';exit;fi
if test "$mode" = --backup;then
 test ! -e "$stage/backup";mkdir -m700 "$stage/backup"
 for path in "${files[@]}";do test ! -L "$root/$path";mkdir -p "$stage/backup/$(dirname "$path")";cp -p "$root/$path" "$stage/backup/$path";done
 cp "$app/var/deployed-release.json" "$stage/backup/deployed-release.json"
 sha256sum "$app/.env.local" "$app/.env.prod.local" "$app/var/private/sitewidget-help-token" "$app/var/private/service-information.json" "$app/vendor/composer/autoload_classmap.php" "$app/vendor/composer/autoload_static.php" "$app/public/assets/variant-gallery.js" > "$stage/backup/protected.sha256"
 docker exec projects-postgres-1 pg_dump -Fc -U postgres -d shopsbox > "$stage/backup/shopsbox-before.dump"
 docker exec -i projects-postgres-1 pg_restore --list < "$stage/backup/shopsbox-before.dump" > "$stage/backup/db-restore-list.txt"
 (cd "$stage/backup";find . -type f -exec sha256sum {} \; > "$stage/backup.sha256")
 tar -czf "$stage/backup.tar.gz" -C "$stage" backup backup.sha256
 echo 'PASS exact seven-file/protected/database backup';exit
fi
test "$(cat "$stage/backup-download-verified")" = "$(sha256sum "$stage/backup.tar.gz" | cut -d' ' -f1)"
(cd "$stage/backup";sha256sum -c "$stage/backup.sha256")
sha256sum -c "$stage/backup/protected.sha256" >/dev/null
for path in "${files[@]}";do mkdir -p "$stage/candidate/$(dirname "$path")";g show "$commit:$path" > "$stage/candidate/$path";done
trap failure ERR INT TERM
(set -o noclobber;printf '%s\n' "$commit" > "$flag")
docker stop --time 30 "$worker" >/dev/null
receipt="$app/var/private/variant-creation-${commit:0:12}"
install -d -m700 "$receipt"
g show "$commit:ops/releases/variant-generation-snapshot.sql" > "$receipt/snapshot.sql"
pg < "$receipt/snapshot.sql" > "$receipt/before.json"
chown -R "$(docker exec projects-shopsbox-1 id -u www-data):$(docker exec projects-shopsbox-1 id -g www-data)" "$receipt"
for path in "${files[@]}";do publish "$stage/candidate/$path" "$path";done
console cache:clear
console lint:twig templates/tenant/product_form.html.twig templates/tenant/products.html.twig
g show "$commit:ops/releases/verify-variant-creation.php" | docker exec -i -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php /dev/stdin "/var/www/shopsbox/backend/var/private/variant-creation-${commit:0:12}/before.json" "/var/www/shopsbox/backend/var/private/variant-creation-${commit:0:12}/snapshot.sql"
tree "$commit"
sha256sum -c "$stage/backup/protected.sha256" >/dev/null
g update-ref refs/heads/production "$commit" "$base"
docker exec -i -u root -w /var/www/shopsbox/backend projects-shopsbox-1 php /dev/stdin "$commit" "$base" <<'PHP'
<?php
$p='var/deployed-release.json';$d=json_decode(file_get_contents($p),true,512,JSON_THROW_ON_ERROR);$d['commit']=$argv[1];$d['baseline']=$argv[2];$d['published_at']=gmdate('Y-m-d\TH:i:s\Z');$d['variant_creation_modes']=true;$t=$p.'.variant-creation-tmp';file_put_contents($t,json_encode($d,JSON_THROW_ON_ERROR)."\n");chmod($t,0644);rename($t,$p);
PHP
docker start "$worker" >/dev/null
test "$(docker inspect --format '{{.State.Running}}' "$worker")" = true
close_gate
trap - ERR INT TERM
test "$(curl -sS --connect-timeout 3 --max-time 20 --resolve shopsbox.ru:443:127.0.0.1 -o /dev/null -w '%{http_code}' https://shopsbox.ru/)" = 200
echo "PASS variant creation $commit; exact 669 runtime files; schema/settings/catalog data unchanged; worker running; maintenance OFF"
