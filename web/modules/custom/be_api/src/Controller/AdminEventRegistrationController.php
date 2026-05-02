<?php

declare(strict_types=1);

namespace Drupal\be_api\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Handles admin management of event registrations.
 */
final class AdminEventRegistrationController extends ControllerBase {

  public function __construct(
    private readonly EntityStorageInterface $nodeStorage,
    private readonly AccountProxyInterface $currentUserAccount,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('entity_type.manager')->getStorage('node'),
      $container->get('current_user'),
    );
  }

  /**
   * List registrations with optional status filter.
   */
  public function list(Request $request): JsonResponse {
    if ($this->currentUserAccount->isAnonymous()) {
      return new JsonResponse([
        'message' => 'Authentication required.',
      ], Response::HTTP_UNAUTHORIZED);
    }

    if (!$this->isAdminOrContentEditor()) {
      return new JsonResponse([
        'message' => 'Invalid Access',
      ], Response::HTTP_FORBIDDEN);
    }

    // Get status filter from query parameter
    $status = $request->query->get('status');
    $eventId = $request->query->get('event_id');

    $query = $this->nodeStorage->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', 'event_registration')
      ->sort('field_registration_date', 'DESC');

    // Filter by status if provided
    if ($status && in_array($status, ['pending', 'approved', 'rejected'], TRUE)) {
      $query->condition('field_registration_status', $status);
    }

    // Filter by event if provided
    if ($eventId) {
      $query->condition('field_event', (int) $eventId);
    }

    $ids = $query->execute();

    if (!$ids) {
      return new JsonResponse(['data' => [], 'stats' => $this->getRegistrationStats($eventId)]);
    }

    $registrations = $this->nodeStorage->loadMultiple($ids);
    $data = [];
    foreach ($registrations as $registration) {
      if ($registration instanceof NodeInterface) {
        $data[] = $this->buildRegistrationPayload($registration);
      }
    }

    return new JsonResponse([
      'data' => $data,
      'stats' => $this->getRegistrationStats($eventId),
    ]);
  }

  /**
   * Get detailed registration information.
   */
  public function detail(string $registration_id): JsonResponse {
    if ($this->currentUserAccount->isAnonymous()) {
      return new JsonResponse([
        'message' => 'Authentication required.',
      ], Response::HTTP_UNAUTHORIZED);
    }

    if (!$this->isAdminOrContentEditor()) {
      return new JsonResponse([
        'message' => 'Invalid Access',
      ], Response::HTTP_FORBIDDEN);
    }

    $registration = $this->nodeStorage->load((int) $registration_id);

    if (!$registration instanceof NodeInterface || $registration->bundle() !== 'event_registration') {
      return new JsonResponse([
        'message' => 'Registration not found.',
      ], Response::HTTP_NOT_FOUND);
    }

    return new JsonResponse([
      'data' => $this->buildRegistrationPayload($registration),
    ]);
  }

  /**
   * Approve a registration.
   */
  public function approve(string $registration_id): JsonResponse {
    return $this->updateRegistrationStatus($registration_id, 'approved');
  }

  /**
   * Reject a registration.
   */
  public function reject(string $registration_id): JsonResponse {
    return $this->updateRegistrationStatus($registration_id, 'rejected');
  }

  /**
   * Update registration status.
   */
  private function updateRegistrationStatus(string $registration_id, string $status): JsonResponse {
    if ($this->currentUserAccount->isAnonymous()) {
      return new JsonResponse([
        'message' => 'Authentication required.',
      ], Response::HTTP_UNAUTHORIZED);
    }

    if (!$this->isAdminOrContentEditor()) {
      return new JsonResponse([
        'message' => 'Invalid Access',
      ], Response::HTTP_FORBIDDEN);
    }

    $registration = $this->nodeStorage->load((int) $registration_id);

    if (!$registration instanceof NodeInterface || $registration->bundle() !== 'event_registration') {
      return new JsonResponse([
        'message' => 'Registration not found.',
      ], Response::HTTP_NOT_FOUND);
    }

    try {
      $registration->set('field_registration_status', $status);
      $registration->save();

      return new JsonResponse([
        'message' => 'Registration ' . $status . ' successfully.',
        'data' => $this->buildRegistrationPayload($registration),
      ]);
    } catch (\Exception $e) {
      return new JsonResponse([
        'message' => 'Failed to update registration status.',
        'error' => $e->getMessage(),
      ], Response::HTTP_INTERNAL_SERVER_ERROR);
    }
  }

  /**
   * Get registration statistics.
   */
  private function getRegistrationStats(?string $eventId = NULL): array {
    // Create separate query instances for each status
    $baseConditions = [
      'type' => 'event_registration',
    ];

    if ($eventId) {
      $baseConditions['field_event'] = (int) $eventId;
    }

    // Query for pending registrations
    $pendingQuery = $this->nodeStorage->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', 'event_registration')
      ->condition('field_registration_status', 'pending');
    if ($eventId) {
      $pendingQuery->condition('field_event', (int) $eventId);
    }
    $pendingIds = $pendingQuery->execute();

    // Query for approved registrations
    $approvedQuery = $this->nodeStorage->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', 'event_registration')
      ->condition('field_registration_status', 'approved');
    if ($eventId) {
      $approvedQuery->condition('field_event', (int) $eventId);
    }
    $approvedIds = $approvedQuery->execute();

    // Query for rejected registrations
    $rejectedQuery = $this->nodeStorage->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', 'event_registration')
      ->condition('field_registration_status', 'rejected');
    if ($eventId) {
      $rejectedQuery->condition('field_event', (int) $eventId);
    }
    $rejectedIds = $rejectedQuery->execute();

    return [
      'total' => count($pendingIds) + count($approvedIds) + count($rejectedIds),
      'pending' => count($pendingIds),
      'approved' => count($approvedIds),
      'rejected' => count($rejectedIds),
    ];
  }

  /**
   * Converts registration node to API payload.
   */
  private function buildRegistrationPayload(NodeInterface $registration): array {
    $userId = $this->getFieldValue($registration, 'field_user');
    $eventId = $this->getFieldValue($registration, 'field_event');
    $user = $userId ? $this->nodeStorage->load($userId) : NULL;
    $event = $eventId ? $this->nodeStorage->load($eventId) : NULL;

    return [
      'id' => $registration->id(),
      'type' => 'event-registration',
      'attributes' => [
        'attendee' => [
          'fullName' => $this->fieldText($registration, 'field_full_name'),
          'email' => $this->fieldText($registration, 'field_email'),
          'company' => $this->fieldText($registration, 'field_company_name'),
          'jobTitle' => $this->fieldText($registration, 'field_job_title'),
          'type' => $this->fieldText($registration, 'field_attendee_type'),
        ],
        'event' => [
          'id' => $event ? $event->id() : NULL,
          'title' => $event ? $event->label() : NULL,
          'date' => $event ? $this->getEventDate($event) : NULL,
          'city' => $event ? $this->entityTitle($event, 'field_city') : NULL,
          'country' => $event ? $this->entityTitle($event, 'field_country') : NULL,
        ],
        'registration' => [
          'status' => $this->fieldText($registration, 'field_registration_status'),
          'date' => date(DATE_ATOM, $registration->getCreatedTime()),
          'notes' => $this->fieldText($registration, 'field_notes'),
        ],
      ],
      'links' => [
        'approve' => '/api/admin/registrations/' . $registration->id() . '/approve',
        'reject' => '/api/admin/registrations/' . $registration->id() . '/reject',
      ],
    ];
  }

  /**
   * Gets event start date in readable format.
   */
  private function getEventDate(NodeInterface $event): ?string {
    if (!$event->hasField('field_start_date_time') || $event->get('field_start_date_time')->isEmpty()) {
      return NULL;
    }
    $timestamp = $event->get('field_start_date_time')->value;
    return $timestamp ? date('Y-m-d H:i', (int) $timestamp) : NULL;
  }

  /**
   * Reads a scalar field value.
   */
  private function getFieldValue(NodeInterface $node, string $fieldName): mixed {
    if (!$node->hasField($fieldName) || $node->get($fieldName)->isEmpty()) {
      return NULL;
    }
    $field = $node->get($fieldName);
    if ($field->getFieldDefinition()->getType() === 'entity_reference') {
      $entity = $field->entity;
      return $entity ? $entity->id() : NULL;
    }
    return $field->value;
  }

  /**
   * Reads plain text from node fields.
   */
  private function fieldText(NodeInterface $node, string $fieldName): ?string {
    $value = $this->getFieldValue($node, $fieldName);
    return is_scalar($value) ? trim((string) $value) : NULL;
  }

  /**
   * Gets label from referenced entity field.
   */
  private function entityTitle(NodeInterface $node, string $fieldName): ?string {
    if (!$node->hasField($fieldName) || $node->get($fieldName)->isEmpty()) {
      return NULL;
    }
    $entity = $node->get($fieldName)->entity;
    return $entity ? $entity->label() : NULL;
  }

  /**
   * Role gate for admin event APIs.
   */
  private function isAdminOrContentEditor(): bool {
    $roles = $this->currentUserAccount->getRoles();
    return in_array('administrator', $roles, TRUE) || in_array('content_editor', $roles, TRUE);
  }

}
