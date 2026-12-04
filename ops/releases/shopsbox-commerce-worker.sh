#!/usr/bin/env bash
set -Eeuo pipefail
kind=${1:?queue kind}
case "$kind" in
 notifications) memory=128m;phpmemory=96M;cpu=0.20;queue=commerce_notifications;;
 heavy) memory=256m;phpmemory=192M;cpu=0.35;queue=commerce_heavy;;
 *) exit 1;;
esac
test -r /etc/shopsbox-commerce/worker.env
test "$(docker inspect projects-shopsbox-1 --format '{{.State.Running}}')" = true
image=$(docker inspect projects-shopsbox-1 --format '{{.Config.Image}}')
network=$(docker inspect projects-shopsbox-1 --format '{{range $name,$settings := .NetworkSettings.Networks}}{{$name}} {{end}}')
read -r -a networks <<< "$network"
test "${#networks[@]}" = 1
exec docker run --rm --name "shopsbox-commerce-$kind" --read-only --tmpfs /tmp:rw,nosuid,nodev,size=64m \
 --cap-drop ALL --security-opt no-new-privileges --pids-limit 64 --memory "$memory" --cpus "$cpu" --stop-signal SIGTERM \
 --env-file /etc/shopsbox-commerce/worker.env --volumes-from projects-shopsbox-1 --network "${networks[0]}" \
 --user 33:33 --workdir /var/www/shopsbox/backend --entrypoint php "$image" bin/console messenger:consume "$queue" \
 --env=prod --no-debug --no-interaction --memory-limit="$phpmemory" --time-limit=300 --limit=100 --sleep=2
