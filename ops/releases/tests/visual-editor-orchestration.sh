#!/usr/bin/env bash
set -Eeuo pipefail
commit=${1:?Candidate required}
[[ "$commit" =~ ^[a-f0-9]{40}$ ]]
base=eec6ebfe9904d7b11ac94d1f48c5264024f0376e
root=/srv/apps/shopsbox
repo=/srv/repos/shopsbox.git
stage="/root/shopsbox-editor-${commit:0:12}"
mkdir -p /qa /srv/repos "$root" "$stage" /mock-bin /etc/nginx/sites-available /etc/nginx/snippets
git -c init.defaultBranch=production init --bare "$repo" >/dev/null
g() { git --git-dir="$repo" "$@"; }
g fetch /bundle/baseline.bundle refs/heads/production:refs/heads/production >/dev/null
g archive "$base" | tar -x -C "$root"
rm -- "$root/backend/config/services_test.yaml"
mkdir -p "$root/backend/var/private"
printf '{"commit":"%s"}\n' "$base" > "$root/backend/var/deployed-release.json"
printf '{}\n' > "$root/backend/var/private/service-information.json"
printf '{"running":true,"versions":39,"injected":false}\n' > /qa/state.json
g ls-tree -r --name-only "$base" -- backend/migrations | sed -n 's@^backend/migrations/\(Version[0-9]*\)\.php$@DoctrineMigrations\\\1@p' | sort > /qa/base-versions.txt
cp /release/tests/shopsbox-nginx-baseline.conf /etc/nginx/sites-available/shopsbox-recovery
cp /bundle/release.bundle "$stage/release.bundle"
for name in docker curl nginx systemctl; do cp /release/tests/mock-command.sh "/mock-bin/$name"; chmod 755 "/mock-bin/$name"; done
export PATH="/mock-bin:$PATH"
g fetch /bundle/release.bundle "refs/heads/firstAfterRuphp/visual-editor-navigation-20261203:refs/heads/test-candidate" >/dev/null
g show "$commit:ops/releases/prepare-visual-editor.sh" > "$stage/prepare.sh"
g show "$commit:ops/releases/deploy-visual-editor.sh" > "$stage/deploy.sh"
bash "$stage/deploy.sh" "$stage" "$commit" --check > /qa/check.log 2>&1 || { cat /qa/check.log; exit 1; }
test ! -e "$root/backend/var/editor-maintenance.flag"
test ! -e "$stage/cutover-phase"
if test "${FAILURE:-none}" = none || test "${FAILURE:-none}" = reload-delay; then
    bash "$stage/deploy.sh" "$stage" "$commit" --apply > /qa/apply.log 2>&1 || { cat /qa/apply.log; exit 1; }
    test "$(g rev-parse refs/heads/production)" = "$commit"
    test "$(cat "$stage/cutover-phase")" = published
    if test "${FAILURE:-none}" = reload-delay; then
        php -r '$s=json_decode(file_get_contents("/qa/state.json"),true); if (($s["reload_probes"]??0)<4) exit(1);'
    fi
    FAILURE=none bash "$stage/deploy.sh" "$stage" "$commit" --rollback > /qa/rollback.log 2>&1 || { cat /qa/rollback.log; exit 1; }
else
    if bash "$stage/deploy.sh" "$stage" "$commit" --apply > /qa/apply.log 2>&1; then echo 'Failure was not injected' >&2; exit 1; fi
    if test "$FAILURE" = cache-and-rollback; then
        test -f "$root/backend/var/editor-maintenance.flag"
        FAILURE=none bash "$stage/deploy.sh" "$stage" "$commit" --rollback > /qa/rollback.log 2>&1 || { cat /qa/rollback.log; exit 1; }
    fi
fi
test "$(g rev-parse refs/heads/production)" = "$base"
test "$(cat "$stage/cutover-phase")" = rolled-back
test ! -e "$root/backend/var/editor-maintenance.flag"
php -r '$s=json_decode(file_get_contents("/qa/state.json"),true); if (!$s["running"] || $s["versions"]!==42) exit(1);'
while IFS= read -r file; do
    test "$file" != backend/config/services_test.yaml || continue
    g show "$base:$file" | cmp -s - "$root/$file"
done < <(g ls-tree -r --name-only "$base" -- backend/src backend/templates backend/config backend/public backend/migrations)
while IFS= read -r file; do test ! -e "$root/$file"; done < "$stage/new.txt"
echo "PASS mocked full cutover/rollback lifecycle: ${FAILURE:-none}; old bytes/ref restored, schema retained, maintenance safely removed"
