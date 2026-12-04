#!/usr/bin/env bash
exec php /release/tests/mock-cutover.php "$(basename "$0")" "$@"
