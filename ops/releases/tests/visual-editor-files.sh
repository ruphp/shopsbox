#!/usr/bin/env bash
set -Eeuo pipefail
source /release/visual-editor-files.sh
stage=$(mktemp -d /tmp/shopsbox-editor-files.XXXXXXXX)
root="$stage/runtime"; candidate="$stage/candidate"; backup="$stage/backup"
mkdir -p "$root/backend/public/assets" "$root/backend/public/files" "$root/backend/src/Sales" "$candidate/backend/public/assets" "$backup"
printf old > "$root/backend/public/assets/existing.css"
printf upload > "$root/backend/public/files/customer.jpg"
printf sales > "$root/backend/src/Sales/protected.php"
printf new > "$candidate/backend/public/assets/existing.css"
printf extra > "$candidate/backend/public/assets/new.css"
printf '%s\n' backend/public/assets/existing.css backend/public/assets/new.css > "$stage/runtime.txt"
printf '%s\n' backend/public/assets/existing.css > "$backup/existing.txt"
printf '%s\n' backend/public/assets/new.css > "$backup/new.txt"
tar -czf "$backup/original-files.tar.gz" -C "$root" -T "$backup/existing.txt"
editor_write_files "$root" "$candidate" "$stage/runtime.txt"
test "$(cat "$root/backend/public/assets/existing.css")" = new
test "$(cat "$root/backend/public/assets/new.css")" = extra
test "$(stat -c %a "$root/backend/public/assets/new.css")" = 644
editor_restore_files "$root" "$backup" "$stage"
test "$(cat "$root/backend/public/assets/existing.css")" = old
test ! -e "$root/backend/public/assets/new.css"
for file in ../outside backend/public/files/customer.jpg backend/src/Sales/protected.php backend/templates/site/home.html.twig backend/public/assets/brand/logo.svg backend/config/secret.yaml; do
    if editor_file_path "$root" "$file"; then echo 'Unsafe path accepted' >&2; exit 1; fi
done
ln -s "$stage" "$root/backend/public/assets/escape"
if editor_file_path "$root" backend/public/assets/escape/file.css; then exit 1; fi
printf '%s\n' backend/public/assets/existing.css backend/public/assets/missing.css > "$stage/invalid.txt"
if editor_write_files "$root" "$candidate" "$stage/invalid.txt"; then exit 1; fi
test "$(cat "$root/backend/public/assets/existing.css")" = old
install() { case "$*" in *new.css*) return 77 ;; esac; command install "$@"; }
if editor_write_files "$root" "$candidate" "$stage/runtime.txt"; then exit 1; fi
unset -f install
test "$(cat "$root/backend/public/assets/existing.css")" = new
editor_restore_files "$root" "$backup" "$stage"
test "$(cat "$root/backend/public/assets/existing.css")" = old
test ! -e "$root/backend/public/assets/new.css"
test "$(find "$root" -name '.editor-release.*' | wc -l)" = 0
printf bad > "$candidate/extra.txt"
tar -czf "$backup/original-files.tar.gz" -C "$candidate" extra.txt
if editor_restore_files "$root" "$backup" "$stage"; then exit 1; fi
test "$(cat "$root/backend/public/assets/existing.css")" = old
test "$(cat "$root/backend/public/files/customer.jpg")" = upload
test "$(cat "$root/backend/src/Sales/protected.php")" = sales
echo 'PASS atomic source installation, complete/partial rollback, file modes, protected paths, symlinks and invalid archives'
