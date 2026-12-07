#!/usr/bin/env bash
set -Eeuo pipefail
main_pid=$BASHPID
umask 077
stage=${1:?stage} commit=${2:?commit} mode=${3:---check}
base=265f05ea956ec64a7835792a30179d419a3bb140
root=/srv/apps/shopsbox app=/srv/apps/shopsbox/backend repo=/srv/repos/shopsbox.git
flag="$app/var/editor-maintenance.flag"
migration=backend/migrations/Version20261207020000.php
version='DoctrineMigrations\Version20261207020000'
worker=shopsbox-commerce-heavy
[[ "$commit" =~ ^[a-f0-9]{40}$ ]]
test "$stage" = "/root/shopsbox-variant-model-${commit:0:12}"
case "$mode" in --check|--backup|--apply) ;; *) exit 1;; esac
g(){ git --git-dir="$repo" "$@"; }
console(){ docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php bin/console "$@" --env=prod --no-debug --no-interaction; }
pg(){ docker exec -i projects-postgres-1 psql -XAtq -v ON_ERROR_STOP=1 -U postgres -d shopsbox "$@"; }
tree(){ local path count=0;while IFS= read -r path;do test "$path" != backend/config/services_test.yaml || continue;g show "$1:$path" | cmp -s - "$root/$path";count=$((count+1));done < <(g ls-tree -r --name-only "$1" -- backend/src backend/templates backend/config backend/public backend/migrations backend/composer.json backend/composer.lock backend/symfony.lock);test "$count" = "$2";echo "PASS $count exact runtime files"; }
publish(){ local tmp;tmp=$(mktemp "$(dirname "$root/$2")/.variant-model.XXXXXXXX");install -m644 "$1" "$tmp";if test -f "$root/$2";then chown --reference="$root/$2" "$tmp";chmod --reference="$root/$2" "$tmp";fi;mv -fT "$tmp" "$root/$2"; }
mapfile -t files < <(g show "$commit:ops/releases/variant-model-20261207.files")
close_gate(){ test "$(cat "$flag")" = "$commit" && rm -- "$flag"; }
rollback(){
 trap - ERR INT TERM
 local current path;current=$(g rev-parse refs/heads/production);test "$current" = "$base" || test "$current" = "$commit" || return 1
 test "$(cat "$flag")" = "$commit" || return 1
 # No requests or heavy jobs were allowed since this release's migration.
 if test "$(pg -c "SELECT COUNT(*) FROM information_schema.columns WHERE table_name='product_variants' AND column_name='price'")" = 1;then
  pg <<'SQL'
BEGIN;
SET LOCAL lock_timeout='5s';
ALTER TABLE product_variants DROP COLUMN price;
DELETE FROM doctrine_migration_versions WHERE version='DoctrineMigrations\Version20261207020000';
COMMIT;
SQL
 fi
 for path in "${files[@]}";do
  if test -f "$stage/backup/$path";then
   cmp -s "$root/$path" "$stage/candidate/$path" || cmp -s "$root/$path" "$stage/backup/$path" || return 1
   publish "$stage/backup/$path" "$path" || return 1
  elif test -e "$root/$path";then
   cmp -s "$root/$path" "$stage/candidate/$path" || return 1
   case "$path" in "$migration"|backend/public/assets/editor-icons/zoom-in.svg|backend/templates/storefront/_card_price.html.twig) rm -- "$root/$path";; *) return 1;; esac
  fi
 done
 cp "$stage/backup/deployed-release.json" "$app/var/deployed-release.json"
 if test "$current" = "$commit";then g update-ref refs/heads/production "$base" "$commit";fi
 console cache:clear && tree "$base" 659 && docker start "$worker" >/dev/null && close_gate
}
failure(){ local code=$?;test "$code" != 0 || code=1;if test "$BASHPID" != "$main_pid";then exit "$code";fi;trap - ERR INT TERM;rollback || echo 'Rollback needs inspection; maintenance retained' >&2;exit "$code"; }
exec 9>"$app/var/shopsbox-git-deploy.lock";flock -n 9
test "$(g rev-parse refs/heads/production)" = "$base"
test "$(g rev-parse refs/heads/staged-variant-model-${commit:0:12})" = "$commit"
test ! -e "$flag"
test "$(docker inspect --format '{{.State.Running}}' "$worker")" = true
test "$(pg -c 'SELECT count(*) FROM doctrine_migration_versions')" = 51
test "$(pg -c "SELECT COUNT(*) FROM information_schema.columns WHERE table_name='product_variants' AND column_name='price'")" = 0
test "$(pg -c 'SELECT COUNT(*) FROM product_variants v JOIN products p ON p.id=v.product_id WHERE GREATEST(0,p.price+COALESCE(v.price_adjustment,0))>9999999999.99')" = 0
g diff --name-only "$base" "$commit" -- backend/src backend/templates backend/config backend/public backend/migrations backend/composer.json backend/composer.lock backend/symfony.lock > "$stage/runtime.txt"
printf '%s\n' "${files[@]}" | cmp -s - "$stage/runtime.txt"
g show "$commit:ops/releases/deploy-variant-model-20261207.sh" | cmp -s - "${BASH_SOURCE[0]}"
for path in "${files[@]}";do test ! -L "$root/$path";if ! g cat-file -e "$base:$path" 2>/dev/null;then test ! -e "$root/$path";fi;done
tree "$base" 659
if test "$mode" = --check;then echo 'PASS independent variant model preflight';exit;fi
if test "$mode" = --backup;then
 test ! -e "$stage/backup";mkdir -m700 "$stage/backup"
 for path in "${files[@]}";do if test -f "$root/$path";then mkdir -p "$stage/backup/$(dirname "$path")";cp -p "$root/$path" "$stage/backup/$path";fi;done
 cp "$app/var/deployed-release.json" "$stage/backup/deployed-release.json"
 sha256sum "$app/.env.local" "$app/.env.prod.local" "$app/var/private/sitewidget-help-token" "$app/var/private/service-information.json" "$app/vendor/composer/autoload_classmap.php" "$app/vendor/composer/autoload_static.php" > "$stage/backup/protected.sha256"
 docker exec projects-postgres-1 pg_dump -Fc -U postgres -d shopsbox > "$stage/backup/shopsbox-before.dump"
 docker exec -i projects-postgres-1 pg_restore --list < "$stage/backup/shopsbox-before.dump" > "$stage/backup/db-restore-list.txt"
 (cd "$stage/backup";find . -type f -exec sha256sum {} \; > "$stage/backup.sha256")
 tar -czf "$stage/backup.tar.gz" -C "$stage" backup backup.sha256
 echo 'PASS source, protected hashes and verified database backup';exit
