# Desarrollos de la rama padre (upstream) — análisis para su posible incorporación

**Fecha del análisis:** 2026-11-03
**Nuestro fork:** FPVirtual/moodle-mod_googlemeet, v2.29.4 (`2026101800`), commit `9f8c7c0`
**Rama padre analizada:** hyukudan/moodle-mod_googlemeet (remote `upstream`), v2.30.1 (`2026101201`), commit `571bb2c` (2026-10-10)

> Nota: el remoto `upstream` configurado en el repo apunta a `hyukudan/moodle-mod_googlemeet`,
> que es el padre directo del fork y el repositorio activo. El repositorio original de
> Rone Santos (`ronefel/moodle-mod_googlemeet`) está parado desde 2024-07 y no aporta nada nuevo.

## Advertencias previas (importantes)

1. **Colisión de numeración de versiones.** El padre publicó sus propias 2.28.x / 2.29.x / 2.30.x
   con contenido **distinto** al de nuestras 2.29.x. Su `2.30.1` usa `version = 2026101201`, menor
   que la nuestra (`2026101800`). Si algún día se incorpora código del padre, hay que seguir
   bumpando nuestra versión por encima de la de producción (checklist de release) y no dar por
   hecho que "2.29.x del padre" == "2.29.x nuestra".
2. **Requisito de plataforma distinto.** Desde su 2.29.0 el padre exige **Moodle 5.0+ y PHP 8.2+**
   (`requires = 2025041400`, `supported = [500, 501]`); nuestro fork soporta Moodle 4.0+ / PHP 7.4+.
   Ninguna incorporación puede ser un merge directo: hay que portar feature a feature.
3. **Divergencia total de historial.** Solo se comparten 7 commits antiguos (hasta v0.2.0 de 2020);
   a partir de ahí ambos desarrollos son paralelos. El padre lleva ~330 commits que no están en
   nuestro fork y nosotros ~234 que no están en el padre.
4. El padre eliminó notas internas y rutas específicas de su instalación en 2.30.1, así que su
   README ya no refleja detalles de despliegue; el análisis se basa en su código, changelog y commits.

## Cómo se hizo la comparación

- `git fetch upstream` y lectura del historial `8cad48ff..upstream/master` (334 commits).
- Comparación de `db/install.xml` (tablas), `db/tasks.php` (tareas programadas) y del README/changelog del padre.
- Búsqueda en nuestro código de cada funcionalidad candidata (capabilities, tablas, endpoints REST, strings, tareas).

---

## Novedades del padre que NO tenemos

### A. Analítica y finalización de actividad (su track "analytics", 2.29.0)

1. **Registro de intentos de práctica** (`googlemeet_practice_attempts`, ANA-05). El padre guarda
   cada respuesta del alumno a las preguntas de práctica (formative, sin nota). Nosotros solo
   servimos las preguntas; no persistimos nada.
2. **Página de práctica a nivel de actividad**: repasar las preguntas falladas y practicar por tema.
3. **Informe de visualización/práctica para el profesorado con exportación CSV/XLSX** (ANA-04),
   protegido por la capability nueva `mod/googlemeet:viewreports`. Nosotros tenemos progreso de
   visualización por alumno pero sin informe agregado ni exportación.
4. **Reglas de finalización personalizadas** (ANA-01): "ver N grabaciones", "ver X % de las
   grabaciones", "responder N preguntas de práctica". Nosotros solo hacemos `set_module_viewed`.
5. **Evento `room_entered`** (ANA-02) al entrar en la sala en directo (log de participación en vivo).

**Valor:** alto para seguimiento pedagógico. **Portabilidad:** media-alta (tablas nuevas + API de
finalización de Moodle, disponible desde 4.0; el informe usa reportbuilder o consultas propias).

### B. Asistencia real vía Google Meet REST API (ANA-03, 2.30.0)

6. **Asistencia opt-in** leída de la API de Google Meet (scope `meetings.space.readonly`), con tablas
   `googlemeet_attendance` y `googlemeet_attendance_sync`, tarea programada `fetch_attendance`
   (cada 30 min) e informe por sesión con exportación CSV/XLSX. Limitaciones reconocidas: requiere
   re-vincular la cuenta con el scope extra, no funciona con Gmail de consumidor, Google conserva
   los registros ~30 días y el emparejamiento de nombres con usuarios Moodle es heurístico.

**Valor:** alto si se necesita acreditar asistencia. **Portabilidad:** media (nueva integración REST,
cuidado con el tratamiento de datos personales → privacy provider y backup).

### C. Gobernanza de la IA (IA-03/04, F-8, 2.30.0)

