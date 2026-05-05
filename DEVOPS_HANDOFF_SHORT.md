# DevOps Deployment
# DevOps Deployment

Project: `be-event-management` (Drupal 11)

## NOTE: Ask for `DEVOPS_HANDOFF_FULL.md` for full runbook details.
## NOTE: Ask for `DEVOPS_HANDOFF_FULL.md` for full runbook details.

## 1) Hard Requirements

- PHP `8.3`
- MariaDB `10.11`
- Nginx + PHP-FPM
- Composer `2`
- Web root: `web/`
- Persistent writable path: `web/sites/default/files`

## 2) Required Secrets/Settings (before first run)

- Database credentials in Drupal settings include
- `DRUPAL_HASH_SALT` secret set
- `$settings['trusted_host_patterns']` set for real domains
- Reverse proxy settings configured if behind LB/proxy

Without these, deployment is not valid.

## 3) First-Time Deployment Commands

Use one path only:

### Fresh install (no DB import)

1. `vendor/bin/drush site:install --existing-config -y`
2. `vendor/bin/drush cr`

### Existing site restore (DB/files provided)

1. `vendor/bin/drush updb -y`
2. `vendor/bin/drush cim -y`
3. `vendor/bin/drush cr`

## 4) Every Release (mandatory)

1. `vendor/bin/drush updb -y`
2. `vendor/bin/drush cim -y`
3. `vendor/bin/drush cr`

## 5) Headless Critical

- CORS is disabled by default in `web/sites/default/services.yml`
- Enable CORS and allow only exact frontend origins
- If frontend is cross-domain, cookie/session + CSRF flow must be tested on real HTTPS domains before go-live

## 6) Go-Live Blockers (must pass)

- HTTPS active
- Files directory persistent + writable
- Cron running via scheduler (`vendor/bin/drush cron`)
- Backups enabled (DB + files) and restore tested
- Monitoring/alerts enabled for 4xx/5xx and app failures
