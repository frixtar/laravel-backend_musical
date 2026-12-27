# API v1 — Fase B3: buscador de piezas

Base URL: `/api/v1` · Autenticación: Bearer de Sanctum, cuenta activa, permiso
`piece:view`. Reemplaza la sección `GET /pieces` de la
[Fase B2](v1-fase-b2-catalogo-piezas.md); el resto de B2 no cambia. Moderación,
administración y caché: [Fase B4](v1-fase-b4-moderacion-admin.md).

## GET /pieces

| Parámetro          | Tipo / regla                                             | Efecto                                                    |
|--------------------|----------------------------------------------------------|-----------------------------------------------------------|
| `q`                | texto, máx. 200                                          | Búsqueda de texto (ver abajo)                             |
| `genre_id`         | entero                                                   | Género exacto                                             |
| `composer_id`      | entero                                                   | Piezas con ese compositor (cualquier rol)                 |
| `instrument_id`    | entero                                                   | Piezas con ese instrumento                                |
| `tag_id`           | entero                                                   | Piezas con esa etiqueta                                   |
| `difficulty_level` | texto, máx. 30                                           | Coincidencia exacta                                       |
| `musical_key`      | texto, máx. 50                                           | Coincidencia exacta (p. ej. `C minor`)                    |
| `year_from`        | entero                                                   | `composition_year ≥ year_from`                            |
| `year_to`          | entero, `≥ year_from` si ambos se envían                 | `composition_year ≤ year_to`                              |
| `file_type`        | `score`, `part`, `musicxml`, `midi`, `audio`, `image`, `other` | Piezas con al menos un archivo de ese tipo          |
| `status`           | `draft`, `pending_review`, `published`, `archived`       | Solo con `piece:approve` (ver abajo)                      |
| `per_page`         | 1–100, por defecto 20                                    | Tamaño de página                                          |
| `page`             | entero                                                   | Página                                                    |

Todos los filtros se combinan entre sí (Y lógico). `search` (B2) sigue
funcionando como alias de `q`, pero está obsoleto.

**Estado:** sin `piece:approve` (lectores y colaboradores) el listado devuelve
**solo piezas `published`** y `status` se ignora. Con `piece:approve`
(bibliotecarios y administradores) se ven todos los estados y `status` filtra.
Un colaborador sigue pudiendo abrir sus borradores con `GET /pieces/{uuid}`,
pero ya no los ve en el listado.

### Cómo funciona `q`

- Busca en título y número de catálogo (relevancia alta), subtítulo y
  compositores (media), y etiquetas e instrumentos (baja).
- No distingue tildes ni mayúsculas: `cancion` encuentra «Canción».
- Usa la raíz de las palabras en español: `sonatas` encuentra «Sonata».
- Tolera errores de escritura en el **título** por similitud de trigramas:
  `Nocturnno` encuentra «Nocturno».
- Con `q`, los resultados se ordenan por relevancia; sin `q`, por más recientes.

### Ejemplos

```
GET /api/v1/pieces?q=bach%20fuga&instrument_id=7&year_from=1700&year_to=1750
GET /api/v1/pieces?composer_id=12&file_type=score&difficulty_level=advanced
GET /api/v1/pieces?status=pending_review          (solo con piece:approve)
```

### Respuesta 200

Paginación estándar de Laravel. Cada elemento tiene la forma de pieza de B2
(sin `files` ni `approved_by`, con `files_count`):

```json
{
  "data": [
    {
      "id": "0193f5a2-8c1e-7b3a-9f4d-2e6b8c0a1d55",
      "title": "Fuga en sol menor",
      "subtitle": null,
      "catalog_number": "BWV 578",
      "composition_year": 1707,
      "musical_key": "G minor",
      "duration_seconds": 240,
      "difficulty_level": "advanced",
      "status": "published",
      "metadata": {},
      "genre": { "id": 7, "name": "Fuga", "slug": "fuga", "parent_id": null },
      "composers": [
        { "id": 12, "full_name": "Johann Sebastian Bach", "birth_year": 1685, "death_year": 1750,
          "nationality": "Alemana", "era": "Barroco", "bio": null, "contribution_role": "composer" }
      ],
      "instruments": [ { "id": 7, "name": "Órgano", "family": "Teclado", "quantity": 1, "is_solo": true } ],
      "tags": [ { "id": 3, "name": "Barroco", "slug": "barroco" } ],
      "files_count": 2,
      "created_by": { "id": 4, "name": "Ana Pérez" },
      "created_at": "2026-12-26T10:12:00+00:00",
      "updated_at": "2026-12-26T10:12:00+00:00",
      "abilities": { "update": true, "delete": true, "upload_files": true, "approve": true }
    }
  ],
  "links": { "first": "…?q=bach%20fuga&page=1", "last": "…&page=1", "prev": null, "next": null },
  "meta": { "current_page": 1, "from": 1, "last_page": 1, "per_page": 20, "to": 1, "total": 1, "path": "…", "links": [ … ] }
}
```

Los enlaces de paginación conservan los filtros enviados.

### Errores

- `422`: parámetro inválido, p. ej. `year_to < year_from`, `file_type` o
  `status` desconocidos, `per_page > 100`.
- `401` / `403`: como en el resto de la API.

## Operación (backend)

- El índice (`pieces.search_vector`) se actualiza al crear o editar una pieza.
- `php artisan pieces:reindex [--chunk=500]` lo reconstruye para todas las
  piezas. Hay que ejecutarlo después de importar datos por SQL, de cambiar
  `PIECE_SEARCH_CONFIG` o de renombrar compositores, etiquetas o instrumentos
  (hoy la API no permite renombrarlos).
- Configuración: `PIECE_SEARCH_CONFIG` (por defecto `spanish`) y
  `PIECE_SEARCH_TRIGRAM_THRESHOLD` (por defecto `0.25`).
