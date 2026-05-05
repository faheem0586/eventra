# DevOps Handoff Guide

This is the deployment and operations handoff for `be-event-management` (Drupal 11).
It is written for first-time environment provisioning and repeatable release deployments.

## NOTE: Contact if you need access to full runbook (DEVOPS_HANDOFF.md).

## 1) Project Summary

- Application: Drupal 11 backend (Composer-managed)
- Role: CMS + API backend for external frontend(s)
- Document root: `web/`
- Config sync directory: `config/sync/` (set in `web/sites/default/settings.php`)
- Active install profile in config: `standard`
- Current data model focus: event management (`event`, `organizer`, `speaker`, `agenda_item` via Paragraphs)

## 2) Locked Runtime Baseline (match this in staging/prod)

From current project setup:

- PHP: 8.3
- Web server: Nginx with PHP-FPM
- DB: MariaDB 10.11
- Composer: v2
- Drush: v13 (project dependency)

Reference tuning file:

- `deploy/php/php.ini.recommended`

Minimum production PHP recommendations:

- `display_errors=Off`
- OPcache enabled
- memory and execution limits sized for `drush updb` and `drush cim`

## 3) Repository and Build Requirements

Build/deploy host requirements:

- Git access to repository
- Composer 2 available during build
- PHP CLI 8.3 available for Composer/Drush tasks
- Ability to run `vendor/bin/drush` during deploy

Build artifact should include:

- `vendor/`
- `web/core`, `web/modules/contrib`, `web/themes/contrib`
- `web/modules/custom`
- `config/sync`

Do not bake into artifact:

- Secrets (`settings.local.php`, env secrets, credentials)
- Writable runtime files directory content from other environments

## 4) Infrastructure Topology Requirements

## 4.1 Network and Ingress

- Public domain(s) and TLS certs provisioned
- HTTP to HTTPS redirect enforced
- If reverse proxy/load balancer exists, pass forwarded headers correctly
- Health check path configured (recommend `/user/login` as basic liveness if no custom endpoint)

## 4.2 Compute

- Separate app and DB services (recommended)
- At least one worker path to run cron (`drush cron`)
- Horizontal scaling allowed if shared files and shared DB are used

## 4.3 Storage

- Persistent writable path for `web/sites/default/files`
- Backed up independently from app image/container
- Correct ownership for web server user

## 4.4 Database

- MariaDB 10.11 instance
- UTF8MB4 support
- Least-privilege app user (DDL rights needed for updates)
- Automated backups and retention policy

## 5) Drupal Application Configuration Expectations

## 5.1 Settings strategy (required)

Project uses a shared `web/sites/default/settings.php` with environment-specific includes.
Deployment must provide one of:

- `web/sites/default/settings.local.php`, or
- `web/sites/default/settings.be-event-management.php` with `ENV` variable set, or
- platform-specific include mechanism supported by your host

Required settings/secrets per environment:

- Database connection (`$databases['default']['default']`)
- `DRUPAL_HASH_SALT` environment variable (required)
- Trusted host patterns (`$settings['trusted_host_patterns']`)
- Reverse proxy settings if behind LB/proxy

Also enforce:

- Production error level hidden (`system.logging.error_level = hide`)
- Non-production can use verbose for troubleshooting

## 5.2 Config sync behavior

- Config sync directory is fixed to `../config/sync`
- Deployment must run `drush config:import -y` after code updates
- Never edit production config manually without exporting/committing back to repo

## 5.3 Services overrides in repository

`web/sites/default/services.yml` currently defines:

- Session defaults:
  - `cookie_lifetime: 0`
  - `cookie_samesite: Lax`
- CORS defaults:
  - `enabled: false`
  - `supportsCredentials: true`
  - empty allowed origins list

For headless frontend on a different origin, DevOps must coordinate with backend/frontend to set:

- `cors.config.enabled: true`
- explicit `allowedOrigins`
- methods/headers expected by frontend
- if cross-site cookie auth is used, SameSite/secure cookie behavior over HTTPS

## 6) Module and Feature State Relevant to Deployment

Enabled from config include core + contrib:

- `paragraphs`
- `content_entity_clone`
- standard Drupal modules needed by exported config

Custom module in repository:

- `web/modules/custom/headless_auth`

Important:

- `headless_auth` currently exists in code and exposes custom API routes, but is not yet present in current exported `core.extension.yml`.
- If this module is required in target release, enable it and export config before production deployment, or run explicit enable step in deployment plan and then export back to source control.

## 7) First-Time Environment Provisioning Runbook

Use one of the two approaches below.

## 7.1 Path A - Fresh install from config (no production DB to import)

1. Provision infrastructure (app, DB, persistent files path, TLS, secrets).
2. Deploy code artifact.
3. Create writable directory:
   - `web/sites/default/files`
4. Provide settings include with DB credentials and trusted host config.
5. Install site from existing config:
   - `vendor/bin/drush site:install --existing-config -y`
6. Rebuild cache:
   - `vendor/bin/drush cr`
7. Create initial admin account if needed:
   - `vendor/bin/drush user:create <admin-user> --mail=<admin-mail>`
   - `vendor/bin/drush user:role:add administrator <admin-user>`
8. Run smoke checks.

## 7.2 Path B - Restore existing database/files and attach code

