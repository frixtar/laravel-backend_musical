# API v1 — Fase B2: catálogos, piezas y archivos

Base URL: `/api/v1` · Formato: JSON · Autenticación: token Bearer de Sanctum
(ver [Fase B1](v1-fase-b1-auth.md)).

Envía siempre `Accept: application/json`. Salvo la descarga de archivos, todas
las rutas requieren `Authorization: Bearer <token>` de una cuenta activa.

Códigos comunes: `401` sin token o token inválido · `403` sin permiso o cuenta
desactivada · `404` recurso inexistente (o UUID mal formado) · `422` validación
(`{"message": "...", "errors": {"campo": ["..."]}}`).

Los listados están paginados con el formato estándar de Laravel:

```json
{
  "data": [ ... ],
  "links": { "first": "...?page=1", "last": "...?page=3", "prev": null, "next": "...?page=2" },
  "meta": { "current_page": 1, "from": 1, "last_page": 3, "per_page": 50, "to": 50, "total": 120, "path": "...", "links": [ ... ] }
}
```

## Resumen de endpoints

| Método    | Ruta                                          | Permiso / regla                                   | Éxito |
|-----------|-----------------------------------------------|---------------------------------------------------|-------|
| GET       | `/genres`                                     | `piece:view`                                      | 200   |
| POST      | `/genres`                                     | `piece:create`                                    | 201   |
| GET       | `/composers`                                  | `piece:view`                                      | 200   |
| POST      | `/composers`                                  | `piece:create`                                    | 201   |
| GET       | `/instruments`                                | `piece:view`                                      | 200   |
| POST      | `/instruments`                                | `piece:create`                                    | 201   |
| GET       | `/tags`                                       | `piece:view`                                      | 200   |
| POST      | `/tags`                                       | `piece:create`                                    | 201   |
| GET       | `/pieces`                                     | `piece:view` (solo piezas visibles)               | 200   |
| POST      | `/pieces`                                     | `piece:create`                                    | 201   |
| GET       | `/pieces/{uuid}`                              | política `view`                                   | 200   |
| PUT/PATCH | `/pieces/{uuid}`                              | política `update`                                 | 200   |
| DELETE    | `/pieces/{uuid}`                              | política `delete`                                 | 204   |
| POST      | `/pieces/{uuid}/files`                        | política `update` (multipart)                     | 201   |
| GET       | `/pieces/{uuid}/files/{id}/download`          | pública o token (ver abajo) · 60/min              | 200   |
| GET       | `/files/{id}/stream?expires=…&signature=…`    | URL firmada (la genera `download`) · 60/min       | 200   |

## Reglas de autorización de piezas

| Acción                    | Quién                                                                                          |
|---------------------------|------------------------------------------------------------------------------------------------|
| Ver una pieza             | `piece:view` y: pieza `published`, **o** es el autor, **o** tiene `piece:update-any`/`piece:approve` |
| Editar                    | `piece:update-any`, **o** `piece:update-own` + autor + estado `draft`/`pending_review`         |
| Eliminar (borrado lógico) | `piece:delete-any`, **o** `piece:delete-own` + autor + estado `draft`/`pending_review`         |
| Subir archivos            | igual que editar                                                                               |
| Elegir cualquier estado   | `piece:approve`                                                                                |

**Estado al crear/editar:** sin `piece:approve` solo se aceptan `draft` y
`pending_review`; cualquier otro valor (`published`, `archived`) se guarda como
`pending_review`, sin error. Si no se envía `status`, al crear es `draft` y al
editar se conserva. Con `piece:approve`, pasar a `published` registra al usuario
en `approved_by`; volver a `draft`/`pending_review` lo deja en `null`.

Cada pieza trae un bloque `abilities` con lo que el usuario actual puede hacer;
úsalo para mostrar u ocultar botones (la autorización real sigue en el backend).

---

## Catálogos

Parámetros de los `GET`: `search` (opcional, máx. 100; coincidencia parcial sin
distinguir mayúsculas; `%` y `_` se buscan literalmente) y `per_page` (1–100,
por defecto 50). Ordenados alfabéticamente.

### Géneros — `GET /genres`, `POST /genres`

```json
// POST /genres
{ "name": "Cuarteto de cuerda", "parent_id": 3 }
```

`slug` se genera desde `name` y debe ser único (si choca, error `422` en `slug`).
`parent_id` es opcional.

```json
// 201
{
  "data": {
    "id": 7, "name": "Cuarteto de cuerda", "slug": "cuarteto-de-cuerda", "parent_id": 3,
    "parent": { "id": 3, "name": "Música de cámara", "slug": "musica-de-camara", "parent_id": null }
  }
}
```

### Compositores — `GET /composers`, `POST /composers`

```json
// POST /composers
{
  "full_name": "Clara Schumann",
  "birth_year": 1819, "death_year": 1896,
  "nationality": "Alemana", "era": "Romanticismo",
  "bio": "Pianista y compositora…"
}
```

