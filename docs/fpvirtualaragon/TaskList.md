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

---

# 3.0.2 — avisos sin fallback a administradores (`2026121500`)

**Regla:** ningún aviso del plugin se envía a los administradores del sitio por ser administradores.
Si nadie en el curso puede solucionarlo, no se envía nada (solo traza `mtrace`).

## 7. Pruebas automáticas (PHPUnit)

Ejecutado el 2026-12-14 en Docker (Moodle 5.0.12, PHP 8.3, PostgreSQL 17, PHPUnit 11.5) con el
`phpunit.xml` del plugin (`failOnWarning` + `failOnDeprecation`):

- [x] `stale_recurrence_test` + `autosync_alert_test`: 22 tests, 77 aserciones, todo en verde.
- [x] Aviso de recurrencia abandonada (`googlemeet_send_stale_alert`):
  - [x] creador válido (correo = `creatoremail`, activo, profesor con edición) → solo él (1 mensaje);
  - [x] coincidencia de correo sin distinguir mayúsculas;
  - [x] varios usuarios con el mismo correo → el que puede editar la actividad, sin `debugging`;
  - [x] creador suspendido o borrado → profesorado del curso que puede editar (no el profesor sin edición, no el alumnado);
  - [x] creador sin permisos en el curso (alumno, no matriculado, correo desconocido o vacío) → profesorado del curso;
  - [x] profesorado con cuenta suspendida o matrícula suspendida → no cuenta;
  - [x] nadie → 0 mensajes; un administrador no matriculado **nunca** recibe, ni siquiera si su correo es el `creatoremail`;
  - [x] módulo inexistente → 0 mensajes.
- [x] Tarea `check_stale_recurrence`: avisa al profesorado (nunca al admin), respeta la ventana de reaviso;
      sin destinatarios registra `stale <id>: no recipients`, marca `stalealert_<id>` igualmente y el
      profesor matriculado después recibe el aviso en la siguiente ventana.
- [x] `notify_no_recording` (autosync): sin profesorado activo con `mod/googlemeet:syncgoogledrive` → 0 mensajes;
      con profesor activo → solo él; el admin nunca.
- [x] Corregido el test de parpadeo (`test_task_flicker_back_to_stale_does_not_realert_immediately`), que
      fallaba en la rama porque comprobaba sobre un *sink* de mensajes sin vaciar.
- [ ] Suite completa: 162 tests; **13 errores + 3 fallos ajenos a 3.0.2** (`client_test`,
      `folder_primary_matching_test`: «unexpected database modification / change of $USER», slots de eventos,
      zona horaria del nombre de la grabación). Son idénticos en `aeef120` sin estos cambios: revisar aparte
      antes del release.

## 8. Verificación manual en preproducción

- [ ] Actividad stale cuyo creador está activo y es profesor con edición: llega 1 aviso solo a él.
- [ ] Actividad stale con el creador **suspendido** (caso real: 9 de 55 en producción): el aviso llega al
      profesorado con edición del curso y a ningún administrador.
- [ ] Actividad stale en un curso sin profesorado activo: no llega nada; en el log del cron aparece
      `stale <id>: no recipients` y el resumen `... N without recipients`.
- [ ] Comprobar en `mdl_config_plugins` que `stalealert_<id>` se marca también en el caso anterior.
- [ ] Autosync que se rinde en una actividad sin profesorado activo: no hay aviso `autosyncfailed`
      y el cron muestra «no-recording alert has no recipients».
- [ ] Revisar en *Administración → Plugins → Google Meet* los textos de «Avisos de recurrencia abandonada» (es/en).
- [ ] Tras actualizar, confirmar en la bandeja de los administradores que **no** llegan más avisos
      «Recurrencia de Google Meet posiblemente abandonada».

## 9. Checklist de release 3.0.2

- [x] Portado de producción 2.29.5: `recordinglinkaccess` por defecto `domain` y comentario en `settings.php`.
- [x] `client::recording_link_access()`: ajuste nunca guardado → `domain` (no el modo antiguo `makerecordingspublic`);
      `''` guardado explícitamente sigue respetando el interruptor antiguo. Test `recording_link_access_test`
      (3 tests en verde, 2026-12-14).
- [x] `git diff 9f8c7c0..HEAD -- settings.php`: ninguna línea quita `domain` del valor por defecto (solo `''` → `'domain'`).
- [x] Aplicado `googlemeet-prod-2.29.5.patch` (`git apply --3way`): version.php → la de la rama (`2026121500`);
      README → entradas 3.0.x + 2.29.5; settings.php → comentario de producción verbatim. Comprobado contra
      `9f8c7c0` + parche: bloque `recordinglinkaccess` idéntico a producción y entrada 2.29.5 del README idéntica.
- [ ] En preproducción, con `recordinglinkaccess` borrado de `mdl_config_plugins`, sincronizar y comprobar que
      la grabación queda compartida con el dominio (no «cualquiera con el enlace»).
- [x] `db/access.php`: sin cambios de capacidades.
- [x] Diff de producción: el parche `googlemeet-prod-2.29.5.patch` (`git diff HEAD` en producción, sobre
      `9f8c7c0`, sin commits locales) es la única diferencia de código, y está integrado (incluidas las 3 líneas del `README.md`).
- [x] `version.php`: 3.0.2, `2026121500` > producción `2026102700` > rama anterior `2026112300`. Sin cambios de esquema.
- [x] Changelog 3.0.2 en el README.
- [ ] Tras el despliegue, al ser nueva la versión, revisar la página «Nuevos ajustes» si aparece
      `recordinglinkaccess` y confirmar que queda en `domain`.

---

# 3.0.3 — avalancha de avisos «autosyncfailed» (`2026121800`)

