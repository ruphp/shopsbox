#!/usr/bin/env bash
set -Eeuo pipefail
main_pid=$BASHPID
umask 077
stage=${1:?stage} commit=${2:?commit} mode=${3:---check}
base=3ebe4e54ef97aaeb4d8a4aac6ba2788bcfe3d1f1
[[ "$commit" =~ ^[a-f0-9]{40}$ ]]
test "$stage" = "/root/shopsbox-product-form-${commit:0:12}"
case "$mode" in --check|--backup|--apply) ;; *) exit 1;; esac
root=/srv/apps/shopsbox app=/srv/apps/shopsbox/backend repo=/srv/repos/shopsbox.git
asset=backend/public/assets/product-form.js
controller=backend/src/Catalog/Presentation/Http/Controller/OwnerProductController.php
template=backend/templates/tenant/product_form.html.twig
files=("$asset" "$controller" "$template")
g() { git --git-dir="$repo" "$@"; }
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
    tmp=$(mktemp "$(dirname "$root/$2")/.product-form.XXXXXXXX")
    install -m644 "$1" "$tmp"
    if test -f "$root/$2"; then chown --reference="$root/$2" "$tmp"; chmod --reference="$root/$2" "$tmp"; fi
    mv -fT "$tmp" "$root/$2"
}
rollback() {
    trap - ERR INT TERM
    local current
    current=$(g rev-parse refs/heads/production)
    test "$current" = "$base" || test "$current" = "$commit" || return 1
    for path in "$template" "$controller"; do
        cmp -s "$root/$path" "$stage/candidate/$path" || cmp -s "$root/$path" "$stage/backup/$path" || return 1
    done
    if test -e "$root/$asset"; then cmp -s "$root/$asset" "$stage/candidate/$asset" || return 1; fi
    publish "$stage/backup/$template" "$template" || return 1
    publish "$stage/backup/$controller" "$controller" || return 1
    test ! -e "$root/$asset" || rm -- "$root/$asset" || return 1
    cp "$stage/backup/deployed-release.json" "$app/var/deployed-release.json" || return 1
    if test "$current" = "$commit"; then g update-ref refs/heads/production "$base" "$commit" || return 1; fi
    console cache:clear
    tree "$base" 639
}
failure() {
    local code=$?
    test "$code" != 0 || code=1
    if test "$BASHPID" != "$main_pid"; then exit "$code"; fi
    trap - ERR INT TERM
    rollback || echo 'Rollback requires inspection' >&2
    exit "$code"
}
exec 9>"$app/var/shopsbox-git-deploy.lock"
flock -n 9
test "$(g rev-parse refs/heads/production)" = "$base"
test "$(g rev-parse refs/heads/staged-product-form-${commit:0:12})" = "$commit"
test ! -e "$app/var/editor-maintenance.flag"
test -f "$root/$template" && test ! -L "$root/$template"
test ! -e "$root/$asset" && test ! -L "$root/$asset"
g diff --name-only "$base" "$commit" -- backend/src backend/templates backend/config backend/public backend/migrations backend/composer.json backend/composer.lock backend/symfony.lock > "$stage/runtime.txt"
printf '%s\n' "${files[@]}" | cmp -s - "$stage/runtime.txt"
g show "$commit:ops/releases/deploy-product-form-20261206.sh" | cmp -s - "${BASH_SOURCE[0]}"
tree "$base" 639
if test "$mode" = --check; then echo 'PASS exact three-file product form preflight'; exit; fi
if test "$mode" = --backup; then
    test ! -e "$stage/backup"
    mkdir -m700 "$stage/backup"
    for path in "$template" "$controller"; do
        mkdir -p "$stage/backup/$(dirname "$path")"
        cp -p "$root/$path" "$stage/backup/$path"
    done
    cp "$app/var/deployed-release.json" "$stage/backup/deployed-release.json"
    printf '%s\n' "$asset" > "$stage/backup/absent-before.txt"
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
trap failure ERR INT TERM
for path in "${files[@]}"; do publish "$stage/candidate/$path" "$path"; done
docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php -l src/Catalog/Presentation/Http/Controller/OwnerProductController.php
console lint:twig templates/tenant/product_form.html.twig
console cache:clear
tree "$commit" 640
sha256sum -c "$stage/backup/protected.sha256" >/dev/null
for host in shopsbox.ru demo-store.shopsbox.ru; do
    test "$(curl -sS --connect-timeout 3 --max-time 20 --resolve "$host:443:127.0.0.1" -o /dev/null -w '%{http_code}' "https://$host/")" = 200
done
test "$(curl -sS --connect-timeout 3 --max-time 20 --resolve shopsbox.ru:443:127.0.0.1 https://shopsbox.ru/assets/product-form.js | sha256sum | cut -d' ' -f1)" = "$(sha256sum "$stage/candidate/$asset" | cut -d' ' -f1)"
g update-ref refs/heads/production "$commit" "$base"
docker exec -i -u root -w /var/www/shopsbox/backend projects-shopsbox-1 php /dev/stdin "$commit" "$base" <<'PHP'
<?php
$p='var/deployed-release.json';$d=json_decode(file_get_contents($p),true,512,JSON_THROW_ON_ERROR);
$d['commit']=$argv[1];$d['baseline']=$argv[2];$d['published_at']=gmdate('Y-m-d\TH:i:s\Z');$d['product_link_auto']=true;
$t=$p.'.product-form-tmp';file_put_contents($t,json_encode($d,JSON_THROW_ON_ERROR)."\n");chmod($t,0644);rename($t,$p);
PHP
trap - ERR INT TERM
echo "PASS product form release $commit; schema/private settings/widget unchanged"
