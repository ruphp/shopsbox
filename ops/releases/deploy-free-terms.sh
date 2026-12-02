#!/usr/bin/env bash
set -Eeuo pipefail
umask 077
stage=${1:?Stage required}
commit=${2:?Commit required}
base=${3:?Base required}
[[ "$commit" =~ ^[a-f0-9]{40}$ && "$base" =~ ^[a-f0-9]{40}$ ]]
test "$stage" = "/root/shopsbox-free-terms-${commit:0:12}"
root=/srv/apps/shopsbox
app="$root/backend"
repo=/srv/repos/shopsbox.git
backup="$app/var/backups/free-terms-${commit:0:12}"
g() { git --git-dir="$repo" "$@"; }
console() { docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php bin/console "$@" --env=prod --no-debug --no-interaction; }
exec 9>"$app/var/shopsbox-git-deploy.lock"
flock -n 9
test "$(g rev-parse refs/heads/production)" = "$base"
test ! -e "$backup"
g fetch --no-tags "$stage/release.bundle" refs/heads/firstAfterRuphp/legal-free-20261202:refs/heads/staged-free-terms
test "$(g rev-parse refs/heads/staged-free-terms)" = "$commit"
test "$(g rev-list --parents -1 "$commit")" = "$commit $base"
g diff --name-only "$base" "$commit" > "$stage/changed.txt"
while IFS= read -r file; do
    case "$file" in
        backend/src/System/Presentation/Http/Controller/SiteController.php|backend/src/System/Application/Service/ServiceTariffs.php|backend/src/Tenant/Infrastructure/Persistence/Doctrine/Repository/DoctrineOwnerRegistrationRepository.php|backend/templates/service/overview.html.twig|backend/templates/service/terms.html.twig|backend/templates/site/pricing.html.twig|backend/templates/site/pricing_plan.html.twig|backend/templates/site/pricing_checkout.html.twig|backend/templates/tenant/owner_dashboard.html.twig)
            g show "$base:$file" | cmp -s - "$root/$file"
            echo "$file" >> "$stage/runtime.txt" ;;
        backend/migrations/Version20261202230000.php)
            test ! -e "$root/$file"
            echo "$file" >> "$stage/runtime.txt" ;;
        backend/tests/*|docs/development/21-free-terms.md|ops/releases/deploy-free-terms.sh|ops/releases/verify-free-terms.php) ;;
        *) echo "Unexpected path: $file" >&2; exit 1 ;;
    esac
done < "$stage/changed.txt"
test "$(wc -l < "$stage/runtime.txt")" = 10
mkdir -p "$stage/source" "$backup"
g archive "$commit" | tar -x -C "$stage/source"
cp "$app/var/deployed-release.json" "$backup/deployed-release.json"
cp "$stage/runtime.txt" "$backup/runtime.txt"
grep -v '^backend/migrations/Version20261202230000.php$' "$stage/runtime.txt" > "$backup/existing.txt"
tar -czf "$backup/original-files.tar.gz" -C "$root" -T "$backup/existing.txt"
docker exec projects-postgres-1 pg_dump -U postgres -d shopsbox | gzip -c > "$backup/shopsbox-before.sql.gz"
gzip -t "$backup/shopsbox-before.sql.gz"
cd "$app"
find src/Sales templates/storefront public/assets -type f -print0 | sort -z | xargs -0 sha256sum > "$backup/protected.sha256"
sha256sum templates/site/home.html.twig config/services.yaml var/private/service-information.json >> "$backup/protected.sha256"
rollback() {
    status=$?
    trap - ERR
    tar -xzf "$backup/original-files.tar.gz" -C "$root"
    cp "$backup/deployed-release.json" "$app/var/deployed-release.json"
    if test "$(g rev-parse refs/heads/production)" = "$commit"; then g update-ref refs/heads/production "$base" "$commit"; fi
    console cache:clear
    echo "Free terms code rolled back (exit $status). Free migration retained; no automatic DB restore." >&2
    exit "$status"
}
trap rollback ERR
while IFS= read -r file; do
    tmp=$(mktemp "$root/$file.release.XXXXXXXX")
    install -m 644 "$stage/source/$file" "$tmp"
    mv -fT "$tmp" "$root/$file"
done < "$stage/runtime.txt"
console doctrine:migrations:execute 'DoctrineMigrations\Version20261202230000' --up
console lint:twig templates/site templates/service templates/tenant/owner_dashboard.html.twig
console cache:clear
console lint:container
install -D -m 644 "$stage/source/ops/releases/verify-free-terms.php" "$app/var/releases/free-terms-${commit:0:12}/verify.php"
docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php "var/releases/free-terms-${commit:0:12}/verify.php"
while IFS= read -r file; do cmp "$stage/source/$file" "$root/$file"; done < "$stage/runtime.txt"
sha256sum --check "$backup/protected.sha256" > "$backup/protected-verified.txt"
g update-ref refs/heads/production "$commit" "$base"
printf '{"commit":"%s","baseline":"%s","published_at":"%s"}\n' "$commit" "$base" "$(date -u +%FT%TZ)" > "$app/var/deployed-release.json"
chmod 644 "$app/var/deployed-release.json"
trap - ERR
tar -czf "/root/shopsbox-free-terms-${commit:0:12}-backup.tar.gz" -C "$app/var/backups" "free-terms-${commit:0:12}"
gzip -t "/root/shopsbox-free-terms-${commit:0:12}-backup.tar.gz"
echo "PASS free terms deployed from Git $commit; legacy trials converted, paid plans/homepage/commerce preserved"
