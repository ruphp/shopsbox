#!/usr/bin/env bash
set -Eeuo pipefail
umask 077
stage=${1:?Stage required}
commit=${2:?Commit required}
base=0230fa535bc3fc72523bd61f38985fb60b438ce5
implementation=f467776afdb427d2db8de2560fe0de30d3864756
[[ "$commit" =~ ^[a-f0-9]{40}$ ]]
test "$stage" = "/root/shopsbox-chrome-${commit:0:12}"
root=/srv/apps/shopsbox
app="$root/backend"
repo=/srv/repos/shopsbox.git
backup="$app/var/backups/chrome-${commit:0:12}"
g() { git --git-dir="$repo" "$@"; }
console() { docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php bin/console "$@" --env=prod --no-debug --no-interaction; }
exec 9>"$app/var/shopsbox-git-deploy.lock"
flock -n 9
test "$(g rev-parse refs/heads/production)" = "$base"
test ! -e "$backup"
g fetch --no-tags "$stage/release.bundle" refs/heads/firstAfterRuphp/header-footer-20261203:refs/heads/staged-header-footer
test "$(g rev-parse refs/heads/staged-header-footer)" = "$commit"
test "$(g rev-list --parents -1 "$commit")" = "$commit $implementation"
test "$(g rev-list --parents -1 "$implementation")" = "$implementation $base"
g show "$commit:ops/releases/header-footer-files.txt" > "$stage/allowed.txt"
g diff --name-only "$base" "$commit" > "$stage/changed.txt"
touch "$stage/runtime.txt" "$stage/existing.txt" "$stage/new.txt"
while IFS= read -r file; do
    if grep -Fxq "$file" "$stage/allowed.txt"; then
        if g cat-file -e "$base:$file" 2>/dev/null; then
            g show "$base:$file" | cmp -s - "$root/$file"
            echo "$file" >> "$stage/existing.txt"
        else
            test ! -e "$root/$file"
            echo "$file" >> "$stage/new.txt"
        fi
        echo "$file" >> "$stage/runtime.txt"
    else
        case "$file" in
            backend/tests/*|docs/product/13-visual-builder.md|ops/releases/deploy-header-footer.sh|ops/releases/verify-header-footer.php|ops/releases/header-footer-files.txt) ;;
            *) echo "Unexpected path: $file" >&2; exit 1 ;;
        esac
    fi
done < "$stage/changed.txt"
test "$(wc -l < "$stage/runtime.txt")" = 18
mkdir -p "$stage/source" "$backup"
g archive "$commit" | tar -x -C "$stage/source"
cp "$app/var/deployed-release.json" "$backup/deployed-release.json"
cp "$stage/runtime.txt" "$stage/existing.txt" "$stage/new.txt" "$backup/"
tar -czf "$backup/original-files.tar.gz" -C "$root" -T "$stage/existing.txt"
docker exec projects-postgres-1 pg_dump -U postgres -d shopsbox | gzip -c > "$backup/shopsbox-before.sql.gz"
gzip -t "$backup/shopsbox-before.sql.gz"
cd "$app"
find src/Sales templates/site public/assets/site public/assets/brand -type f -print0 | sort -z | xargs -0 sha256sum > "$backup/protected.sha256"
sha256sum config/services.yaml var/private/service-information.json >> "$backup/protected.sha256"
rollback() {
    status=$?
    trap - ERR
    tar -xzf "$backup/original-files.tar.gz" -C "$root"
    while IFS= read -r file; do rm -f -- "$root/$file"; done < "$stage/new.txt"
    cp "$backup/deployed-release.json" "$app/var/deployed-release.json"
    if test "$(g rev-parse refs/heads/production)" = "$commit"; then g update-ref refs/heads/production "$base" "$commit"; fi
    console cache:clear
    echo "Header/footer code restored (exit $status). Database unchanged; no automatic restore." >&2
    exit "$status"
}
trap rollback ERR
while IFS= read -r file; do
    install -d -m 755 "$(dirname "$root/$file")"
    tmp=$(mktemp "$root/$file.release.XXXXXXXX")
    install -m 644 "$stage/source/$file" "$tmp"
    mv -fT "$tmp" "$root/$file"
done < "$stage/runtime.txt"
console cache:clear
console lint:twig templates/tenant templates/storefront templates/base.html.twig
console lint:container
install -D -m 644 "$stage/source/ops/releases/verify-header-footer.php" "$app/var/releases/chrome-${commit:0:12}/verify.php"
docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php "var/releases/chrome-${commit:0:12}/verify.php"
while IFS= read -r file; do cmp "$stage/source/$file" "$root/$file"; done < "$stage/runtime.txt"
sha256sum --check "$backup/protected.sha256" > "$backup/protected-verified.txt"
g update-ref refs/heads/production "$commit" "$base"
printf '{"commit":"%s","baseline":"%s","published_at":"%s"}\n' "$commit" "$base" "$(date -u +%FT%TZ)" > "$app/var/deployed-release.json"
chmod 644 "$app/var/deployed-release.json"
trap - ERR
tar -czf "/root/shopsbox-chrome-${commit:0:12}-backup.tar.gz" -C "$app/var/backups" "chrome-${commit:0:12}"
gzip -t "/root/shopsbox-chrome-${commit:0:12}-backup.tar.gz"
echo "PASS exact Git header/footer release $commit; platform, Sales, service config and private profile preserved"
