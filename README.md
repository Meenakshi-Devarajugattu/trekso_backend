# Employee Bus Management System — Backend API

Laravel REST API for the Employee Bus Management System with Laravel Sanctum token authentication and role-based access control.

## Tech Stack

- PHP 8.4 and Laravel 13
- Laravel Sanctum token authentication
- MySQL
- PHPUnit, Postman and Newman

## Local Setup

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
```

Configure the database connection in `.env`, then run:

```powershell
php artisan migrate
php artisan db:seed
php artisan serve --host=127.0.0.1 --port=8000
```

> `.env` is listed in `.gitignore` and must never be committed. Keep real credentials, API keys and production passwords out of the repository.

## Synthetic Development Accounts

The `RbacTestUserSeeder` creates synthetic accounts for local authentication and RBAC testing. All passwords are hashed with Laravel's `Hash::make()` (bcrypt).

| Name | Email | Role | Development Password |
|---|---|---|---|
| Rahul Kumar | `rahul@example.com` | Employee | `Trekso@123` |
| Arjun Kumar | `arjun@example.com` | Driver | `Trekso@123` |
| Admin User | `admin@example.com` | Transport Admin | `Trekso@123` |

Run only this seeder when needed:

```powershell
php artisan db:seed --class=RbacTestUserSeeder
```

These credentials are synthetic and intended for development and API testing only. Do not reuse them in production or commit real employee credentials.

## Password Hashing and Security

- `App\Models\User` uses the `HasApiTokens`, `HasFactory` and `Notifiable` traits.
- The `User` model casts `password` as `hashed` and hides `password` and `remember_token` from serialization.
- Passwords are stored using `Hash::make()` and verified with `Hash::check()` during login. Plain-text passwords are never stored or returned.
- API responses explicitly select safe user fields and never expose password hashes.

## Authentication API

All API endpoints are prefixed with `/api`. The versioned API uses `/api/v1`.

### Login

`POST /api/v1/login`

```json
{
  "email": "rahul@example.com",
  "password": "Trekso@123"
}
```

Successful response (`200 OK`):

```json
{
  "success": true,
  "message": "Login successful.",
  "data": {
    "user": {
      "id": 17,
      "name": "Rahul Kumar",
      "email": "rahul@example.com",
      "roles": ["Employee"]
    },
    "access_token": "<sanctum-token>",
    "token_type": "Bearer"
  }
}
```

Invalid credentials return `401 Unauthorized`. Invalid or missing fields return `422 Unprocessable Entity` for example:

```json
{
  "email": "rahul@example.com",
  "password": "WrongPassword@123"
}
```

### Authenticated Requests

Send the issued token in the `Authorization` header on protected endpoints:

```http
Authorization: Bearer <sanctum-token>
Accept: application/json
```

### Logout

`POST /api/v1/logout`

Requires a valid Bearer token. This revokes only the current access token; reusing it on a protected endpoint returns `401 Unauthorized`.

## Role-Based Access Control

Role checks use the existing `roles` and `user_roles` tables through the `User::roles()` and `Role::users()` many-to-many relationships. The `role` middleware alias is registered in `bootstrap/app.php` and implemented by `App\Http\Middleware\RoleMiddleware`.

- Unauthenticated requests return `401 Unauthorized`.
- Authenticated users without the required role return `403 Forbidden`.
- Role names are matched case-insensitively, and the route alias `admin` maps to the database role `Transport Admin`.

### Endpoint Access

| Endpoint | Access |
|---|---|
| `GET /api/health` | Public |
| `POST /api/v1/login` | Public |
| `GET /api/user` | Authenticated |
| `GET /api/v1/profile` | Authenticated |
| `POST /api/v1/logout` | Authenticated |
| `GET /api/v1/employee/dashboard` | Employee |
| `GET /api/v1/driver/dashboard` | Driver |
| `GET /api/v1/admin/dashboard` | Admin (`Transport Admin`) |
| `GET /api/v1/admin/employees` | Admin (`Transport Admin`) |
| `GET /api/v1/admin/employees/{id}` | Admin (`Transport Admin`) |
| `POST /api/v1/admin/employees` | Admin (`Transport Admin`) |
| `GET /api/v1/admin/buses` | Admin (`Transport Admin`) |
| `GET /api/v1/admin/buses/{id}` | Admin (`Transport Admin`) |
| `GET /api/v1/admin/trips` | Admin (`Transport Admin`) |
| `GET /api/v1/employees`, `GET /api/v1/employees/{id}`, `POST /api/v1/employees` | Admin (`Transport Admin`) |
| `GET /api/v1/buses`, `GET /api/v1/buses/{id}` | Admin (`Transport Admin`) |
| `GET /api/v1/trips` | Admin (`Transport Admin`) |

## Postman Collection

The authentication and RBAC Postman collection is stored at:

```text
docs/postman/Employee_Bus_Management_Auth_RBAC.json
```

Collection name: **Employee Bus Management System - Authentication & RBAC**

Import the JSON file into Postman, verify the collection variables (`base_url` defaults to `http://127.0.0.1:8000` and contains the synthetic account credentials), then run the full collection in order. Login requests automatically save tokens for the role access and logout tests.

The collection contains 16 requests and 32 assertions covering:

1. Employee, Driver and Admin login
2. Employee access and Employee denied Admin access
3. Driver denied Admin access and Driver dashboard access
4. Admin access
5. Unauthenticated and invalid-token access
6. Logout and revoked-token checks for all three accounts

Run it from the command line with Newman while the Laravel server is running:

```powershell
npx --yes newman run "docs/postman/Employee_Bus_Management_Auth_RBAC.json" --reporters cli --color off
```

## Running Tests

```powershell
php artisan test
```

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
