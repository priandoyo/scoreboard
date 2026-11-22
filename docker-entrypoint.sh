#!/bin/sh
set -eu

DATA_DIR="${DATA_DIR:-/var/data}"
mkdir -p "$DATA_DIR"

# Render mounts the persistent disk at runtime, replacing the directory from
# the image. Set ownership after the mount is present so Apache/PHP can create
# SQLite files, WAL files, and lock files there.
chown -R www-data:www-data "$DATA_DIR"
chmod -R u+rwX "$DATA_DIR"

exec "$@"