7. **Revisión docente previa** (`requireaireview`, por defecto activado): el contenido generado por
   Gemini no se muestra a los estudiantes hasta que el profesor lo revisa; los análisis existentes
   se marcan como revisados en la actualización. Nosotros solo tenemos la nota "revisado por el
   profesorado" en las preguntas publicadas, sin puerta de visibilidad.
8. **Gestión de análisis atascados**: se muestran al profesorado en el panel y el cron los marca
   como fallidos tras un tiempo.
9. **Umbral de seguridad de Gemini configurable** (`aisafetythreshold`, por defecto
   `BLOCK_ONLY_HIGH`) y mensaje de error claro cuando Gemini bloquea por seguridad (IA-03).
10. **Contexto docente para los prompts** (`aicontext`, 2.30.1): texto libre de configuración
    (área, audiencia, oposición/examen) que se añade a todos los prompts de Gemini; sus prompts ya
    no llevan ejemplos específicos de dominio.

**Valor:** alto (control de calidad y de exposición de contenido IA). **Portabilidad:** alta para
7–9 (columnas/estados en `googlemeet_ai_analysis` + checks en la vista), trivial para 10.

### D. Notificaciones (NOT-02/03/04/05, QA-03, 2.30.0)

11. **Recordatorios tolerantes a huecos de cron** (recalculan lo pendiente en vez de perderse),
    **recordatorio anticipado opcional** y **push a la app de Moodle**; dos recordatorios configurables.
12. **"Añadir a mi calendario"** en el bloque de clase en directo: fichero `.ics` + plantilla de
    Google Calendar.
13. **Aviso de nueva grabación enriquecido** con el contenido de la lección y **alerta al profesorado**
    cuando la sincronización automática se rinde (una grabación no aparece tras reintentos).
14. Recordatorios **solo a estudiantes activos** (2.27.1) — nosotros probablemente ya lo hacemos
    filtrando por inscripción; verificar.

**Valor:** medio-alto (menos quejas de "no me avisó"). **Portabilidad:** alta, salvo el push a app.

### E. Sincronización con Google Calendar (DAT-04, 2.30.0)

15. **El evento de Google Calendar se mantiene al día**: los cambios de nombre/fechas/recurrencia se
    propagan al evento de Google en segundo plano (tarea adhoc) y el evento se **borra de Google**
    al eliminar la actividad. Hoy nosotros solo creamos el evento (`insertevent` / `patch` para la
    conferencia en `classes/rest.php:39-57`); editar la actividad deja el evento de Google obsoleto.

**Valor:** medio-alto (coherencia de calendario para el alumnado). **Portabilidad:** media (nuevas
llamadas REST `update`/`delete` + tarea adhoc).

### F. Gestión de datos (2.30.0, DAT-01/05/06, OPS-03)

16. **Retención de papelera** (`trashretentiondays`) + tarea diaria `purge_trash` que purga las
    grabaciones tiradas a la papelera pasado el plazo. Nosotros tenemos soft-delete y purga manual
    de filas ya en papelera, pero sin retención automática.
17. **`cli/cleanup_orphans.php`** (dry-run por defecto) y borrado en cascada centralizado de
    grabaciones/actividades.
18. **Soporte de course reset** (reinicio de curso): funciones `*_reset_*` en `lib.php`.
19. **Backup del contenido IA (resumen, puntos clave, temas, capítulos) aunque el backup se haga sin
    datos de usuario**, y preguntas de práctica incluidas en backup/restore/copia de curso (2.28.0).
    Nosotros solo respaldamos `googlemeet_ai_analysis` ligada a `$userinfo`.
20. Columnas `durationseconds` numérica y `stalealerttime` (DAT-05/06).

**Valor:** medio (operativa y RGPD). **Portabilidad:** alta salvo el reset, que es tedioso pero rutinario.

### G. Rendimiento y operaciones (PERF-02/03, OPS-04, UX-07, 2.30.0)

21. **Sincronización manual de Drive en segundo plano con sondeo** (PERF-02): el botón Sync no
    bloquea la petición; el frontend hace polling del estado.
22. **Consultas agregadas** en la lista de grabaciones y el hub (PERF-03, menos N+1).
23. **Traza estructurada de autosync** (`googlemeet_sync_log`) y **página de estado de sincronización
    para administración** (OPS-04).
24. **Página de índice de actividades útil** (`index.php`, UX-07): próxima sesión y progreso por
    actividad. El nuestro es el listado por defecto.

**Valor:** medio-alto (21 y 22 notables en cursos con muchas grabaciones). **Portabilidad:** media;
23 encaja bien con nuestra tarea `process_autosync` existente.

