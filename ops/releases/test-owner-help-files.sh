#!/usr/bin/env bash
set -Eeuo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/owner-help-files.sh"
tmp=$(mktemp -d)
trap 'rm -rf -- "$tmp"' EXIT
mkdir -p "$tmp/root/backend/config/packages" "$tmp/source/backend/config/packages" "$tmp/backup" "$tmp/stage"
printf 'original\n' > "$tmp/root/backend/config/packages/twig.yaml"
printf 'updated\n' > "$tmp/source/backend/config/packages/twig.yaml"
printf 'new\n' > "$tmp/source/backend/config/services.yaml"
printf 'backend/config/packages/twig.yaml\n' > "$tmp/backup/existing.txt"
printf 'backend/config/services.yaml\n' > "$tmp/backup/new.txt"
cat "$tmp/backup/existing.txt" "$tmp/backup/new.txt" > "$tmp/files.txt"
tar -czf "$tmp/backup/original-files.tar.gz" -C "$tmp/root" -T "$tmp/backup/existing.txt"
help_write_files "$tmp/root" "$tmp/source" "$tmp/files.txt"
cmp "$tmp/root/backend/config/packages/twig.yaml" "$tmp/source/backend/config/packages/twig.yaml"
test -f "$tmp/root/backend/config/services.yaml"
help_restore_files "$tmp/root" "$tmp/backup" "$tmp/stage"
test "$(cat "$tmp/root/backend/config/packages/twig.yaml")" = original
test ! -e "$tmp/root/backend/config/services.yaml"
for file in backend/../secret backend/src/Sales/payment.php backend/templates/site/home.html.twig backend/public/assets/brand/logo.png /etc/passwd; do
    if help_file_path "$tmp/root" "$file"; then echo "Unsafe path accepted: $file" >&2; exit 1; fi
done
ln -s "$tmp/source/backend/config/packages/twig.yaml" "$tmp/root/backend/config/services.yaml"
if help_write_files "$tmp/root" "$tmp/source" "$tmp/files.txt"; then echo 'Symlink accepted' >&2; exit 1; fi
test "$(cat "$tmp/root/backend/config/packages/twig.yaml")" = original
echo 'PASS owner-help atomic write/restore, exact archive paths, protected boundaries and symlink rejection'
