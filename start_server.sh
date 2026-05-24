#!/bin/bash

SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
PROJECTS_DIR="$SCRIPT_DIR/projects"

# 환경변수로 포트 설정 가능 (기본값: 8000)
PORT="${PHP_SERVER_PORT:-8000}"

echo "Starting PHP server..."
echo "  Root:    $PROJECTS_DIR"
echo "  Port:     $PORT"
echo "  URL:      http://localhost:$PORT"
echo ""

php -S "0.0.0.0:$PORT" -t "$PROJECTS_DIR"