### H. App de Moodle (UX-05, 2.30.0)

25. **Paridad en la app**: intro de la actividad, lista de clases paginada y vista de clase en la app.
    Nosotros tenemos soporte móvil (Ionic) pero menos completo.

### I. Calidad y plataforma

26. **CI con GitHub Actions** (moodle-plugin-ci: lint, PHPMD, codechecker, validate, PHPDoc,
    savepoints, mustache, grunt, PHPUnit, Behat) sobre PHP 8.2/8.4 y Moodle 5.0/5.1, y **tests Behat**.
    Nosotros no tenemos ni CI ni Behat.
27. **Checklist de puntos clave persistido por usuario** (preferencia de usuario, 2.29.0): el
    estado de cada punto se guarda en el servidor; el nuestro parece vivir solo en el navegador
    (hay que confirmarlo, ver `amd/src/ai_panel.js` y `classes/external.php`).
28. Mensaje amigable para enlaces a grabaciones borradas/ocultas (2.28.1).
29. Al restaurar/copiar una actividad, **ya no comparte el evento de Calendar del original** (2.28.0).

---

## Lo que el padre publicó pero nosotros YA tenemos (no duplicar)

- Soft-delete/papelera con restauración (aunque el padre añade la retención automática).
- Preguntas de práctica al banco de preguntas como borrador con flujo de revisión/publicación.
- Progreso de visualización por alumno (`googlemeet_recordings` + `googlemeet_recording_progress`).
- Búsqueda en resúmenes/transcripciones, notas de Gemini importadas, materiales adjuntos.
- Suscripción a avisos de nuevas grabaciones, alerta de recurrencias abandonadas.
- Análisis Gemini con resumen/puntos clave/temas/capítulos y fallback de modelo; extracción de subtítulos con yt-dlp.
- Soporte de app móvil, privacy provider, PHPUnit, tareas `notify_event` / `process_ai_analysis` / `process_autosync` / `check_stale_recurrence`.

## Lo que nosotros tenemos y el padre NO (divergencia a preservar)

- **Emparejamiento por huella de carpeta de Drive** como regla principal (commit `0ce72fa`).
- **Semántica de renombre docente** (`name` vs `drivename`, título personalizado gana a Drive, 2.29.4).
- Hotfixes de sincronización portados desde producción, endurecimiento del borrado masivo y
  checklist de release tras el incidente de 2026-10-16.
- Soporte Moodle 4.0+ (el padre abandonó 4.x).

## Recomendación

Prioridad sugerida si se decide portar (orden coste/beneficio):

1. **C (gobernanza IA)** y **F16 (retención de papelera)** — alto valor, bajo riesgo, encajan con lo existente.
2. **A4 (finalización personalizada)** y **D11–D13 (notificaciones)** — alto valor pedagógico.
3. **G21/G22 (sync en background, agregación de consultas)** y **E15 (Calendar al día)** — mejoras de operativa.
4. **A1–A3 (analítica de práctica + informe + exportación)** — el paquete más grande; valorar tras lo anterior.
5. **B (asistencia Meet)** — solo si hay necesidad real de acreditar asistencia.
6. **26 (CI/Behat)** — recomendable de forma independiente, adaptado a nuestra matriz (Moodle 4.x, PHP 7.4+).

Antes de portar nada: fijar el floor de versión de producción, bump de `version.php` y decidir si el
soporte Moodle 4.x se mantiene (condiciona la forma de implementar finalización e informes).

---

## Aplicabilidad al backlog de FPVirtual (actualización 2026-11-03)

Cotejo de los tres problemas abiertos de `es/tareas-backlog.md` contra los cambios del padre:

### 1. "Tiempo de proceso = 4 → no se sincronizan" (autosync)

Interpretado como "Horas tras finalizar la sesión para auto-sincronizar" = 4 (valor por defecto
de `autosynchours_default`, `settings.php:98`). **El padre NO corrige el fallo**: su tarea
`process_autosync` usa la misma SQL de eventos pendientes (`eventdate + duration +
autosynchours*3600 <= now`), verificada commit a commit. Sí añade **herramientas de diagnóstico**
que lo harían visible: OPS-04 (tabla `googlemeet_sync_log` + página de estado para admins),
QA-03 (alerta al profesorado cuando el autosync se rinde tras los reintentos) y PERF-02 (sync
manual en segundo plano con polling).