Solo `full_name` es obligatorio. Años entre 500 y el actual; `death_year ≥ birth_year`.

```json
// 201
{ "data": { "id": 12, "full_name": "Clara Schumann", "birth_year": 1819, "death_year": 1896,
            "nationality": "Alemana", "era": "Romanticismo", "bio": "Pianista y compositora…" } }
```

### Instrumentos — `GET /instruments`, `POST /instruments`

```json
// POST /instruments  →  201 { "data": { "id": 4, "name": "Violonchelo", "family": "Cuerda frotada" } }
{ "name": "Violonchelo", "family": "Cuerda frotada" }
```

`name` es único.

### Etiquetas — `GET /tags`, `POST /tags`

```json
// POST /tags  →  201 { "data": { "id": 9, "name": "Barroco", "slug": "barroco" } }
{ "name": "Barroco" }
```

`slug` se genera desde `name` y debe ser único.

---

## Piezas

### GET /pieces

> **Reemplazado en la [Fase B3](v1-fase-b3-buscador.md)** (parámetro `q`, filtros
> facetados y listado limitado a piezas publicadas sin `piece:approve`).

Filtros opcionales: `search` (título, parcial), `status`
(`draft|pending_review|published|archived`), `genre_id`, `composer_id`,
`instrument_id`, `tag_id`, `per_page` (1–100, por defecto 20). Orden: más
recientes primero. Solo devuelve piezas que el usuario puede ver.

Cada elemento incluye `genre`, `composers`, `instruments`, `tags`, `created_by`
y `files_count` (los archivos solo vienen en el detalle).

### POST /pieces

```json
{
  "title": "Sonata para violín y piano",
  "subtitle": "En re menor",
  "catalog_number": "H-U 12",
  "composition_year": 1823,
  "musical_key": "D minor",
  "duration_seconds": 1260,
  "difficulty_level": "advanced",
  "status": "pending_review",
  "genre_id": 7,
  "metadata": { "edition": "Urtext", "movements": 3 },
  "composers": [
    { "id": 12 },
    { "id": 12, "contribution_role": "lyricist" },
    { "id": 15, "contribution_role": "arranger" }
  ],
  "instruments": [
    { "id": 2, "quantity": 1, "is_solo": true },
    { "id": 5 }
  ],
  "tags": [9, 11]
}
```

| Campo                           | Regla                                                                 |
|---------------------------------|-----------------------------------------------------------------------|
| `title`                         | obligatorio, máx. 255                                                 |
| `subtitle`                      | opcional, máx. 255                                                    |
| `catalog_number`                | opcional, máx. 100                                                    |
| `composition_year`              | opcional, entero 1–año actual                                         |
| `musical_key`                   | opcional, máx. 50                                                     |
| `duration_seconds`              | opcional, entero ≥ 1                                                  |
| `difficulty_level`              | opcional, máx. 30                                                     |
| `status`                        | opcional, ver reglas de estado                                        |
| `genre_id`                      | opcional, género existente                                            |
| `metadata`                      | opcional, **objeto** JSON (no lista); en multipart puede ir como texto JSON |
| `composers[].id`                | compositor existente                                                  |
| `composers[].contribution_role` | opcional, máx. 50, por defecto `composer`; el mismo compositor puede repetirse con roles distintos, no con el mismo |
| `instruments[].id`              | instrumento existente, sin repetir                                    |
| `instruments[].quantity`        | opcional, 1–32767, por defecto 1                                      |
| `instruments[].is_solo`         | opcional, booleano, por defecto `false`                               |
| `tags[]`                        | ids de etiquetas existentes, sin repetir                              |

Respuesta `201` (también la de `GET /pieces/{uuid}` y `PATCH`):

