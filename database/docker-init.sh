#!/bin/sh
# Lo ejecuta la imagen de MySQL SOLO la primera vez que se crea el volumen
# (docker-entrypoint-initdb.d). Crea el esquema base y aplica todas las
# migraciones, así una instalación nueva queda completa.
# El seed de QA NO se carga acá: se carga a mano (ver README).
set -e
mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE" < /database/schema.sql
sh /database/migrate_all.sh
