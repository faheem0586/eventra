# Drupal 11 Headless Login API Setup

This project now includes a custom module: `be_api`.

It exposes these endpoints:

- `POST /api/auth/login`
- `POST /api/auth/logout`
- `GET /api/auth/me`

## 1) Enable the module

```bash
drush en be_api -y
drush cr
```

## 2) Configure CORS for your frontend domains

Edit `web/sites/default/services.yml` and set `cors.config`.

Example:

```yaml
parameters:
  cors.config:
    enabled: true
    allowedHeaders: ['x-csrf-token', 'authorization', 'content-type', 'accept', 'origin']
    allowedMethods: ['GET', 'POST', 'OPTIONS']
    allowedOrigins: ['https://app.example.com', 'https://admin.example.com']
    exposedHeaders: false
    maxAge: false
    supportsCredentials: true
```

Then clear cache:

```bash
drush cr
```

## 3) Session cookie settings (required for cross-domain frontend)

In `web/sites/default/settings.php`, make sure cookie settings are compatible with your frontend origin setup.

Common production setup (HTTPS):

```php
$settings['cookie_samesite'] = 'None';
$settings['reverse_proxy'] = TRUE;
```

Use secure HTTPS on all environments where `SameSite=None` is used.

## 4) Login request format

Request:

```http
POST /api/auth/login
Content-Type: application/json
```

```json
{
  "username": "admin",
  "password": "admin123"
}
```

Success response:

```json
{
  "message": "Login successful.",
  "user": {
    "uid": 1,
    "username": "admin",
    "email": "admin@example.com",
    "display_name": "admin",
    "roles": ["administrator"],
    "is_admin": true
  },
  "csrf_token": "..."
}
```

Frontend must send requests with credentials enabled so browser keeps Drupal session cookie.

## 5) Frontend usage pattern

1. Call `POST /api/auth/login` with username/password.
2. Store returned `csrf_token` in memory.
3. Call `GET /api/auth/me` to hydrate frontend auth state.
4. For write requests, send:
   - Cookie (`credentials: 'include'`)
   - Header: `X-CSRF-Token: <csrf_token>`
5. For logout: `POST /api/auth/logout`.

## 6) Role-based frontend routing

Use `user.roles` or `user.is_admin` from login/me response:

- `administrator` => Admin panel UI
- other authenticated roles => User dashboard UI

## 7) Security recommendations for production

- Keep Drupal admin routes private if admin UI is external.
- Add rate limiting or WAF rules for `/api/auth/login`.
- Enforce strong passwords + optional 2FA for admin users.
- Use HTTPS only.
- Restrict CORS origins to exact frontend domains.
