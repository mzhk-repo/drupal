#!/bin/sh
password=$(cat /run/secrets/drupal_db_backup_password)
case "$password" in
    ''|*[!0123456789abcdef]*) echo 'Invalid backup secret format' >&2; exit 1 ;;
esac
docker_process_sql <<SQL
CREATE USER 'backup'@'%' IDENTIFIED BY '$password';
GRANT SELECT, LOCK TABLES, SHOW VIEW, TRIGGER ON \`drupal\`.* TO 'backup'@'%';
SQL
