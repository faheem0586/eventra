# Frontend Developer Guide

This guide explains how the frontend application should work with the be-event-management Drupal backend.

## 1) Backend Overview

- Platform: Drupal 11
- Purpose: Event management backend (content source + business logic)
- Data model currently includes:
  - Events
  - Organizers
  - Speakers
  - Agenda items (paragraph-based)
- Frontend stack is intentionally undecided and can be selected later.

## 2) Integration Direction

Use Drupal as the backend source of truth and consume data through API endpoints.

Recommended pattern:

- Use JSON:API endpoints for content retrieval.
- Use custom workflow endpoints for complex actions:
  - Event registration
  - Payment flow callbacks
  - Analytics event capture

## 3) Frontend Responsibilities

The frontend should handle:

- UI rendering and state management
- Form UX and client-side validation
- Token/session handling based on finalized auth strategy
- Retry/error behavior for network failures
- User-friendly messages for backend validation errors

The frontend should not handle:

- Capacity business rules
- Payment verification
- Security-critical authorization decisions

Those must be enforced in Drupal backend logic.

## 4) Expected API Categories

At minimum, frontend integration will likely use:

- Public/anonymous content APIs
  - List/search events
  - View event details
  - View speaker/organizer profiles
- Authenticated user APIs
  - Register to event
  - View user registrations
- System APIs
  - Health/version info (optional)

## 5) Data Contract Expectations

When consuming APIs:

- Treat entity IDs as stable backend identifiers.
- Do not assume internal field names will never evolve.
- Use explicit mapping layer in frontend (DTO or adapter pattern).
- Expect date/time fields in machine format and always localize in UI.

## 6) Error Handling Contract

Frontend should standardize handling for:

- 400 validation errors (show field-level messages)
- 401/403 auth errors (redirect to login or show access message)
- 404 resource not found
- 409 conflict (capacity full, duplicate registration)
- 422 business-rule validation errors
- 500/503 server-side temporary failures

## 7) Authentication and Session

To be finalized with API integrator and DevOps. Typical options:

- Cookie/session based (same-site frontend)
- Token based auth (separate frontend host/app)

Frontend should abstract auth in one module so strategy can switch without full rewrite.

## 8) CORS and Environment Setup

If frontend runs on a different domain:

- Coordinate allowed origins with backend and DevOps.
- Never use wildcard CORS in production.
- Keep separate environment config files:
  - local
  - staging
  - production

## 9) Recommended Build Sequence for Frontend Team

1. Build read-only pages first (event listing/detail, speaker, organizer).
2. Integrate authentication flow.
3. Build registration UX on top of backend registration endpoint.
4. Add payment checkout flow and success/failure states.
5. Add analytics tracking hooks for key user actions.

## 10) Release Checklist (Frontend)

- API base URL configured per environment
- Error handling for all expected status codes
- Dates/timezones tested with real backend data
- Empty/loading/error states implemented
- Auth token/session expiry behavior tested
- Registration and payment UX tested end-to-end in staging
