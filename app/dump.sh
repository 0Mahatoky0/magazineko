#!/usr/bin/env bash
set -euo pipefail

OUTPUT_FILE="${1:-project_dump.txt}"
: > "$OUTPUT_FILE"

DIRS=(
  "commands"
  "config"
  "Controller"
  "Middleware"
  "Model"
  "Service"
  "Utils"
  "views"
)

for dir in "${DIRS[@]}"; do
  if [ -d "$dir" ]; then
    while IFS= read -r -d '' file; do
      {
        printf '================================================================================\n'
        printf 'FILE: %s\n' "$file"
        printf '================================================================================\n'
        cat "$file"
        printf '\n\n'
      } >> "$OUTPUT_FILE"
    done < <(find "$dir" -type f -print0 | sort -z)
  fi
done

echo "Export terminé dans : $OUTPUT_FILE"