#!/usr/bin/env bash
set -Eeuo pipefail
main_pid=$BASHPID
umask 077
stage=${1:?stage} commit=${2:?commit} mode=${3:---check}
base=6868ef64dc5f2f9f764916c1f2d0eeb772933f46
[[ "$commit" =~ ^[a-f0-9]{40}$ ]]
test "$stage" = "/root/shopsbox-moderation-readiness-${commit:0:12}"
case "$mode" in --check|--backup|--apply) ;; *) exit 1;; esac
root=/srv/apps/shopsbox app=/srv/apps/shopsbox/backend repo=/srv/repos/shopsbox.git
g() { git --git-dir="$repo" "$@"; }
g show "$commit:ops/releases/moderation-readiness-files.txt" > "$stage/allowlist.txt"
mapfile -t files < "$stage/allowlist.txt"
test "${#files[@]}" = 28
console() { docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php bin/console "$@" --env=prod --no-debug --no-interaction; }
tree() {
    local path count=0
    while IFS= read -r path; do
        test "$path" != backend/config/services_test.yaml || continue
        g show "$1:$path" | cmp -s - "$root/$path"
        count=$((count+1))
    done < <(g ls-tree -r --name-only "$1" -- backend/src backend/templates backend/config backend/public backend/migrations backend/composer.json backend/composer.lock backend/symfony.lock)
    test "$count" = "$2"
    echo "PASS $count exact runtime files"
}
publish() {
    local tmp
    tmp=$(mktemp "$(dirname "$root/$2")/.moderation-readiness.XXXXXXXX")
    install -m644 "$1" "$tmp"
    if test -f "$root/$2"; then chown --reference="$root/$2" "$tmp"; chmod --reference="$root/$2" "$tmp"; else chown --reference="$(dirname "$root/$2")" "$tmp"; fi
    mv -fT "$tmp" "$root/$2"
}
rollback() {
    trap - ERR INT TERM
    local path current
    current=$(g rev-parse refs/heads/production)
    test "$current" = "$base" || test "$current" = "$commit" || return 1
    for path in "${files[@]}"; do
        if test -f "$stage/backup/$path"; then cmp -s "$root/$path" "$stage/candidate/$path" || cmp -s "$root/$path" "$stage/backup/$path" || return 1;
        elif test -e "$root/$path"; then cmp -s "$root/$path" "$stage/candidate/$path" || return 1; fi
    done
    for path in "${files[@]}"; do
        if test -f "$stage/backup/$path"; then publish "$stage/backup/$path" "$path" || return 1; elif test -e "$root/$path"; then rm -- "$root/$path" || return 1; fi
    done
    cp "$stage/backup/deployed-release.json" "$app/var/deployed-release.json" || return 1
    if test "$current" = "$commit"; then g update-ref refs/heads/production "$base" "$commit" || return 1; fi
    console cache:clear || return 1
    tree "$base" 645 || return 1
    test ! -e "$app/var/editor-maintenance.flag" || rm -- "$app/var/editor-maintenance.flag"
}
failure() {
    local code=$?
    if test "$BASHPID" != "$main_pid"; then exit "$code"; fi
    trap - ERR INT TERM
    rollback || echo 'Rollback requires inspection; maintenance retained' >&2
    exit "$code"
}
exec 9>"$app/var/shopsbox-git-deploy.lock"
flock -n 9
test "$(g rev-parse refs/heads/production)" = "$base"
test "$(g rev-parse refs/heads/staged-moderation-readiness-${commit:0:12})" = "$commit"
test ! -e "$app/var/editor-maintenance.flag"
for path in "${files[@]}"; do
    test ! -L "$root/$path"
    if g cat-file -e "$base:$path" 2>/dev/null; then test -f "$root/$path"; else test ! -e "$root/$path"; fi
