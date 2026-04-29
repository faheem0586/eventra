# DevOps Handoff Guide

This document provides deployment and runtime requirements for the Eventra Drupal backend.

## 1) Project Overview

- Application type: Drupal 11 backend
- Role: Event management CMS + API backend for external frontend
- Document root: `web/`
- Config sync directory in repository: `config/sync/`
- Composer-managed project

## 2) Runtime Baseline (from current project setup)

- PHP: 8.3
- Web server: Nginx + PHP-FPM
- Database: MariaDB 10.11
- Composer: v2

These align with current local environment and should be matched in staging/production where possible.

PHP ini reference for deployment is included at:

- `deploy/php/php.ini.recommended`

## 3) Current Functional Scope

Implemented:

- Core event content structure (event, organizer, speaker, agenda)
- Drupal config export present

Planned next:

- User event registration
- Analytics
- Payments

## 4) Required Environment Inputs

Please provide or confirm:

- App domain(s)
- TLS termination location
- Reverse proxy/load balancer details
- Database host, port, name, user, password
- Secrets management approach for Drupal settings
- Persistent volume/path for uploaded files
- Cron/job execution mechanism
- SMTP/mail transport details

## 5) Drupal Settings and Secrets Strategy

Repository currently uses standard Drupal `settings.php` pattern and expects environment-specific overrides.

Production/staging should provide environment settings through either:

- generated `settings.local.php`, or
- mounted settings file, or
- secret/env templating pipeline

Must include at minimum:

- database credentials
- secure `hash_salt`
- trusted host patterns
- reverse proxy settings if applicable

## 6) Deployment Workflow (Recommended)

Typical deployment sequence:

1. Fetch release artifact/source.
2. Install dependencies:
   - `composer install` with production flags as per policy.
3. Ensure writable + persistent paths:
   - `web/sites/default/files`
4. Run Drupal deployment tasks:
   - `drush updatedb -y`
   - `drush config:import -y`
   - `drush cache:rebuild`
5. Execute smoke tests/health checks.

Note: Sequence can vary based on release strategy, but config import and cache rebuild are required for config-driven updates.

## 7) File Storage and Permissions

- `web/sites/default/files` must be writable by web process.
- Uploads must persist across container/image redeploys.
- Ensure secure permissions and backup policy for file storage.

## 8) Cron and Background Work

- Current config has automated cron module enabled.
- Prefer system scheduler calling `drush cron` on a defined interval.
- Future registration/payment features may add queue workload; keep runner strategy ready.

## 9) Mail Delivery

Current config defaults to PHP mail/sendmail behavior.

Production requirement:

- Provide SMTP or mail relay configuration.
- Validate sender domain alignment and deliverability policy.

## 10) Security Baseline

- Enforce HTTPS end-to-end or at ingress with secure forwarding headers.
- Configure trusted host patterns.
- Restrict CORS to known frontend origins only.
- Ensure secrets are not committed to repository.
- Enable logs and monitoring for 4xx/5xx, auth failures, payment/registration endpoints.

## 11) Monitoring and Observability

Minimum recommended monitoring:

- uptime/health endpoint checks
- PHP-FPM and web server metrics
- DB health and slow query monitoring
- application error logs
- cron success/failure visibility

## 12) Backup and Recovery

Include:

- database backup schedule
- uploaded files backup schedule
- restore drill process for staging verification
- defined RPO/RTO targets

## 13) Pre-Go-Live Checklist

- [ ] Runtime versions confirmed (PHP/DB/web stack)
- [ ] Secrets and settings injection finalized
- [ ] Persistent file storage verified
- [ ] Deployment pipeline tested in staging
- [ ] Config import/update workflow validated
- [ ] Cron execution confirmed
- [ ] Mail sending confirmed
- [ ] Monitoring and alerts configured
- [ ] Backup + restore test completed

## 14) Coordination Notes

As API features are added (registration, analytics, payments), coordinate rollout of:

- new modules/dependencies
- new routes/firewall rules
- webhook endpoints and signature secrets
- queue workers and scaling adjustments
