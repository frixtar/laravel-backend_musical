# API v1 — Fase B1: autenticación y RBAC

Base URL: `/api/v1` · Formato: JSON · Autenticación: token Bearer de Sanctum.

Envía siempre `Accept: application/json`. Las rutas protegidas requieren
`Authorization: Bearer <token>`.

## Roles y permisos

| Rol            | Permisos                                                                                                     |
|----------------|--------------------------------------------------------------------------------------------------------------|
| `reader`       | `piece:view`                                                                                                 |
| `collaborator` | `piece:view`, `piece:create`, `piece:update-own`, `piece:delete-own`                                         |
| `librarian`    | los de collaborator + `piece:update-any`, `piece:approve`, `piece:delete-any`                                |
| `admin`        | todos, incluido `user:manage`                                                                                |

Todo usuario nuevo se registra como `reader`. El frontend debe usar el arreglo
`permissions` (no `roles`) para mostrar u ocultar acciones; la autorización real
la hace siempre el backend.

## Endpoints

| Método | Ruta                    | Auth   | Límite         | Éxito |
|--------|-------------------------|--------|----------------|-------|
| POST   | `/api/v1/auth/register` | —      | 5/min por email+IP | 201 |
| POST   | `/api/v1/auth/login`    | —      | 5/min por email+IP | 200 |
| POST   | `/api/v1/auth/logout`   | Bearer | —              | 204   |
| GET    | `/api/v1/auth/me`       | Bearer | —              | 200   |

### POST /auth/register

```json
{
  "name": "Ana Pérez",
  "email": "ana@example.com",
  "password": "secreta123",
  "password_confirmation": "secreta123",
  "device_name": "angular-web"
}
```

- `name`: obligatorio, máx. 255.
- `email`: obligatorio, email válido, único; se guarda en minúsculas.
- `password`: obligatorio, mín. 8 caracteres con letras y números; requiere `password_confirmation`.
- `device_name`: opcional (máx. 100), nombre del token; por defecto `api`.

### POST /auth/login

```json
{ "email": "ana@example.com", "password": "secreta123", "device_name": "angular-web" }
```

Credenciales incorrectas o cuenta desactivada → `422` con error en `email`.

### Respuesta de register (201) y login (200)

```json
{
  "data": {
    "id": 12,
    "name": "Ana Pérez",
    "email": "ana@example.com",
    "is_active": true,
    "email_verified_at": null,
    "roles": ["reader"],
    "permissions": ["piece:view"],
    "created_at": "2026-12-26T18:30:00+00:00"
  },
  "meta": {
    "token": "3|Xk9a…",
    "token_type": "Bearer",
    "expires_at": "2027-01-02T18:30:00+00:00"
  }
}
```

El token solo se entrega aquí: guárdalo y envíalo en `Authorization`.

**Caducidad:** el token vale 7 días por defecto (`SANCTUM_EXPIRATION`, en
minutos); `meta.expires_at` indica cuándo vence. Después la API responde `401` y
hay que volver a iniciar sesión. Si se configura sin caducidad, `expires_at` es `null`.

### GET /auth/me (200)

Misma forma que `data` arriba, sin `meta`:

```json
{
  "data": {
    "id": 12,
    "name": "Ana Pérez",
    "email": "ana@example.com",
    "is_active": true,
    "email_verified_at": null,
    "roles": ["collaborator"],
    "permissions": ["piece:create", "piece:delete-own", "piece:update-own", "piece:view"],
    "created_at": "2026-12-26T18:30:00+00:00"
  }
}
```

### POST /auth/logout (204)

Sin cuerpo. Revoca solo el token usado en la petición; las otras sesiones del
usuario siguen activas.

## Errores

| Código | Cuándo                                         | Cuerpo |
|--------|------------------------------------------------|--------|
| 401    | Sin token, token inválido, revocado o caducado  | `{ "message": "Unauthenticated." }` |
| 403    | Cuenta desactivada con token aún válido         | `{ "message": "Esta cuenta está desactivada." }` |
| 422    | Validación o credenciales                       | `{ "message": "...", "errors": { "email": ["..."] } }` |
| 429    | Más de 5 intentos por minuto en login/registro  | `{ "message": "Too Many Attempts." }` |
| 429    | Más de 120 peticiones por minuto a la API (por usuario, o por IP sin token) | `{ "message": "Too Many Attempts." }` |

Todas las respuestas de la API incluyen `X-RateLimit-Limit` y
`X-RateLimit-Remaining`; un `429` trae además `Retry-After` (segundos).
