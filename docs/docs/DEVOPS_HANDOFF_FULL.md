# DevOps Handoff (Short Version)

This is the quick deployment checklist for `be-event-management` (Drupal 11).
Use this for rapid coordination. 
 

## 1) Runtime Baseline (Must Match)

- PHP `8.3`
- MariaDB `10.11`
- Nginx + PHP-FPM
- Composer `2`
- Docroot: `web/`
- Config sync dir: `config/sync/` (configured in `settings.php`)

## 2) Mandatory Infra Inputs

- Production/staging domains
- TLS certificates and HTTPS redirect
- Reverse proxy/LB details (if used)
- Database host/port/name/user/password
- Persistent writable storage for `web/sites/default/files`
- Cron runner method (system scheduler preferred)
- SMTP/mail relay details

## 3) Mandatory App Secrets/Settings

Provide via env/secret-injected include (`settings.local.php` or env-specific settings file):

- `$databases['default']['default']` credentials
- `DRUPAL_HASH_SALT` (required)
- `$settings['trusted_host_patterns']`
- Reverse proxy settings (if behind proxy)

## 4) First-Time Deploy Paths

## A) Fresh install from config

1. Deploy code + dependencies.
2. Ensure `web/sites/default/files` exists and is writable.
3. Inject settings/secrets.
4. Run:
   - `vendor/bin/drush site:install --existing-config -y`
   - `vendor/bin/drush cr`

## B) Restore existing site

1. Deploy code + dependencies.
2. Import DB backup.
3. Restore `web/sites/default/files`.
4. Inject settings/secrets.
5. Run:
   - `vendor/bin/drush updb -y`
   - `vendor/bin/drush cim -y`
   - `vendor/bin/drush cr`

## 5) Every Release (Minimum Commands)

1. `composer install --no-dev --prefer-dist --optimize-autoloader` (if needed on server)
2. `vendor/bin/drush updb -y`
3. `vendor/bin/drush cim -y`
4. `vendor/bin/drush cr`

## 6) Headless/API Critical Notes

- Custom module exists: `web/modules/custom/headless_auth`
- Routes include `/api/auth/*`, `/api/admin/*`, `/api/user/dashboard`
- API auth uses Drupal session cookie + CSRF token flow
- `web/sites/default/services.yml` has CORS disabled by default
- For frontend integration, enable CORS and allow only exact frontend origins

## 7) Security Must-Haves

- HTTPS enforced
- Trusted hosts configured
- CORS locked to known origins only
- Secrets not stored in repo
- Rate limit/WAF for `/api/auth/login`

## 8) Operations Must-Haves

- Cron via scheduler (`vendor/bin/drush cron`, every 5-15 min recommended)
- App/web/PHP/DB logs + 4xx/5xx alerts
- DB + files backups with restore test
- Rollback plan documented

## 9) Go-Live Quick Checklist

- [ ] Runtime versions match baseline
- [ ] Secrets/settings injected correctly
- [ ] Files volume persistent and writable
- [ ] DB/config update commands validated in staging
- [ ] CORS/session auth tested with real frontend domain
- [ ] Cron + mail verified
- [ ] Monitoring + alerts active
- [ ] Backup/restore test passed
