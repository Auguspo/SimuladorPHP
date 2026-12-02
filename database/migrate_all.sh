#!/bin/sh
# Corre TODAS las migraciones en orden. Son idempotentes: se puede ejecutar
# las veces que haga falta sobre una base existente sin perder datos ni la
# configuración editada desde /opciones.
#
# Uso (desde la carpeta php/, con Docker levantado):
#   docker compose exec db sh /database/migrate_all.sh
set -e
DIR="$(cd "$(dirname "$0")" && pwd)"
DB="${MYSQL_DATABASE:-simulador_db}"
PASS="${MYSQL_ROOT_PASSWORD:-root_password}"

for f in \
  update_users_table.sql \
  update_events_and_settings.sql \
  update_traction_and_stimulus.sql \
  update_driver_profiles.sql \
  update_driver_profile_risk_enum.sql \
  update_scoring_profiles.sql \
  update_session_original_id.sql \
  update_retraining_checklist.sql \
  update_driver_profile_reports.sql \
  update_configurable_rules.sql \
  update_scoring_items.sql
do
  echo "-> $f"
  mysql --default-character-set=utf8mb4 -uroot -p"$PASS" "$DB" < "$DIR/$f"
done
echo "Migraciones OK"