**Investigación en nuestro código (2026-11-03).** El recorrido completo
(`mod_form.php:169` → `googlemeet_add_instance`/`update_instance` → `process_autosync` →
`classify_outcome`) es estáticamente correcto: el formulario guarda `autosynchours` (default 4),
la SQL de eventos pendientes (`classes/task/process_autosync.php:102-121`) es correcta, los
defaults de `googlemeet_events` (`duration`/`autosynced`/`syncattempts`/`nextsyncattempt` = 0)
son coherentes y `googlemeet_merge_events()` preserva el estado entre ediciones. No hay un bug
que active solo con el valor 4. La causa más probable es de **ventana de reintento**:

- 1er intento: fin de sesión + 4 h (`autosynchours`). Si Google aún está procesando la grabación
  ("tiempo de proceso" de Drive), el sync encuentra 0 archivos → `classify_outcome` devuelve
  `retry` sin consumir éxito.
- 2º y 3er intento: +3 h cada uno (`syncretryinterval` = 10800 s, default). A los 3 intentos
  (`maxsyncattempts` = 3) el evento se cierra con «giving up» — ventana total **solo 4–10 h
  después de la sesión**.
- Si la grabación tarda más en publicarse en Drive (clases largas, procesamiento de Google), el
  autosync se ha rendido antes de que el archivo exista; la sincronización manual posterior
  funciona, lo que cuadra con el síntoma reportado. Con `autosynchours` mayor (p. ej. 24) el
  primer intento llega cuando Drive ya publicó y "funciona".

Comprobaciones en producción (sin tocar código):
1. `SELECT id, name, autosynchours FROM mdl_googlemeet WHERE autosynchours > 0;` — confirmar
   que las actividades afectadas tienen 4.
2. `SELECT ge.id, ge.eventdate, ge.duration, ge.syncattempts, ge.autosynced FROM
   mdl_googlemeet_events ge JOIN mdl_googlemeet gm ON gm.id = ge.googlemeetid WHERE
   gm.autosynchours > 0 ORDER BY ge.id DESC LIMIT 50;` — si `syncattempts = 3` y
   `autosynced != 0` poco después del fin de sesión, confirma el agotamiento de reintentos.
3. `SELECT COUNT(*) FROM mdl_googlemeet_events WHERE duration = 0;` — sesiones con inicio=fin
   (duración 0) adelantan el intento al inicio+4h en vez de fin+4h.
4. Revisar el mtrace del cron: «max attempts reached», «no creatoremail recorded» o «not
   logged-in to Google» delatan el cierre permanente/silencioso.
5. Mitigación inmediata sin despliegue: subir `maxsyncattempts` (p. ej. 6) y/o
   `syncretryinterval` (p. ej. 21600) en *Site administration → Plugins → Google Meet*, y/o
   pedir al profesorado `autosynchours` ≥ 12–24. A medio plazo: alerta QA-03 + traza OPS-04 del
   padre, y considerar no contar un intento cuando el sync no encuentra nada (`retry` ya hace
   eso, pero el cap de `maxsyncattempts` lo acota todo).

### 2. "El número máximo de eventos por página no parece funcionar"

**Sin correspondencia directa en el padre.** En nuestro código no hay descuadre de rangos
(formulario 1–10 y clamp 1–10 para próximos eventos; 1–20 para grabaciones) ni pérdida evidente
al guardar. El padre rehízo el listado completo (2.29.0 + PERF-03), pero sin conocer la causa
real, portarlo no garantiza la corrección. Se recomienda reproducir el problema antes de decidir.

### 3. Mensajes de "Recurrencia abandonada" repetidos

**El padre NO lo soluciona**: `googlemeet_get_stale_recurrences()` y
`googlemeet_send_stale_alert()` son funcionalmente idénticas (diff verificado); el cambio DAT-06
solo muda el estado de la alerta de `config_plugins` (`stalealert_<id>`) a la columna
`googlemeet.stalealerttime`, sin alterar la semántica de re-notificación. Causas probables en
nuestro lado: parpadeo de la detección (una actividad deja de ser stale → se borra el estado →
vuelve a stalarse → re-aviso), ventana `stalerecurrence_renotifydays` corta, o el aviso llega a
todos los admins a la vez.

### Conclusión

| Problema | ¿Lo arregla el padre? | ¿Algo del padre ayuda? |
|---|---|---|
| Autosync con 4h | No (misma lógica) | Sí: OPS-04 traza/estado, QA-03 alerta al profesorado, PERF-02 sync en background |
| Eventos por página | No | Solo de rebote (rehízo la lista; sin causa clara no garantiza nada) |
| Recurrencia abandonada | No (lógica idéntica) | No |

Los tres son candidatos a depurar en el fork. De la lista de novedades, los únicos con valor real
contra este backlog son **OPS-04** (visibilidad del sync) y, en menor medida, **PERF-02** y **QA-03**.
