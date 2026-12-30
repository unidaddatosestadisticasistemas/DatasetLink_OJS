# DatasetLink (Vínculo con datasets)

Plugin genérico para OJS 3.4+ que permite declarar el DOI o la URL del
dataset asociado a un artículo, mostrarlo en la página pública del artículo
y exponerlo por OAI-PMH como `dc:relation`, para que repositorios como
DSpace-CRIS puedan cosecharlo.

## Qué hace

- Agrega un campo de datasets en el paso "Detalles" del envío (autoría) y en
  Publicación > Metadatos (equipo editorial).
- Acepta varias líneas, una por identificador. Cada línea debe ser un DOI
  (`10.xxxx/...`) o una URL `http(s)://`; cualquier otro formato se rechaza
  al guardar.
- Además del formato, verifica que cada identificador resuelva de verdad:
  hace una petición HTTP (HEAD, en paralelo) a cada uno y rechaza el
  guardado si alguno no responde. Ante 403/429/503 (típicos de un bloqueo
  anti-bot o límite de tasa) reintenta una vez en serie antes de descartarlo.
- Muestra los identificadores en la página pública del artículo, bajo
  "Datos de investigación", convirtiendo los DOI en enlaces
  `https://doi.org/...`.
- Los expone en el feed OAI-PMH (`oai_dc`) como `dc:relation`, en dos formas:
  el enlace y el identificador semántico `info:eu-repo/semantics/dataset/...`.
- Es un plugin de sitio (`isSitePlugin`): se habilita una vez y queda
  disponible para todas las revistas de la instalación.

## Instalación

**Opción A — desde el panel de administración:**

1. Descargar el `.tar.gz` de la versión deseada (ver [Releases](../../releases)
   o las etiquetas `v1.1.0.0` / `v1.2.0.0` de este repositorio).
2. En OJS, ir a **Ajustes del sitio web > Plugins > Plugins genéricos**.
3. Usar **Subir un nuevo plugin** y seleccionar el `.tar.gz`.
4. Habilitar el plugin "Vínculo con datasets" en la misma pantalla.

**Opción B — manual (SSH):**

1. Copiar el contenido de este repositorio a
   `plugins/generic/datasetLink/` dentro de la instalación de OJS.
2. Entrar como administrador y habilitar el plugin en
   **Ajustes del sitio web > Plugins > Plugins genéricos**, o por línea de
   comandos con las herramientas de PKP (`tools/plugingallery...`) según la
   versión de OJS.
3. Limpiar la caché de plantillas/ajustes de OJS si el campo no aparece de
   inmediato (`cache/`, `cache/t_cache/`, `cache/t_compile/`).

Requiere la extensión `curl` de PHP para la verificación de identificadores;
si no está disponible, el plugin no bloquea el guardado (ver sección
"Qué hace").

## Versiones

### v1.2.0.0 — 2026-12-26
- Agrega la verificación de existencia real de cada identificador (petición
  HTTP, no solo validación de formato), con reintento ante bloqueos
  anti-bot (403/429/503).
- Corrige un bug del panel Publicación > Metadatos donde el campo no se
  agregaba al formulario en instalaciones donde `PKPMetadataForm::FORM_METADATA`
  se declara de forma distinta según la versión de la librería PKP.
- No afecta el comportamiento ya validado de la v1.1.0.0 (el campo, su
  formato y la vista pública/OAI-PMH se mantienen igual).

### v1.1.0.0 — 2026-12-24
- Primera versión: campo de datasets en el envío y en Metadatos, validación
  de formato (DOI o URL), vista en la página pública del artículo bajo
  "Datos de investigación", y exposición como `dc:relation` en el feed
  OAI-PMH (`oai_dc`).

## Licencia

Distribuido bajo GNU GPL v3 (ver cabecera de cada archivo fuente).
