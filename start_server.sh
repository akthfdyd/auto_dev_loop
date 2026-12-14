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

# 보안: 같은 네트워크의 다른 기기에서 접근하지 못하도록 로컬 전용으로 바인딩
# 외부 기기 접속이 필요하면 아래 줄 대신 0.0.0.0 줄의 주석을 풀어 사용 (인증 없음 주의)
#php -S "0.0.0.0:$PORT" -t "$PROJECTS_DIR"
php -S "127.0.0.1:$PORT" -t "$PROJECTS_DIR"
