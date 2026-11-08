#!/bin/sh
#
# Container healthcheck: checks only the parts this container runs.

set -u

if [ "${RUN_APP:-1}" = "1" ]; then
    wget --quiet --output-document=/dev/null --timeout=3 http://127.0.0.1:8080/up || exit 1
fi

if [ "${RUN_SCHEDULER:-1}" = "1" ]; then
    pgrep -f 'artisan schedule:work' >/dev/null || exit 1
fi

exit 0
