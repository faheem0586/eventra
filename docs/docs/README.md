# be-event-management Handoff Documentation

This folder contains role-based handoff documentation for the be-event-management backend project.

## Documents

- `FRONTEND_DEVELOPER_GUIDE.md`
  - For frontend developers consuming the Drupal backend.
- `API_INTEGRATOR_GUIDE.md`
  - For backend/API developers implementing and extending API behavior.
- `DEVOPS_HANDOFF.md`
  - For DevOps engineers preparing and operating deployment environments.

## Project Snapshot

- Backend CMS: Drupal 11
- Runtime baseline from local setup: PHP 8.3, Nginx-FPM, MariaDB 10.11
- Document root: `web/`
- Config export directory: `config/sync/`
- Current model includes event management entities (`event`, `organizer`, `speaker`, `agenda_item`)
- Planned features:
  - Event registration
  - Analytics
  - Payments

## Important Current State

- Frontend is planned as a separate application.
- API approach should be:
  - JSON:API for standard content read/write where applicable.
  - Custom Drupal endpoints for workflow-heavy operations (registration, payment webhooks, analytics intake).
- API modules are not fully prepared yet for production integration and should be enabled/configured as part of the next implementation phase.
