#!/bin/bash
set -euo pipefail

if [[ ! "${MYSQL_USER:-}" =~ ^[A-Za-z0-9_]+$ ]]; then
    echo "MYSQL_USER must contain only letters, digits, and underscores." >&2
    exit 1
fi

mysql --user=root --password="${MYSQL_ROOT_PASSWORD}" --execute="CREATE DATABASE IF NOT EXISTS restaurant_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT ALL PRIVILEGES ON restaurant_test.* TO '${MYSQL_USER}'@'%';"