```json
{
  "data": {
    "id": "0193f5a2-8c1e-7b3a-9f4d-2e6b8c0a1d55",
    "title": "Sonata para violín y piano",
    "subtitle": "En re menor",
    "catalog_number": "H-U 12",
    "composition_year": 1823,
    "musical_key": "D minor",
    "duration_seconds": 1260,
    "difficulty_level": "advanced",
    "status": "pending_review",
    "metadata": { "edition": "Urtext", "movements": 3 },
    "genre": { "id": 7, "name": "Cuarteto de cuerda", "slug": "cuarteto-de-cuerda", "parent_id": 3,
               "parent": { "id": 3, "name": "Música de cámara", "slug": "musica-de-camara", "parent_id": null } },
    "composers": [
      { "id": 12, "full_name": "Clara Schumann", "birth_year": 1819, "death_year": 1896,
        "nationality": "Alemana", "era": "Romanticismo", "bio": null, "contribution_role": "composer" },
      { "id": 12, "full_name": "Clara Schumann", "birth_year": 1819, "death_year": 1896,
        "nationality": "Alemana", "era": "Romanticismo", "bio": null, "contribution_role": "lyricist" }
    ],
    "instruments": [
      { "id": 2, "name": "Violín", "family": "Cuerda frotada", "quantity": 1, "is_solo": true },
      { "id": 5, "name": "Piano", "family": "Teclado", "quantity": 1, "is_solo": false }
    ],
    "tags": [ { "id": 9, "name": "Romántico", "slug": "romantico" } ],
    "files": [
      { "id": 31, "file_type": "score", "label": "Partitura general", "mime_type": "application/pdf",
        "file_size_bytes": 482133, "is_public": true, "created_at": "2026-12-26T10:15:00+00:00",
        "download_url": "https://api.example.com/api/v1/pieces/0193f5a2-…/files/31/download" }
    ],
    "created_by": { "id": 4, "name": "Ana Pérez" },
    "approved_by": null,
    "created_at": "2026-12-26T10:12:00+00:00",
    "updated_at": "2026-12-26T10:12:00+00:00",
    "abilities": { "update": true, "delete": true, "upload_files": true, "approve": false }
  }
}
```

- `id` es el **UUID** de la pieza; úsalo en todas las rutas.
- `metadata` es siempre un objeto (`{}` si está vacío).
- En el listado no viene `files` ni `approved_by`, pero sí `files_count`.

### PUT/PATCH /pieces/{uuid}

Mismos campos que `POST`, todos opcionales. Las listas `composers`,
`instruments` y `tags` **solo se modifican si se envían**: enviarlas reemplaza
la lista completa y `[]` la vacía. Respuesta `200` con la pieza.

### DELETE /pieces/{uuid}

Borrado lógico (`deleted_at`). Respuesta `204` sin cuerpo. La pieza deja de
aparecer en listados y su UUID devuelve `404`.

---

## Archivos de piezas

### POST /pieces/{uuid}/files — `multipart/form-data`

| Campo       | Regla                                                                    |
|-------------|--------------------------------------------------------------------------|
| `file`      | obligatorio; máx. 50 MB (configurable); extensión y contenido según `file_type` |
| `file_type` | `score`, `part`, `musicxml`, `midi`, `audio`, `image`, `other`           |
| `label`     | obligatorio, máx. 150                                                    |
| `is_public` | opcional, booleano (`1`/`0`), por defecto `true`                         |

| `file_type`     | Extensiones              |
|-----------------|--------------------------|
| `score`, `part` | pdf                      |
| `musicxml`      | musicxml, mxl, xml       |
| `midi`          | mid, midi                |
| `audio`         | mp3, wav, ogg, flac, m4a |
| `image`         | png, jpg, jpeg, webp     |
| `other`         | pdf, txt                 |

El tipo MIME se detecta en el servidor a partir del contenido; un archivo cuyo
contenido no coincide con su extensión se rechaza con `422`. El nombre original
no se conserva en el almacenamiento.

```json
// 201
{
  "data": {
    "id": 31, "file_type": "score", "label": "Partitura general",
    "mime_type": "application/pdf", "file_size_bytes": 482133, "is_public": true,
    "created_at": "2026-12-26T10:15:00+00:00",
    "download_url": "https://api.example.com/api/v1/pieces/0193f5a2-…/files/31/download"
  }
}
```

### GET /pieces/{uuid}/files/{id}/download

No exige token si el archivo es `is_public` **y** la pieza está `published`. En
cualquier otro caso hace falta un Bearer válido de una cuenta activa que pueda
ver la pieza (`401` sin token, `403` sin permiso). Si el archivo no pertenece a
esa pieza: `404`.

```json
// 200
{ "data": { "url": "https://…", "expires_at": "2026-12-26T10:25:00+00:00" } }
```

`url` caduca (10 minutos por defecto):

- Disco S3/R2: URL temporal firmada del proveedor; descarga directa del bucket.
- Disco local: `/api/v1/files/{id}/stream?expires=…&signature=…`, que entrega
  el archivo como adjunto. No requiere token; una firma alterada o caducada
  responde `403`.

El frontend debe pedir `download` en el momento de descargar (no guardar `url`)
y abrirla o asignarla a un `<a href>`.

## Configuración (`.env`)

| Variable              | Por defecto | Uso                                                    |
|-----------------------|-------------|--------------------------------------------------------|
| `PIECE_FILES_DISK`    | `local`     | Disco de `config/filesystems.php`: `local`, `s3`, `r2` |
| `PIECE_FILES_MAX_KB`  | `51200`     | Tamaño máximo por archivo                              |
| `PIECE_FILES_URL_TTL` | `10`        | Minutos de validez de las URLs de descarga             |
| `R2_*` / `AWS_*`      | —           | Credenciales del bucket                                |

Los discos `s3` y `r2` usan el paquete `league/flysystem-aws-s3-v3` (instalado).
