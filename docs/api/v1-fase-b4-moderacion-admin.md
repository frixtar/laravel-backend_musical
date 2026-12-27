# API v1 — Fase B4: moderación, administración y caché

Base URL: `/api/v1` · Bearer de Sanctum de una cuenta activa. Ver también
[B1](v1-fase-b1-auth.md), [B2](v1-fase-b2-catalogo-piezas.md) y
[B3](v1-fase-b3-buscador.md). Alta de usuarios: [Fase B5](v1-fase-b5-alta-usuarios.md).

Códigos comunes: `401` sin token · `403` sin permiso o cuenta desactivada ·
`404` recurso inexistente · `409` transición editorial no válida · `422` validación.

## Resumen de endpoints

| Método | Ruta                                   | Permiso         | Éxito |
|--------|----------------------------------------|-----------------|-------|
| PATCH  | `/pieces/{uuid}/approve`               | `piece:approve` | 200   |
| PATCH  | `/pieces/{uuid}/archive`               | `piece:approve` | 200   |
| GET    | `/admin/users`                         | `user:manage`   | 200   |
| PATCH  | `/admin/users/{id}/status`             | `user:manage`   | 200   |
| PUT    | `/admin/users/{id}/roles`              | `user:manage`   | 200   |

`piece:approve` lo tienen `librarian` y `admin`; `user:manage`, solo `admin`.

---

## Flujo editorial

```
colaborador crea ──► draft ──(edita, status=pending_review)──► pending_review
                                                                   │
                         bibliotecario: PATCH /approve ◄───────────┘
                                   │
                                   ▼
                              published ──PATCH /archive──► archived
                                   ▲                            │
                                   └──────PATCH /approve────────┘
```

- Un colaborador crea piezas en `draft` (por defecto) o `pending_review`; si
  pide `published` o `archived`, se guarda como `pending_review`.
- Solo `piece:approve` puede aprobar o archivar; un colaborador recibe `403`
  aunque sea el autor.

### PATCH /pieces/{uuid}/approve

Sin cuerpo. Publica la pieza (desde `draft`, `pending_review` o `archived`) y
guarda al usuario en `approved_by`. Respuesta `200` con la pieza completa
(misma forma que `GET /pieces/{uuid}`):

```json
{
  "data": {
    "id": "0193f5a2-8c1e-7b3a-9f4d-2e6b8c0a1d55",
    "title": "Canción de la montaña",
    "status": "published",
    "approved_by": { "id": 7, "name": "Bibliotecaria" },
    "created_by": { "id": 4, "name": "Ana Pérez" },
    "abilities": { "update": true, "delete": true, "upload_files": true, "approve": true },
    "...": "resto de campos de la pieza"
  }
}
```

Si ya está publicada: `409`.

```json
{ "message": "La pieza ya está en estado published; no se puede pasar a published.", "current_status": "published" }
```

### PATCH /pieces/{uuid}/archive

Sin cuerpo. Pasa la pieza a `archived` (deja de aparecer para lectores y
colaboradores) y guarda en `approved_by` a quien la archivó. `409` si ya está
archivada. Respuesta igual que `approve`.

---

## Administración de usuarios

### GET /admin/users

Filtros: `search` (nombre o email, parcial, sin distinguir mayúsculas),
`role` (`reader|collaborator|librarian|admin`), `is_active` (`1`/`0`),
`per_page` (1–100, por defecto 20), `page`. Orden por `id`.

```json
{
  "data": [
    {
      "id": 4,
      "name": "Ana Pérez",
      "email": "ana@example.com",
      "is_active": true,
      "email_verified_at": null,
      "roles": ["collaborator"],
      "permissions": ["piece:create", "piece:delete-own", "piece:update-own", "piece:view"],
      "created_at": "2026-12-26T10:00:00+00:00"
    }
  ],
  "links": { "...": "..." },
  "meta": { "current_page": 1, "per_page": 20, "total": 1, "...": "..." }
}
```

### PATCH /admin/users/{id}/status

```json
{ "is_active": false }
```

Respuesta `200` con el usuario (forma de arriba). Al **desactivar**, se revocan
todos sus tokens: su sesión se cierra de inmediato y no puede volver a iniciar
sesión hasta que se reactive. Errores `422` en `is_active`:

- desactivarse a uno mismo;
- desactivar al último administrador activo.

### PUT /admin/users/{id}/roles

```json
{ "roles": ["librarian"] }
```

Reemplaza todos los roles (mínimo uno, sin repetir). Respuesta `200` con el
usuario y sus permisos ya recalculados. Errores `422` en `roles`:

- rol desconocido o repetido;
- quitarse a uno mismo el rol `admin`;
- quitar el rol `admin` al último administrador activo (los inactivos no cuentan).

---

## Caché de catálogos

`GET /genres`, `GET /instruments` y `GET /tags` se sirven desde caché
(`CACHE_STORE`: `database` por defecto, compatible con `redis`). Cada
combinación de `search`, `per_page` y `page` se guarda por separado.

- Crear, modificar o eliminar un género, instrumento o etiqueta invalida al
  instante todos los listados de ese catálogo, así que el frontend ve el alta
  en la siguiente petición.
- `CATALOG_CACHE_TTL` (por defecto 600 s) limita la vida de cada entrada.
- Los cambios hechos por SQL directo (fuera de la API) no invalidan la caché:
  tras una importación, ejecutar `php artisan cache:clear`.
- `GET /composers` no se cachea.

Para el frontend no cambia nada: mismas rutas, parámetros y respuestas.
