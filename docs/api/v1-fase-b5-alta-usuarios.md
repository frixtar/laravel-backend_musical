# API v1 — Fase B5: alta de usuarios desde la administración

Base URL: `/api/v1` · Bearer de Sanctum de una cuenta activa con `user:manage`.
Completa la administración de usuarios de [B4](v1-fase-b4-moderacion-admin.md).
El registro público ([B1](v1-fase-b1-auth.md)) sigue disponible.

| Método | Ruta           | Permiso       | Éxito |
|--------|----------------|---------------|-------|
| POST   | `/admin/users` | `user:manage` | 201   |

## POST /admin/users

Crea una cuenta con la contraseña inicial que elige el administrador. No emite
token ni inicia sesión: el administrador comunica la contraseña al usuario.

```json
{
  "name": "Laura Gómez",
  "email": "laura.gomez@example.com",
  "password": "inicial123",
  "password_confirmation": "inicial123",
  "roles": ["librarian"],
  "is_active": true
}
```

| Campo       | Reglas                                                                                          |
|-------------|-------------------------------------------------------------------------------------------------|
| `name`      | obligatorio · texto · máx. 255 (se recortan espacios)                                           |
| `email`     | obligatorio · email RFC · máx. 255 · único (se guarda en minúsculas y sin espacios)             |
| `password`  | obligatorio · mín. 8 · letras y números · requiere `password_confirmation` igual                |
| `roles`     | opcional · 1–4 roles distintos de `reader`, `collaborator`, `librarian`, `admin` · por defecto `["reader"]` |
| `is_active` | opcional · booleano · por defecto `true`                                                        |

Respuesta `201` con el usuario (misma forma que en `GET /admin/users`); nunca
incluye la contraseña ni un token:

```json
{
  "data": {
    "id": 12,
    "name": "Laura Gómez",
    "email": "laura.gomez@example.com",
    "is_active": true,
    "email_verified_at": null,
    "roles": ["librarian"],
    "permissions": ["piece:view", "piece:create", "piece:update-any", "piece:approve", "piece:delete-any"],
    "created_at": "2026-12-27T10:00:00+00:00"
  }
}
```

Errores: `401` sin token · `403` sin `user:manage` o cuenta desactivada ·
`422` validación, con los mensajes por campo:

```json
{
  "message": "The email has already been taken.",
  "errors": { "email": ["The email has already been taken."] }
}
```