fi
test "$(cat "$stage/backup-download-verified")" = "$(sha256sum "$stage/backup.tar.gz" | cut -d' ' -f1)"
(cd "$stage/backup";sha256sum -c "$stage/backup.sha256")
sha256sum -c "$stage/backup/protected.sha256" >/dev/null
for path in "${files[@]}";do mkdir -p "$stage/candidate/$(dirname "$path")";g show "$commit:$path" > "$stage/candidate/$path";done
trap failure ERR INT TERM
(set -o noclobber;printf '%s\n' "$commit" > "$flag")
test "$(curl -sS --connect-timeout 3 --max-time 20 --resolve shopsbox.ru:443:127.0.0.1 -o /dev/null -w '%{http_code}' https://shopsbox.ru/owner)" = 503
docker stop --time 30 "$worker" >/dev/null
receipt="$app/var/private/variant-model-${commit:0:12}"
install -d -m700 "$receipt"
pg -c "SELECT COALESCE(json_agg(t ORDER BY id),'[]'::json) FROM (SELECT v.id,v.product_id,v.sku,GREATEST(0,p.price+COALESCE(v.price_adjustment,0))::numeric(12,2)::text AS price FROM product_variants v JOIN products p ON p.id=v.product_id) t" > "$receipt/prices-before.json"
cp "$receipt/prices-before.json" "$stage/prices-before.json"
chown "$(docker exec projects-shopsbox-1 id -u www-data):$(docker exec projects-shopsbox-1 id -g www-data)" "$receipt" "$receipt/prices-before.json"
publish "$stage/candidate/$migration" "$migration"
console doctrine:migrations:execute "$version" --up
for path in "${files[@]}";do publish "$stage/candidate/$path" "$path";done
console cache:clear
console lint:twig templates/storefront templates/tenant/product_form.html.twig templates/tenant/_commerce_template_fields.html.twig templates/tenant/store_appearance.html.twig
g show "$commit:ops/releases/verify-variant-model.php" | docker exec -i -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php /dev/stdin "/var/www/shopsbox/backend/var/private/variant-model-${commit:0:12}/prices-before.json"
tree "$commit" 662
sha256sum -c "$stage/backup/protected.sha256" >/dev/null
g update-ref refs/heads/production "$commit" "$base"
docker exec -i -u root -w /var/www/shopsbox/backend projects-shopsbox-1 php /dev/stdin "$commit" "$base" <<'PHP'
<?php
$p='var/deployed-release.json';$d=json_decode(file_get_contents($p),true,512,JSON_THROW_ON_ERROR);$d['commit']=$argv[1];$d['baseline']=$argv[2];$d['published_at']=gmdate('Y-m-d\TH:i:s\Z');$d['independent_variant_prices']=true;$t=$p.'.variant-model-tmp';file_put_contents($t,json_encode($d,JSON_THROW_ON_ERROR)."\n");chmod($t,0644);rename($t,$p);
PHP
docker start "$worker" >/dev/null
test "$(docker inspect --format '{{.State.Running}}' "$worker")" = true
close_gate
trap - ERR INT TERM
for host in shopsbox.ru demo-store.shopsbox.ru;do test "$(curl -sS --connect-timeout 3 --max-time 20 --resolve "$host:443:127.0.0.1" -o /dev/null -w '%{http_code}' "https://$host/")" = 200;done
echo "PASS variant model $commit; 52 migrations; exact 662 runtime files; worker running; maintenance OFF"
