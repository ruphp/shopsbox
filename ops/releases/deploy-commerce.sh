#!/usr/bin/env bash
set -Eeuo pipefail
umask 077
stage=${1:?Release stage required}
commit=${2:?Git commit required}
baseline=${3:?Git baseline required}
[[ "$commit" =~ ^[a-f0-9]{40}$ && "$baseline" =~ ^[a-f0-9]{40}$ ]]
app=/srv/apps/shopsbox/backend
repo=/srv/repos/shopsbox.git
backup="$app/var/backups/commerce-${commit:0:12}"
test "$stage" = "/root/shopsbox-commerce-${commit:0:12}"
exec 9>"$app/var/shopsbox-git-deploy.lock"
flock -n 9
test ! -e "$backup"
cd /srv/apps/shopsbox
sha256sum --check "$stage/production-before.sha256" > "$stage/preflight-verified.txt"
if [ ! -d "$repo" ]; then git init --bare "$repo"; fi
git --git-dir="$repo" fetch "$stage/release.bundle" "refs/heads/firstAfterRuphp/production-20261202:refs/heads/staged-commerce"
test "$(git --git-dir="$repo" rev-parse refs/heads/staged-commerce)" = "$commit"
git --git-dir="$repo" merge-base --is-ancestor "$baseline" "$commit"
git --git-dir="$repo" diff --name-only "$baseline" "$commit" -- backend > "$stage/changed.txt"
while IFS= read -r file; do
    case "$file" in
        backend/src/Sales/*|backend/config/services.yaml|backend/migrations/Version20261128120000.php|backend/migrations/Version20261202110000.php|backend/migrations/Version20261202120000.php|backend/migrations/Version20261202200000.php|backend/migrations/Version20261202201000.php|backend/templates/tenant/_owner_layout.html.twig|backend/templates/tenant/orders.html.twig|backend/templates/tenant/store_delivery.html.twig|backend/templates/tenant/shipping_parcels.html.twig|backend/templates/storefront/cart.html.twig|backend/templates/storefront/order_confirmation.html.twig|backend/templates/storefront/_shipping_snapshot.html.twig|backend/public/assets/order-workflow.css|backend/public/assets/checkout-delivery.js|backend/public/assets/checkout-shipping.css|backend/public/assets/delivery-settings.css)
            test "$(git --git-dir="$repo" cat-file -t "$commit:$file")" = blob
            echo "$file" >> "$stage/runtime.txt" ;;
        backend/tests/*|backend/phpunit.dist.xml|backend/config/services_test.yaml) ;;
        *) echo "Unexpected release path: $file" >&2; exit 1 ;;
    esac
done < "$stage/changed.txt"
test -s "$stage/runtime.txt"
mkdir -p "$stage/source"
git --git-dir="$repo" archive "$commit" | tar -x -C "$stage/source"
install -d -m 700 "$backup"
cd "$app"
touch "$backup/existing.txt" "$backup/new.txt"
while IFS= read -r file; do
    file=${file#backend/}
    if [ -f "$file" ]; then echo "$file" >> "$backup/existing.txt"; else echo "$file" >> "$backup/new.txt"; fi
done < "$stage/runtime.txt"
tar -czf "$backup/original-files.tar.gz" -T "$backup/existing.txt"
docker exec projects-postgres-1 pg_dump -U postgres -d shopsbox | gzip -c > "$backup/shopsbox-before.sql.gz"
gzip -t "$backup/shopsbox-before.sql.gz"
cp var/commerce-secrets/master.key "$backup/commerce-credential.key"
find templates/site public/assets/site public/assets/brand src/System -type f -print0 | sort -z | xargs -0 sha256sum > "$backup/protected.sha256"
cp "$stage/runtime.txt" "$backup/runtime.txt"
printf '%s\n' "$commit" > "$backup/git-commit.txt"

# Keep the pre-existing closed service profile private, outside the Git tree.
docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php -r 'require "vendor/autoload.php"; $p="var/private/service-information.json"; $v=Symfony\Component\Yaml\Yaml::parseFile("config/services.yaml")["parameters"]["shopsbox.service_information"]; if (!is_array($v)) { if (!is_file($p)) throw new RuntimeException("Private service profile missing"); exit; } if (!is_dir(dirname($p))) mkdir(dirname($p),0700,true); if (is_file($p)) { $existing=json_decode(file_get_contents($p),true,flags:JSON_THROW_ON_ERROR); if ($existing!==$v) throw new RuntimeException("Existing private profile differs"); } else { file_put_contents($p,json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),LOCK_EX); } chmod($p,0600);'
cp var/private/service-information.json "$backup/service-information.private.json"
rollback() {
    trap - ERR
    cd "$app"
    tar -xzf "$backup/original-files.tar.gz"
    while IFS= read -r file; do rm -f -- "$app/$file"; done < "$backup/new.txt"
    docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php bin/console cache:clear --env=prod --no-debug
    echo 'Code rolled back. Additive migrations and backup retained; no automatic DB restore.' >&2
}
trap rollback ERR
while IFS= read -r file; do install -D -m 644 "$stage/source/$file" "/srv/apps/shopsbox/$file"; done < "$stage/runtime.txt"
for version in 20261128120000 20261202110000 20261202120000 20261202200000 20261202201000; do
    docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php bin/console doctrine:migrations:execute "DoctrineMigrations\\Version$version" --up --no-interaction --env=prod --no-debug
done
for command in cache:clear lint:container; do
    docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php bin/console "$command" --env=prod --no-debug
done
docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php bin/console doctrine:schema:validate --skip-sync --env=prod --no-debug
docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php bin/console lint:twig templates/tenant templates/storefront --env=prod --no-debug
install -D -m 644 "$stage/source/ops/releases/verify-commerce.php" "$app/var/releases/commerce-${commit:0:12}/verify-commerce.php"
docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php "var/releases/commerce-${commit:0:12}/verify-commerce.php"
sha256sum --check "$backup/protected.sha256" > "$backup/protected-verified.txt"
while IFS= read -r file; do cmp "$stage/source/$file" "/srv/apps/shopsbox/$file"; done < "$stage/runtime.txt"
docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php bin/console app:shipping:purge-offers --env=prod --no-debug
printf '%s\n' '*/5 * * * * root /usr/bin/flock -n /run/shopsbox-shipping-purge.lock /usr/bin/docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php bin/console app:shipping:purge-offers --env=prod --no-debug >> /srv/apps/shopsbox/backend/var/log/shipping-purge.log 2>&1' > /etc/cron.d/shopsbox-shipping-purge
chmod 644 /etc/cron.d/shopsbox-shipping-purge
git --git-dir="$repo" update-ref refs/heads/production "$commit"
printf '{"commit":"%s","baseline":"%s","published_at":"%s"}\n' "$commit" "$baseline" "$(date -u +%FT%TZ)" > "$app/var/deployed-release.json"
chmod 644 "$app/var/deployed-release.json"
trap - ERR
tar -czf "/root/shopsbox-commerce-${commit:0:12}-backup.tar.gz" -C "$app/var/backups" "commerce-${commit:0:12}"
gzip -t "/root/shopsbox-commerce-${commit:0:12}-backup.tar.gz"
echo "PASS deployed exact Git commit $commit; protected source unchanged"
