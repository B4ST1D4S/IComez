#!/bin/sh
# Arranque de IComez en Railway (Railpack usa este archivo si existe en la raíz del proyecto).
# Igual al arranque estándar de Laravel en Railpack, pero además corre dentro del mismo servicio:
#   - el procesador de la cola (fotos de productos, sincronizaciones, avisos), y
#   - el programador de tareas (sincronización cada 15 min, automatización cada 5 min, limpiezas).
# Así no hace falta pagar servicios aparte. Si algún día se crean servicios «worker» y «cron»
# en Railway, poner ICOMEZ_EMBEDDED_WORKERS=false en el servicio web para no duplicarlos.

if [ "$RAILPACK_SKIP_MIGRATIONS" != "true" ]; then
  echo "Aplicando migraciones ..."
  php artisan migrate --force
fi

php artisan storage:link
php artisan optimize:clear
php artisan optimize

# Repite un proceso para siempre: si se cae o termina (--max-time), vuelve a arrancar en 5 s.
keep_running() {
  while true; do
    "$@"
    echo "[icomez] '$*' terminó; se reinicia en 5 s"
    sleep 5
  done
}

if [ "${ICOMEZ_EMBEDDED_WORKERS:-true}" = "true" ]; then
  echo "Iniciando la cola de trabajos y el programador de tareas ..."
  keep_running php artisan queue:work --queue=priority,default,sync --sleep=3 --tries=3 --max-time=3600 &
  keep_running php artisan schedule:work &
fi

echo "Iniciando el servidor web ..."
exec docker-php-entrypoint --config /Caddyfile --adapter caddyfile 2>&1
