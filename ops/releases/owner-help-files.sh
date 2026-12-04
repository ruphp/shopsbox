#!/usr/bin/env bash

help_file_path() {
    local root=$1 file=$2 current part
    [[ "$root" = /* ]] && test -d "$root" && test ! -L "$root" || return 1
    [[ "$file" =~ ^backend/[a-zA-Z0-9_./-]+$ ]] && [[ "$file" != *..* ]] || return 1
    case "$file" in backend/src/System/*|backend/templates/tenant/*|backend/public/assets/*|backend/config/services.yaml|backend/config/packages/twig.yaml) ;; *) return 1 ;; esac
    case "$file" in backend/public/assets/site/*|backend/public/assets/brand/*) return 1 ;; esac
    current=$root
    local IFS=/
    for part in $file; do current="$current/$part"; test ! -L "$current" || return 1; done
}

help_write_files() {
    local root=$1 source=$2 manifest=$3 file parent tmp
    while IFS= read -r file; do
        help_file_path "$root" "$file" || return 1
        help_file_path "$source" "$file" || return 1
        test -f "$source/$file" || return 1
    done < "$manifest"
    while IFS= read -r file; do
        parent="$root/${file%/*}"
        test -d "$parent" || install -d -m 755 "$parent" || return 1
        tmp=$(mktemp "$parent/.help-release.XXXXXXXX") || return 1
        install -m 644 "$source/$file" "$tmp" || { rm -f -- "$tmp"; return 1; }
        mv -fT -- "$tmp" "$root/$file" || { rm -f -- "$tmp"; return 1; }
        cmp "$source/$file" "$root/$file" || return 1
    done < "$manifest"
}

help_restore_files() {
    local root=$1 backup=$2 stage=$3 file extracted
    tar -tzf "$backup/original-files.tar.gz" | LC_ALL=C sort > "$stage/archive-paths.txt" || return 1
    LC_ALL=C sort "$backup/existing.txt" > "$stage/expected-archive-paths.txt" || return 1
    cmp "$stage/archive-paths.txt" "$stage/expected-archive-paths.txt" || return 1
    while IFS= read -r file; do help_file_path "$root" "$file" || return 1; done < "$backup/existing.txt"
    while IFS= read -r file; do help_file_path "$root" "$file" || return 1; done < "$backup/new.txt"
    extracted=$(mktemp -d "$stage/restore-source.XXXXXXXX") || return 1
    tar -xzf "$backup/original-files.tar.gz" -C "$extracted" --no-same-owner || return 1
    help_write_files "$root" "$extracted" "$backup/existing.txt" || return 1
    while IFS= read -r file; do rm -f -- "$root/$file" || return 1; done < "$backup/new.txt"
}
