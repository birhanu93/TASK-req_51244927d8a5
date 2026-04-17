#!/usr/bin/env bash
#
# Docker-first test runner for the DealFlow Insight Hub (fullstack).
#
# Executes BOTH the backend PHPUnit suite and the frontend Vitest suite
# inside the single-image build (see Dockerfile). Nothing runs on the host:
# the host only needs Docker + docker compose.
#
# Usage:
#   ./run_tests.sh                 # run backend + frontend
#   ./run_tests.sh backend         # PHPUnit only
#   ./run_tests.sh frontend        # Vitest only
#   ./run_tests.sh --keep          # keep containers + volumes on exit
#

set -euo pipefail

cd "$(dirname "$0")"

KEEP=0
MODE="all"
for arg in "$@"; do
    case "$arg" in
        --keep)    KEEP=1 ;;
        backend)   MODE="backend" ;;
        frontend)  MODE="frontend" ;;
        all)       MODE="all" ;;
        -h|--help)
            grep '^#' "$0" | sed 's/^# \{0,1\}//'
            exit 0
            ;;
        *) echo "unknown arg: $arg" >&2; exit 2 ;;
    esac
done

if command -v docker-compose >/dev/null 2>&1; then
    COMPOSE=(docker-compose -f docker-compose.yml -f docker-compose.test.yml)
else
    COMPOSE=(docker compose -f docker-compose.yml -f docker-compose.test.yml)
fi

cleanup() {
    if [ "$KEEP" -ne 1 ]; then
        "${COMPOSE[@]}" down -v --remove-orphans >/dev/null 2>&1 || true
    fi
}
trap cleanup EXIT

echo "==> Building test image"
"${COMPOSE[@]}" build test-runner

echo "==> Starting ephemeral test database"
"${COMPOSE[@]}" up -d test-db

echo "==> Waiting for test database to be ready"
"${COMPOSE[@]}" run --rm --no-deps \
    --entrypoint bash test-runner -c '
        for i in $(seq 1 60); do
            if php -r "new PDO(getenv(\"DB_CONNECTION\").\":host=\".getenv(\"DB_HOST\").\";port=\".getenv(\"DB_PORT\").\";dbname=\".getenv(\"DB_DATABASE\"), getenv(\"DB_USERNAME\"), getenv(\"DB_PASSWORD\"));" >/dev/null 2>&1; then
                echo "db ready"
                exit 0
            fi
            sleep 1
        done
        echo "db never became ready" >&2
        exit 1
    '

backend_exit=0
frontend_exit=0

if [ "$MODE" = "all" ] || [ "$MODE" = "backend" ]; then
    echo "==> Backend: PHPUnit (real HTTP tests, no mocks)"
    set +e
    "${COMPOSE[@]}" run --rm test-runner bash -c '
        php artisan config:clear --ansi &&
        php artisan test --colors=always
    '
    backend_exit=$?
    set -e
fi

if [ "$MODE" = "all" ] || [ "$MODE" = "frontend" ]; then
    echo "==> Frontend: Vitest (jsdom, real modules)"
    set +e
    "${COMPOSE[@]}" run --rm --no-deps test-runner bash -c '
        npm run test -- --reporter=default
    '
    frontend_exit=$?
    set -e
fi

echo
echo "============================================================"
if [ "$MODE" = "all" ] || [ "$MODE" = "backend" ]; then
    echo "Backend  (PHPUnit): exit=${backend_exit}"
fi
if [ "$MODE" = "all" ] || [ "$MODE" = "frontend" ]; then
    echo "Frontend (Vitest):  exit=${frontend_exit}"
fi
echo "============================================================"

if [ "$backend_exit" -ne 0 ] || [ "$frontend_exit" -ne 0 ]; then
    exit 1
fi
exit 0
