#!/bin/sh
# Runs the sandbox tests in throw-away Docker containers (nothing touches a real Bareos).
# Usage: sh tests/run.sh [test_helper|test_delete|test_users|test_storage|test_database|views|i18n|dump]...
# "dump" runs the generated database dumps against real MariaDB/PostgreSQL containers.
# The helper tests print the helper's answers for review; lines with FAIL/ERRO or
# a PHP warning deserve a look. bareos-dir/bareos-sd/bconsole are replaced by stubs.
set -eu
cd "$(dirname "$0")/.."
ROOT=$(pwd)
IMAGE=${IMAGE:-php:8.3-cli}
TESTS=${*:-test_helper test_delete test_users test_storage test_database views i18n}
case "$(uname -s)" in MINGW*|MSYS*) export MSYS_NO_PATHCONV=1; ROOT=$(pwd -W) ;; esac

for t in $TESTS; do
    echo "=================== $t"
    case $t in
        test_*) docker run --rm -v "$ROOT:/src:ro" "$IMAGE" sh "/src/tests/$t.sh" ;;
        views)  for v in views_delete views_users views_storage views_index; do
                    docker run --rm -v "$ROOT:/src:ro" "$IMAGE" php "/src/tests/$v.php"
                done ;;
        i18n)   python3 tests/i18n_check.py . ;;
        dump)   sh tests/test_database_dump.sh ;;
        *) echo "unknown test: $t" >&2; exit 2 ;;
    esac
done
