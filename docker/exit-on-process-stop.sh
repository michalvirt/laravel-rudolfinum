#!/bin/sh
#
# Supervisord event listener: stops supervisord as soon as one of its processes exits or fails to start,
# so the container stops and Docker restarts it instead of running half of the application.

set -u

printf 'READY\n'

while read -r header; do
    length=$(printf '%s' "$header" | sed -n 's/.*len:\([0-9][0-9]*\).*/\1/p')

    if [ -n "$length" ]; then
        head -c "$length" >/dev/null
    fi

    echo "exit-on-process-stop: a process stopped, stopping supervisord." >&2
    kill -TERM "$(cat /run/supervisord.pid)" 2>/dev/null || true

    printf 'RESULT 2\nOK'
    printf 'READY\n'
done