## 10. Pruebas automáticas (PHPUnit)

Ejecutado el 2026-12-16 en Docker (Moodle 5.0, PHP 8.3, PostgreSQL 17, PHPUnit 11.5, `failOnWarning` + `failOnDeprecation`):

- [x] `autosync_avalanche_test` (9 tests), junto con `autosync_alert_test`, `stale_recurrence_test`, `soft_delete_test`,
      `recording_link_access_test` y `sync_log_test`: 53 tests en verde.
- [x] Sync manual sobre una sala con sesiones antiguas agotadas → no se reabren; ningún aviso.
- [x] Límite de la ventana (48 h desde 3.0.3): agotada a 47 h → se reabre; a 49 h → no; ya avisada → no.
- [x] Sesión con la grabación ya importada (en la ventana y fuera de ella) → se cierra como `success`, 0 mensajes.
- [x] Una grabación borrada (papelera) o de otra sesión no cuenta; la franja se corta en la sesión siguiente.
- [x] Sesión sin grabación al agotarse la ventana → exactamente 1 mensaje por profesor (nunca al admin);
      después, reset + tick → 0, y reapertura forzada + tick → 0 (marca persistente).
- [x] Sesión evaluada por primera vez ya fuera de la ventana (reabierta por la 3.0.2) → se cierra sin aviso.
- [x] Regresión: una grabación tardía dentro de la ventana (fin + 20 h) se sigue importando.
- [x] Migración: marca las cerradas con primer vencimiento pasado y las abiertas fuera de la ventana; no toca el resto.
- [x] Comprobación de mutantes: al reintroducir cada causa (reset sin ventana, sin comprobar la grabación, sin marca),
      falla exactamente el test correspondiente.

## 11. Despliegue y verificación en producción

- [ ] Avisar al profesorado/soporte: la ventana de reintento baja de 72 h a 48 h; una grabación publicada
      por Drive más tarde ya no entra sola (el sync manual sí la importa).
- [ ] Antes de actualizar: anotar `SELECT COUNT(*) FROM mdl_googlemeet_events WHERE autosynced = 0 AND syncattempts = 0
      AND eventdate < UNIX_TIMESTAMP() - 2*86400;` (sesiones reabiertas por syncs manuales).
- [ ] Actualizar (`php admin/cli/upgrade.php`): el paso `2026121600` crea `noreconotified` y marca el histórico.
      Comprobar `SELECT COUNT(*) FROM mdl_googlemeet_events WHERE noreconotified > 0;`.
- [ ] Hacer un sync manual en una sala con sesiones antiguas y verificar en el siguiente tick del cron que no sale
      ningún «no-recording alert sent».
- [ ] Vigilar 48 h el cron: los «giving up» deben ir seguidos de un único aviso o de «already sent» / «never attempted».
- [ ] Reactivar el canal email de `autosyncfailed` (desactivado como mitigación) solo cuando lo anterior esté verificado.
      **No usar «locked»** en las preferencias del proveedor: en Moodle 4.5.12 bloquear un canal lo fuerza.
- [ ] Confirmar que 2026121800 > versión en producción (2026121500).
- [ ] Entorno de pruebas: instalar 3.0.3 (`2026121800`), ejecutar `php admin/cli/upgrade.php` y comprobar en
      *Administración del sitio → Extensiones → Google Meet* los ajustes «Avisar al profesorado cuando la
      auto-sincronización no encuentra grabación» (activado) y «Activar avisos de recurrencia abandonada» (desactivado).

## 12. Aviso de recurrencia abandonada desactivado por defecto (3.0.3)

- [x] `stalerecurrence_enabled` por defecto `0`; sin valor guardado también cuenta como desactivado
      (tests `test_task_disabled_by_default_when_unset` y `test_settings_default_is_disabled`).
- [ ] En producción el ajuste puede estar guardado a `1` (el valor por defecto anterior se guardó al actualizar).
      Tras desplegar, comprobar `SELECT value FROM mdl_config_plugins WHERE plugin = 'googlemeet' AND name = 'stalerecurrence_enabled';`
      y, si vale `1`, desmarcar «Activar avisos de recurrencia abandonada» o ejecutar
      `php admin/cli/cfg.php --component=googlemeet --name=stalerecurrence_enabled --set=0`.

## 13. Aviso «autosyncfailed» a las 6 horas (3.0.3)

- [x] Solo en actividades con `autosynchours` > 0 (con 0 no hay auto-sincronización ni aviso): test
      `test_activity_with_autosync_hours_zero_never_notifies`.
- [x] El aviso se decide 6 h después de la hora de auto-sincronización (fin + `autosynchours`), no antes; el
      reintento previo se adelanta a ese momento (`test_no_notice_before_the_notice_point_and_retry_capped_to_it`).
- [x] Sin grabación y sin sync manual → 1 aviso por profesor; los reintentos siguen hasta 48 h y al rendirse no
      sale otro (`test_notice_at_six_hours_once_per_teacher_retries_continue_and_never_again`).
- [x] Cualquier sync manual desde el fin de la sesión, aunque no encuentre nada, evita el aviso
      (`test_manual_sync_since_session_end_suppresses_notice_whatever_its_result`); una anterior al fin de la
      sesión o las ejecuciones del autosync no cuentan.
- [x] Ajuste «Avisar al profesorado cuando la auto-sincronización no encuentra grabación» (activado por defecto):
      desactivado no se envía nada y reactivarlo no avisa de sesiones pasadas.
- [ ] En preproducción: sesión con `autosynchours` = 4 sin grabar; comprobar que a fin + 10 h llega un único aviso
      y que, si el profesor sincroniza antes, no llega.
- [ ] Revisar el texto del email en español (`autosyncfailed_body`).
