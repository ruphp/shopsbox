#!/usr/bin/env bash
set -Eeuo pipefail
umask 077
stage=${1:?Stage}
commit=${2:?Commit}
base=3b7bf99960f31fabc53b9867357a8a8ae6f8807e
[[ "$commit" =~ ^[a-f0-9]{40}$ ]]
test "$stage" = "/root/shopsbox-design-fix-${commit:0:12}"
root=/srv/apps/shopsbox
app="$root/backend"
repo=/srv/repos/shopsbox.git
backup="$app/var/backups/design-fix-${commit:0:12}"
g() { git --git-dir="$repo" "$@"; }
console() { docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php bin/console "$@" --env=prod --no-debug --no-interaction; }
exec 9>"$app/var/shopsbox-git-deploy.lock"
flock -n 9
test "$(g rev-parse refs/heads/production)" = "$base"
g fetch --no-tags "$stage/release.bundle" refs/heads/firstAfterRuphp/store-styles-variant-media-20261203:refs/heads/staged-design-fix
test "$(g rev-parse refs/heads/staged-design-fix)" = "$commit"
test "$(g rev-list --parents -1 "$commit")" = "$commit $base"
g diff --name-only "$base" "$commit" > "$stage/changed.txt"
touch "$stage/runtime.txt"
while IFS= read -r file; do
    case "$file" in
        backend/public/assets/store-design.css|backend/templates/storefront/_layout.html.twig)
            g show "$base:$file" | cmp -s - "$root/$file"
            echo "$file" >> "$stage/runtime.txt" ;;
        backend/tests/Browser/store-styles-variants.cjs|ops/releases/deploy-design-padding-fix.sh) ;;
        *) echo "Unexpected path: $file" >&2; exit 1 ;;
    esac
done < "$stage/changed.txt"
test "$(wc -l < "$stage/runtime.txt")" = 2
mkdir -p "$stage/source" "$backup"
g archive "$commit" | tar -x -C "$stage/source"
tar -czf "$backup/original-files.tar.gz" -C "$root" -T "$stage/runtime.txt"
cp "$app/var/deployed-release.json" "$backup/deployed-release.json"
docker exec projects-postgres-1 pg_dump -U postgres -d shopsbox | gzip -c > "$backup/shopsbox-before.sql.gz"
gzip -t "$backup/shopsbox-before.sql.gz"
cd "$app"
find src/Sales templates/site public/assets/site public/assets/brand -type f -print0 | sort -z | xargs -0 sha256sum > "$backup/protected.sha256"
sha256sum config/services.yaml var/private/service-information.json >> "$backup/protected.sha256"
rollback() {
    status=$?; trap - ERR
    tar -xzf "$backup/original-files.tar.gz" -C "$root"
    cp "$backup/deployed-release.json" "$app/var/deployed-release.json"
    if test "$(g rev-parse refs/heads/production)" = "$commit"; then g update-ref refs/heads/production "$base" "$commit"; fi
    console cache:clear
    exit "$status"
}
trap rollback ERR
while IFS= read -r file; do
    tmp=$(mktemp "$root/$file.release.XXXXXXXX")
    install -m 644 "$stage/source/$file" "$tmp"
    mv -fT "$tmp" "$root/$file"
done < "$stage/runtime.txt"
console cache:clear
console lint:twig templates/storefront
install -D -m 644 "$stage/source/ops/releases/verify-styles-variants.php" "$app/var/releases/design-fix-${commit:0:12}/verify.php"
docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php "var/releases/design-fix-${commit:0:12}/verify.php"
while IFS= read -r file; do cmp "$stage/source/$file" "$root/$file"; done < "$stage/runtime.txt"
sha256sum --check "$backup/protected.sha256" > "$backup/protected-verified.txt"
g update-ref refs/heads/production "$commit" "$base"
printf '{"commit":"%s","baseline":"%s","published_at":"%s"}\n' "$commit" "$base" "$(date -u +%FT%TZ)" > "$app/var/deployed-release.json"
chmod 644 "$app/var/deployed-release.json"
trap - ERR
tar -czf "/root/shopsbox-design-fix-${commit:0:12}-backup.tar.gz" -C "$app/var/backups" "design-fix-${commit:0:12}"
gzip -t "/root/shopsbox-design-fix-${commit:0:12}-backup.tar.gz"
echo "PASS exact Git design padding/image radius correction $commit"
