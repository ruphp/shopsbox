#!/usr/bin/env bash
set -Eeuo pipefail
main_pid=$BASHPID
umask 077
stage=${1:?stage} commit=${2:?commit} mode=${3:---check}
base=b7940320df26666e4e46b68748a6645ff10fce16
[[ "$commit" =~ ^[a-f0-9]{40}$ ]]
test "$stage" = "/root/shopsbox-publication-review-${commit:0:12}"
case "$mode" in --check|--backup|--apply) ;; *) exit 1;; esac
root=/srv/apps/shopsbox app=/srv/apps/shopsbox/backend repo=/srv/repos/shopsbox.git
files=(
backend/src/Tenant/Application/Dto/StoreLaunchProgress.php
backend/src/Tenant/Application/UseCase/UpdateStorePublicationUseCase.php
backend/src/Tenant/Infrastructure/Persistence/Doctrine/Entity/Store.php
backend/src/Tenant/Infrastructure/Persistence/Doctrine/Repository/DoctrineStoreRepository.php
backend/src/Tenant/Presentation/Http/Controller/StorePublicationController.php
backend/templates/tenant/_owner_launch_state.html.twig
backend/templates/tenant/owner_dashboard.html.twig
backend/templates/tenant/store_publication.html.twig
)
g() { git --git-dir="$repo" "$@"; }
console() { docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php bin/console "$@" --env=prod --no-debug --no-interaction; }
tree() {
    local path count=0
    while IFS= read -r path; do
        test "$path" != backend/config/services_test.yaml || continue
        g show "$1:$path" | cmp -s - "$root/$path"
        count=$((count+1))
    done < <(g ls-tree -r --name-only "$1" -- backend/src backend/templates backend/config backend/public backend/migrations backend/composer.json backend/composer.lock backend/symfony.lock)
    test "$count" = 645
    echo 'PASS 645 exact runtime files'
}
publish() {
    local tmp
    tmp=$(mktemp "$(dirname "$root/$2")/.publication-review.XXXXXXXX")
    install -m644 "$1" "$tmp"
    chown --reference="$root/$2" "$tmp"
    chmod --reference="$root/$2" "$tmp"
    mv -fT "$tmp" "$root/$2"
}
rollback() {
    trap - ERR INT TERM
    local path current
    current=$(g rev-parse refs/heads/production)
    test "$current" = "$base" || test "$current" = "$commit" || return 1
    for path in "${files[@]}"; do
        cmp -s "$root/$path" "$stage/candidate/$path" || cmp -s "$root/$path" "$stage/backup/$path" || return 1
    done
    for path in "${files[@]}"; do publish "$stage/backup/$path" "$path" || return 1; done
    cp "$stage/backup/deployed-release.json" "$app/var/deployed-release.json" || return 1
    if test "$current" = "$commit"; then g update-ref refs/heads/production "$base" "$commit" || return 1; fi
    console cache:clear || return 1
    tree "$base" || return 1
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
test "$(g rev-parse refs/heads/staged-publication-review-${commit:0:12})" = "$commit"
test ! -e "$app/var/editor-maintenance.flag"
for path in "${files[@]}"; do test -f "$root/$path" && test ! -L "$root/$path"; done
g diff --name-only "$base" "$commit" -- backend/src backend/templates backend/config backend/public backend/migrations backend/composer.json backend/composer.lock backend/symfony.lock > "$stage/runtime.txt"
printf '%s\n' "${files[@]}" | cmp -s - "$stage/runtime.txt"
g show "$commit:ops/releases/deploy-publication-review-20261207.sh" | cmp -s - "${BASH_SOURCE[0]}"
tree "$base"
if test "$mode" = --check; then echo 'PASS exact eight-file publication preflight'; exit; fi
if test "$mode" = --backup; then
    test ! -e "$stage/backup"
    mkdir -m700 "$stage/backup"
    for path in "${files[@]}"; do
        mkdir -p "$stage/backup/$(dirname "$path")"
        cp -p "$root/$path" "$stage/backup/$path"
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
(set -o noclobber; printf 'publication-review\n' > "$app/var/editor-maintenance.flag")
trap failure ERR INT TERM
for path in "${files[@]}"; do publish "$stage/candidate/$path" "$path"; done
for path in "${files[@]}"; do
    if [[ "$path" == *.php ]]; then docker exec -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php -l "${path#backend/}"; fi
done
console lint:twig templates/tenant/store_publication.html.twig templates/tenant/owner_dashboard.html.twig templates/tenant/_owner_launch_state.html.twig
console cache:clear
tree "$commit"
sha256sum -c "$stage/backup/protected.sha256" >/dev/null
g show "$commit:ops/releases/verify-publication-review.php" | docker exec -i -u www-data -w /var/www/shopsbox/backend projects-shopsbox-1 php
g update-ref refs/heads/production "$commit" "$base"
docker exec -i -u root -w /var/www/shopsbox/backend projects-shopsbox-1 php /dev/stdin "$commit" "$base" <<'PHP'
<?php
$p='var/deployed-release.json';$d=json_decode(file_get_contents($p),true,512,JSON_THROW_ON_ERROR);
$d['commit']=$argv[1];$d['baseline']=$argv[2];$d['published_at']=gmdate('Y-m-d\TH:i:s\Z');$d['publication_review_locked']=true;
$t=$p.'.publication-review-tmp';file_put_contents($t,json_encode($d,JSON_THROW_ON_ERROR)."\n");chmod($t,0644);rename($t,$p);
PHP
rm -- "$app/var/editor-maintenance.flag"
for host in shopsbox.ru demo-store.shopsbox.ru; do
    test "$(curl -sS --connect-timeout 3 --max-time 20 --resolve "$host:443:127.0.0.1" -o /dev/null -w '%{http_code}' "https://$host/")" = 200
done
trap - ERR INT TERM
echo "PASS publication review release $commit; no schema/data/settings/widget changes; maintenance OFF"