1. Provision infrastructure and deploy code.
2. Import DB backup.
3. Restore files backup to `web/sites/default/files`.
4. Provide environment settings/secrets.
5. Run deployment update sequence:
   - `vendor/bin/drush updb -y`
   - `vendor/bin/drush cim -y`
   - `vendor/bin/drush cr`
6. Run smoke checks.

## 8) Standard Release Deployment Sequence (subsequent releases)

For each release:

1. Put site in maintenance mode (if required by your process):
   - `vendor/bin/drush sset system.maintenance_mode 1`
   - `vendor/bin/drush cr`
2. Deploy new code artifact.
3. Install dependencies (if not prebuilt artifact):
   - `composer install --no-dev --prefer-dist --optimize-autoloader`
4. Run DB and config updates:
   - `vendor/bin/drush updb -y`
   - `vendor/bin/drush cim -y`
   - `vendor/bin/drush cr`
5. Disable maintenance mode:
   - `vendor/bin/drush sset system.maintenance_mode 0`
   - `vendor/bin/drush cr`
6. Run post-deploy validation checks.

## 9) API/Headless-Specific Operational Requirements

Current custom API endpoints (from `headless_auth.routing.yml`):

- `POST /api/auth/login`
- `POST /api/auth/logout`
- `GET /api/auth/me`
- `GET /api/admin/dashboard`
- `GET /api/admin/events`
- `GET /api/admin/events/{event_id}`
- `GET /api/user/dashboard`

Operational notes:

- Auth uses Drupal session cookies (`user_login_finalize()` flow).
- Browser clients must send credentials (`withCredentials`/`credentials: include`).
- CSRF token is returned by login endpoint and expected for write operations.
- Secure cross-origin session usage requires strict CORS + cookie policy alignment.
- Protect login endpoint with WAF/rate-limiting.

## 10) Cron and Background Jobs

Current config:

- `automated_cron` module enabled
- interval: `10800` seconds (3 hours)
- `system.cron.logging: true`

Production recommendation:

- Prefer infrastructure scheduler over web-triggered cron
- Run `vendor/bin/drush cron` every 5-15 minutes
- Alert on failed cron runs

## 11) Mail Delivery

Current exported config uses sendmail/php_mail defaults (`system.mail.yml`).

Production requirement:

- Configure SMTP/transactional relay
- Validate SPF/DKIM/DMARC for sender domain
- Confirm mail from Drupal reaches expected inboxes

## 12) Security Hardening Checklist

Required before go-live:

- [ ] HTTPS enforced end-to-end (or trusted TLS termination + forwarded proto)
- [ ] `$settings['trusted_host_patterns']` configured
- [ ] Reverse proxy settings configured if proxy is used
- [ ] `DRUPAL_HASH_SALT` set and secret-managed
- [ ] DB/app credentials rotated out of any temporary setup docs
- [ ] CORS restricted to exact frontend origins (no wildcard with credentials)
- [ ] Access logs and app logs retained with alerting
- [ ] Backups encrypted and restore-tested

Recommended:

- Disable unused PHP functions/panels per platform baseline
- Restrict direct access to admin paths by IP/VPN if business allows
- Add rate limiting for `/api/auth/login`

## 13) Monitoring and Observability Baseline

Minimum telemetry:

- Uptime checks (app URL + representative API endpoint)
- Nginx access/error logs
- PHP-FPM process and latency metrics
- MariaDB availability, connections, slow queries
- Drupal watchdog/dblog ingestion
- Cron success/failure signal
- HTTP 4xx/5xx and auth failure alerting

## 14) Backup and Disaster Recovery

Must include:

- Database backup schedule (full + point-in-time strategy as supported)
- Files backup schedule for `web/sites/default/files`
- Tested restore runbook for staging
- RPO/RTO defined and agreed

Restore validation should confirm:

- Site boots successfully
- Login works
- Config status is clean
- Files are accessible

## 15) CI/CD Gate Checklist (recommended pipeline order)

1. Composer validate/install
2. Static checks (if enabled by team)
3. Build artifact
4. Deploy to staging
5. Run:
   - `drush updb -y`
   - `drush cim -y`
   - `drush cr`
6. Smoke tests
7. Promote to production

## 16) Final Pre-Go-Live Checklist

- [ ] Runtime versions match baseline (PHP 8.3, MariaDB 10.11, Nginx/PHP-FPM)
- [ ] Settings include strategy implemented and documented
- [ ] `DRUPAL_HASH_SALT` present in secret manager
- [ ] Trusted hosts/reverse proxy/CORS finalized
- [ ] Persistent files volume mounted and writable
- [ ] First-time install or restore path rehearsed in staging
- [ ] Cron running from scheduler
- [ ] Mail transport verified
- [ ] Monitoring/alerts active
- [ ] Backup + restore drill passed
- [ ] Rollback procedure documented and tested

## 17) Deployment Team Inputs Still Needed (fill before production)

The following values must be supplied by DevOps/Infra and recorded with this handoff:

- Production and staging domains
- TLS certificate source and renewal process
- Reverse proxy/load balancer IPs and forwarded header policy
- DB endpoint(s), credentials source, rotation policy
- Secret manager path/key names
- Files volume mount path and backup policy
- Scheduler platform and cron cadence
- SMTP/relay provider and credential path
- On-call alert destinations and severity routing
