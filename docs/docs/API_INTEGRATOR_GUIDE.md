# API Integrator Guide

This guide is for developers implementing and evolving the be-event-management backend APIs in Drupal 11.

## 1) Current Backend State

- Drupal 11 project with config export in `config/sync/`
- Existing domain model:
  - `event` content type
  - `organizer` content type
  - `speaker` content type
  - `agenda_item` paragraph type
- Frontend is external and undecided.
- Registration, analytics, and payments are planned next.

## 2) Recommended API Architecture

Use a hybrid approach:

- JSON:API as default for entity-driven content APIs.
- Custom Drupal endpoints/services for transactional workflows.

Why:

- JSON:API reduces boilerplate and keeps content APIs consistent.
- Custom endpoints are better for business rules and side effects.

## 3) Proposed Responsibility Split

## JSON:API (entity-centric)

- Event listings/details
- Speaker/organizer data
- Reference relationships where suitable

## Custom Endpoints (workflow-centric)

- Registration operations (capacity checks, deduplication)
- Payment initiation/verification/webhooks
- Analytics ingestion and aggregated reporting endpoints

## 4) Phase-by-Phase Implementation Plan

## Phase 1: API Foundation

1. Enable required API modules and export config.
2. Define API permissions per role.
3. Configure CORS and auth strategy for target frontend architecture.
4. Document baseline endpoints and payload examples.

## Phase 2: Registration

1. Design registration data model (custom entity or content-backed pattern).
2. Implement service layer:
   - capacity checks
   - duplicate checks
   - status transitions
3. Expose registration endpoints:
   - register
   - cancel (if needed)
   - list user registrations
4. Add tests for race/conflict behavior.

## Phase 3: Payments

1. Define payment status model (`pending`, `paid`, `failed`, `refunded`).
2. Implement payment initiation endpoint.
3. Implement secure webhook endpoint:
   - signature verification
   - idempotency keys
   - duplicate callback protection
4. Ensure webhook updates registration/payment entities atomically.

## Phase 4: Analytics

1. Capture key events:
   - event viewed
   - registration started
   - registration completed
   - payment success/failure
2. Persist analytics events (or forward to analytics pipeline).
3. Add admin/internal reporting endpoints.

## 5) Security and Hardening Requirements

- Enforce access checks server-side for every endpoint.
- Use CSRF/session/token controls according to auth method.
- Validate and sanitize all input payloads.
- Apply rate limiting for registration/payment endpoints.
- Log sensitive workflow events with traceable identifiers.

## 6) Versioning and Contract Stability

- Keep API contracts explicit and documented.
- Introduce versioning strategy before frontend goes live (path or header based).
- Prefer additive changes; avoid breaking field renames/removals.

## 7) Testing Strategy

Minimum test coverage should include:

- Content API response integrity
- Permission and role-based access
- Registration capacity and conflict cases
- Payment webhook signature verification
- Idempotency behavior for repeated callbacks

## 8) Operational Notes for Integration Team

- Always export and commit config after module/config changes.
- Keep secrets out of repository (`settings.local.php`, env vars, secret manager).
- Coordinate with DevOps on:
  - cron
  - queue workers
  - PHP extensions
  - database connection parameters

## 9) Initial API Backlog (Suggested)

1. Enable JSON:API and expose read models for event ecosystem.
2. Implement registration service and endpoint set.
3. Implement payment integration with webhook.
4. Implement analytics event capture endpoint.
5. Publish API contract docs with examples.
