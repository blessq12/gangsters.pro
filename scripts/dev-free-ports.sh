#!/usr/bin/env bash
# Освобождает локальные порты DEV-стека перед composer run dev.
# Трогает только php (artisan serve / reverb). Docker на 8080 не трогаем.

set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

REVERB_PORT_TO_FREE="8082"
if [[ -f .env ]]; then
  while IFS= read -r line || [[ -n "$line" ]]; do
    case "$line" in
      REVERB_SERVER_PORT=*)
        REVERB_PORT_TO_FREE="${line#REVERB_SERVER_PORT=}"
        REVERB_PORT_TO_FREE="${REVERB_PORT_TO_FREE%\"}"
        REVERB_PORT_TO_FREE="${REVERB_PORT_TO_FREE#\"}"
        ;;
      REVERB_PORT=*)
        if [[ "$REVERB_PORT_TO_FREE" == "8082" ]]; then
          REVERB_PORT_TO_FREE="${line#REVERB_PORT=}"
          REVERB_PORT_TO_FREE="${REVERB_PORT_TO_FREE%\"}"
          REVERB_PORT_TO_FREE="${REVERB_PORT_TO_FREE#\"}"
        fi
        ;;
    esac
  done < .env
fi

PORTS=(8000 "$REVERB_PORT_TO_FREE")

free_php_port() {
  local port="$1"
  local pids
  pids="$(lsof -nP -iTCP:"$port" -sTCP:LISTEN 2>/dev/null | awk 'NR>1 && $1=="php" {print $2}' | sort -u || true)"
  if [[ -z "${pids}" ]]; then
    echo "dev-free-ports: :${port} free"
    return 0
  fi
  echo "dev-free-ports: killing php on :${port} → ${pids}"
  # shellcheck disable=SC2086
  kill ${pids} 2>/dev/null || true
  sleep 0.4
  pids="$(lsof -nP -iTCP:"$port" -sTCP:LISTEN 2>/dev/null | awk 'NR>1 && $1=="php" {print $2}' | sort -u || true)"
  if [[ -n "${pids}" ]]; then
    echo "dev-free-ports: kill -9 on :${port} → ${pids}"
    # shellcheck disable=SC2086
    kill -9 ${pids} 2>/dev/null || true
  fi
}

for port in "${PORTS[@]}"; do
  if [[ -z "${port}" || ! "${port}" =~ ^[0-9]+$ ]]; then
    continue
  fi
  free_php_port "${port}"
done
