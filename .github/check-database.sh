#!/usr/bin/env bash
# The new files only work once the database has every update in migrations/. Those are run by hand,
# after a backup. LIVE_DATABASE holds the name of the last one run on the live database.
set -euo pipefail
output=${GITHUB_OUTPUT:-/dev/stdout}
newest=$(basename "$(ls migrations/*.sql | sort | tail -n 1)")
live=$(printf '%s' "${LIVE_DATABASE:-}" | tr -d '[:space:]')

if [ -z "$live" ] && [ "${GITHUB_EVENT_NAME:-}" = workflow_dispatch ]; then
  echo "::error::Not uploaded: add the LIVE_DATABASE variable first. See \"Automatic uploads\" in the README."
  exit 1
elif [ -z "$live" ]; then
  echo "::notice::Not uploaded: automatic uploads are not set up yet. See \"Automatic uploads\" in the README."
  echo "ready=no" >> "$output"
elif [ ! -f "migrations/$live" ]; then
  echo "::error::Not uploaded: LIVE_DATABASE is \"$live\", which is not a file in migrations/."
  exit 1
elif [ "$live" != "$newest" ]; then
  echo "::error::Not uploaded: the live database still needs an update. Back it up, run these in phpMyAdmin in order, set LIVE_DATABASE to $newest, then run this again:"
  for file in migrations/*.sql; do
    [[ "$(basename "$file")" > "$live" ]] && echo "  $(basename "$file")"
  done
  exit 1
else
  echo "ready=yes" >> "$output"
fi
