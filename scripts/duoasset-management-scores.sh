#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
APP_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
PHP="/usr/bin/php"
LOG="$APP_DIR/storage/logs/duoasset-management-scores.log"

cd "$APP_DIR"

{
    echo "Management score run started: $(date)"
    "$PHP" artisan stocks:score-management
    echo "Management score run completed: $(date)"
} >> "$LOG" 2>&1