done
g diff --name-only "$base" "$commit" -- backend/src backend/templates backend/config backend/public backend/migrations backend/composer.json backend/composer.lock backend/symfony.lock > "$stage/runtime.txt"
cmp -s "$stage/allowlist.txt" "$stage/runtime.txt"
g show "$commit:ops/releases/deploy-moderation-readiness-20261207.sh" | cmp -s - "${BASH_SOURCE[0]}"
tree "$base" 645
if test "$mode" = --check; then echo 'PASS exact 28-file moderation/readiness preflight'; exit; fi
if test "$mode" = --backup; then
    test ! -e "$stage/backup"
    mkdir -m700 "$stage/backup"
    : > "$stage/backup/absent-before.txt"
    for path in "${files[@]}"; do
        if test -f "$root/$path"; then mkdir -p "$stage/backup/$(dirname "$path")"; cp -p "$root/$path" "$stage/backup/$path"; else printf '%s\n' "$path" >> "$stage/backup/absent-before.txt"; fi
    done
    cp "$app/var/deployed-release.json" "$stage/backup/deployed-release.json"
    sha256sum "$app/.env.local" "$app/.env.prod.local" "$app/var/private/sitewidget-help-token" "$app/var/private/service-information.json" "$app/vendor/composer/autoload_classmap.php" "$app/vendor/composer/autoload_static.php" > "$stage/backup/protected.sha256"
    (cd "$stage/backup"; find . -type f -exec sha256sum {} \; > "$stage/backup.sha256")
    tar -czf "$stage/backup.tar.gz" -C "$stage" backup backup.sha256
    echo 'PASS source backup; no database writes'
    exit
fi
test -f "$stage/backup-download-verified"
(cd "$stage/backup"; sha256sum -c "$stage/backup.sha256")
sha256sum -c "$stage/backup/protected.sha256" >/dev/null
for path in "${files[@]}"; do mkdir -p "$stage/candidate/$(dirname "$path")"; g show "$commit:$path" > "$stage/candidate/$path"; done
(set -o noclobber; printf 'moderation-readiness\n' > "$app/var/editor-maintenance.flag")
trap failure ERR INT TERM
for path in "${files[@]}"; do publish "$stage/candidate/$path" "$path"; done
for path in "${files[@]}"; do if [[ "$path" == *.php ]]; then docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php -l "${path#backend/}"; fi; done
console lint:twig templates/moderation templates/storefront templates/tenant/owner_dashboard.html.twig templates/tenant/products.html.twig templates/tenant/product_form.html.twig templates/tenant/store_publication.html.twig
console cache:clear
tree "$commit" 648
sha256sum -c "$stage/backup/protected.sha256" >/dev/null
g show "$commit:ops/releases/verify-moderation-readiness.php" | docker exec -i -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php
g update-ref refs/heads/production "$commit" "$base"
docker exec -i -u root -w /var/www/shopsbox/backend projects-shopsbox-1 php /dev/stdin "$commit" "$base" <<'PHP'
<?php
$p='var/deployed-release.json';$d=json_decode(file_get_contents($p),true,512,JSON_THROW_ON_ERROR);
$d['commit']=$argv[1];$d['baseline']=$argv[2];$d['published_at']=gmdate('Y-m-d\TH:i:s\Z');$d['moderation_preview']=true;$d['published_product_required']=true;
$t=$p.'.moderation-readiness-tmp';file_put_contents($t,json_encode($d,JSON_THROW_ON_ERROR)."\n");chmod($t,0644);rename($t,$p);
PHP
rm -- "$app/var/editor-maintenance.flag"
for host in shopsbox.ru demo-store.shopsbox.ru; do test "$(curl -sS --connect-timeout 3 --max-time 20 --resolve "$host:443:127.0.0.1" -o /dev/null -w '%{http_code}' "https://$host/")" = 200; done
trap - ERR INT TERM
echo "PASS moderation/readiness release $commit; schema/data/private settings unchanged; maintenance OFF"
