# TaskList — verificación de 3.0.0 (rama dev/3.0.0)

**Versión en desarrollo:** 3.0.0 (`2026110300`) · **Rama:** `dev/3.0.0`
**Objetivo:** validar los tres puntos del backlog (`es/tareas-backlog.md`) antes de liberar.

## 1. Entorno de pruebas (previo a todo)

- [ ] Copiar el contenido de la rama `dev/3.0.0` como `mod/googlemeet` en un checkout de Moodle 4.x de desarrollo.
- [ ] Ejecutar la actualización: `php admin/cli/upgrade.php` (o *Site administration → Notifications*) y confirmar que el paso `2026110300` crea la tabla `googlemeet_sync_log` sin errores.
- [ ] `php admin/cli/purge_caches.php`.
- [ ] Ejecutar PHPUnit completo: `vendor/bin/phpunit --configuration mod/googlemeet/phpunit.xml`
      (no se pudo ejecutar en la máquina de desarrollo: no hay checkout de Moodle ni PHP local; el lint pasó vía Docker `php:8.4-cli-alpine`).
- [ ] Verificar con `failOnWarning`/`failOnDeprecation` activos: `sync_log_test`, `stale_recurrence_test` (2 tests nuevos/modificados) y `locallib_test` (test nuevo de horario).

## 2. Backlog #1 — auto-sincronización (autosync)

- [ ] Crear una actividad con «Horas tras finalizar la sesión para auto-sincronizar» = 4 (default).
- [ ] Simular una sesión que termina y comprobar en el cron (`mtrace`) que:
  - el primer intento se produce a fin de sesión + 4 h;
  - si Drive no tiene aún la grabación, el evento sigue abierto (`autosynced = 0`) y se reintenta
    cada `syncretryinterval` (no se rinde a los 3 intentos);
  - tras 72 h sin grabación, el evento se cierra con «giving up» y **llega el aviso
    `autosyncfailed`** (popup + email) al profesorado con capacidad `mod/googlemeet:syncgoogledrive`.
- [ ] Comprobar que una grabación que aparece tarde en Drive (p. ej. publicada a las 12–24 h)
      **se sincroniza sola** sin sync manual (este era el fallo original).
- [ ] Tras un sync manual de la actividad, verificar que `googlemeet_reset_exhausted_autosync_events()`
      reabre la sesión rendida (`syncattempts` queda ≥ `maxsyncattempts` al rendirse, para ello).
- [ ] Revisar la tabla `mdl_googlemeet_sync_log`: una fila por tick de autosync (status, contadores,
      mensaje) y una por sync manual del botón del profesorado.
- [ ] Entrar como administrador en *Site administration → Plugins → Activity modules → Google Meet →
      **Google Meet sync status*** (capability `moodle/site:config`):
  - la tabla «Auto-sync problems» lista la actividad con sus ejecuciones fallidas/reintentos/rendidas;
  - la tabla «Last sync per activity» muestra fecha y estado del último sync manual y automático;
  - los textos aparecen en español (strings `adminstatus_*`).

## 3. Backlog #2 — «Máximo de próximos eventos»

- [ ] En una actividad con >5 sesiones futuras, fijar «Máximo de próximos eventos» = 3 y guardar.
- [ ] Verificar en la página de la actividad que **ninguna lista supera 3 sesiones**: el bloque de
      próximas clases (1 destacada + 2 filas) y la sección «Horario completo» (antes mostraba todas).
- [ ] Cambiar el valor a 1 y a 10 (límites) y repetir.
- [ ] Confirmar que las sesiones canceladas siguen mostrándose como «Cancelada» dentro del límite.
- [ ] Revisar el texto de ayuda del campo (es/en) que ahora dice que el límite aplica a todas las listas.

## 4. Backlog #3 — alertas de «Recurrencia abandonada» repetidas

- [ ] Forzar una actividad stale (sesiones futuras + última grabación de hace >N semanas) y ejecutar
      `php admin/cli/scheduled_task.php --execute="\mod_googlemeet\task\check_stale_recurrence"`: llega 1 aviso.
- [ ] Hacer que deje de ser stale (añadir grabación reciente o quitar sesiones futuras) y ejecutar la
      tarea **dos veces**: tras la primera NO se re-arma (aparece `stalerecovered_<id>` en
      `mdl_config_plugins`); tras la segunda se borra el estado de alerta.
- [ ] Volver a dejarla stale entre medias (parpadeo): el marcador de recuperación se borra y **no**
      sale un nuevo aviso mientras dure la ventana de re-notificación (`stalerecurrence_renotifydays`).
- [ ] Confirmar que la ventana de re-notificación sigue respetándose (28 días por defecto).

## 5. Checklist de release (obligatorio, ver AGENTS.md)

- [ ] Diff de `mod/googlemeet` de producción (www.fpvirtualaragon.es) contra la rama: portar primero
      cualquier hotfix de producción, verbatim.
- [ ] Confirmar el floor de versión de producción (mínimo `2026101601`); `2026110300` es mayor.
- [ ] Nada que desplegar sin bump de `version.php` (ya hecho: `2026110300`).
- [ ] Revisar el changelog 3.0.0 del README (fechas y descripción de los cambios).
- [ ] Decidir si `maxsyncattempts`/`syncretryinterval` se ajustan en producción al subir (los nuevos
      defaults de código no tocan configs ya guardadas; el fix funciona con los valores actuales).

## 6. Tras el despliegue en producción

- [ ] Vigilar el cron una semana: líneas «result=...» del autosync y ausencia de «giving up» injustificados.
- [ ] Vigilar la bandeja de soporte: avisos `autosyncfailed` que correspondan a sesiones realmente
      no grabadas (falso positivo = Google publicó tarde >72 h).
- [ ] Marcar en `es/tareas-backlog.md` cada punto como resuelto cuando se valide.
