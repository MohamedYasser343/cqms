#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
if [[ -z "${DISPLAY:-}" ]]; then
  display_number=105
  while [[ -S "/tmp/.X11-unix/X$display_number" ]]; do display_number=$((display_number+1)); done
  Xvfb ":$display_number" -screen 0 1440x1000x24 -nolisten tcp >/tmp/cqms-xvfb.log 2>&1 &
  x_pid=$!
  trap 'kill "$x_pid" 2>/dev/null || true' EXIT
  export DISPLAY=":$display_number"
  for attempt in {1..30}; do [[ -S "/tmp/.X11-unix/X$display_number" ]] && break; sleep 0.1; done
fi
export CQMS_HEADED=1
npx playwright test "$@"
