<?php

declare(strict_types=1);

namespace Drupal\be_api\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\node\NodeInterface;
use Drupal\path_alias\AliasManager;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exposes user-facing event detail data for headless frontend consumers.
 */
final class UserEventDetailController extends ControllerBase {

  public function __construct(
    private readonly EntityStorageInterface $nodeStorage,
    private readonly AliasManager $aliasManager,
    private readonly FileUrlGeneratorInterface $fileUrlGenerator,
    private readonly AccountProxyInterface $currentUserAccount,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('entity_type.manager')->getStorage('node'),
      $container->get('path_alias.manager'),
      $container->get('file_url_generator'),
      $container->get('current_user'),
    );
  }

  /**
   * Returns event detail by node id or URL slug.
   */
  public function detail(string $event_id): JsonResponse {
    $event = ctype_digit($event_id)
      ? $this->loadEventByNid((int) $event_id)
      : $this->loadEventBySlug($event_id);

    if (!$event instanceof NodeInterface) {
      return new JsonResponse([
        'message' => 'Event not found.',
      ], Response::HTTP_NOT_FOUND);
    }

    return new JsonResponse([
      'data' => $this->buildEventDetailPayload($event),
    ]);
  }

  /**
   * Loads an event by node id.
   */
  private function loadEventByNid(int $nid): ?NodeInterface {
    $node = $this->nodeStorage->load($nid);
    if (!$node instanceof NodeInterface || $node->bundle() !== 'event') {
      return NULL;
    }
    return $node;
  }

  /**
   * Loads an event by canonical path alias slug.
   */
  private function loadEventBySlug(string $slug): ?NodeInterface {
    $candidate = '/' . trim($slug, '/');
    $path = $this->aliasManager->getPathByAlias($candidate);
    if (!preg_match('/^\/node\/(\d+)$/', $path, $matches)) {
      return NULL;
    }
    return $this->loadEventByNid((int) $matches[1]);
  }

  /**
   * Converts event node to user-facing event detail payload.
   */
  private function buildEventDetailPayload(NodeInterface $event): array {
    $startTimestamp = $this->getFieldValue($event, 'field_start_date_time');
    $endTimestamp = $this->getFieldValue($event, 'field_end_date_time');
    $path = '/node/' . $event->id();
    $alias = $this->aliasManager->getAliasByPath($path);
    $slug = trim($alias !== $path ? $alias : (string) $event->id(), '/');
    $currentUserId = (int) $this->currentUserAccount->id();
    $isEventSaved = $this->isEventSavedByUser($event, $currentUserId);

    return [
      'id' => $slug,
      'type' => 'event--user-detail',
      'attributes' => [
        'title' => $event->label(),
        'description' => $this->fieldText($event, 'field_about_event'),
        'schedule' => [
          'startDate' => $this->formatDate($startTimestamp),
          'startTime' => $this->formatTime($startTimestamp),
          'endDate' => $this->formatDate($endTimestamp),
          'endTime' => $this->formatTime($endTimestamp),
          'timestamp' => $this->toIsoDate($startTimestamp),
          'timezone' => $this->fieldText($event, 'field_timezone'),
        ],
        'location' => [
          'venue' => $this->fieldText($event, 'field_venue'),
          'city' => $this->entityTitle($event, 'field_city'),
          'country' => $this->entityTitle($event, 'field_country'),
        ],
        'agenda' => $this->buildAgenda($event),
        'registrationInfo' => [
          'totalRegistered' => $this->getRegistrationCount($event),
          'isFree' => $this->isEventFree($event),
          'registrationFee' => $this->getRegistrationFee($event),
          'currency' => $this->fieldText($event, 'field_currency'),
        ],
        'userStatus' => [
          'isEventSaved' => $isEventSaved,
          'currentUserId' => $currentUserId,
        ],
      ],
      'links' => [
        'registerNow' => '/events/' . $slug . '/register',
        'saveEvent' => '/api/user/events/' . $slug . '/save',
        'unsaveEvent' => '/api/user/events/' . $slug . '/unsave',
      ],
    ];
  }

  /**
   * Maps agenda paragraphs to API items.
   */
  private function buildAgenda(NodeInterface $event): array {
    if (!$event->hasField('field_agenda') || $event->get('field_agenda')->isEmpty()) {
      return [];
    }

    $items = [];
    foreach ($event->get('field_agenda')->referencedEntities() as $paragraph) {
      $items[] = [
        'time' => $this->entityText($paragraph, ['field_time', 'field_agenda_time', 'field_start_time']),
        'task' => $this->entityText($paragraph, ['field_task', 'field_title', 'field_item_title']),
        'type' => $this->entityText($paragraph, ['field_type', 'field_session_type', 'field_category']),
      ];
    }

    return $items;
  }

  /**
   * Gets the total registration count for an event.
   */
  private function getRegistrationCount(NodeInterface $event): int {
    if (!$event->hasField('field_registrations')) {
      return 0;
    }

    $count = 0;
    if (!$event->get('field_registrations')->isEmpty()) {
      $count = $event->get('field_registrations')->count();
    }

    return $count;
  }

  /**
   * Checks if event is free to attend.
   */
  private function isEventFree(NodeInterface $event): bool {
    // Check if there's a field indicating free event or check if registration fee is empty/zero
    if ($event->hasField('field_is_free') && !$event->get('field_is_free')->isEmpty()) {
      return (bool) $event->get('field_is_free')->value;
    }

    $fee = $this->getFieldValue($event, 'field_registration_fee');
    return !is_numeric($fee) || (float) $fee === 0.0;
  }

  /**
   * Gets the registration fee amount.
   */
  private function getRegistrationFee(NodeInterface $event): ?float {
    $fee = $this->getFieldValue($event, 'field_registration_fee');
    if (is_numeric($fee)) {
      return (float) $fee;
    }
    return NULL;
  }

  /**
   * Checks if the event is saved by the current user.
   */
  private function isEventSavedByUser(NodeInterface $event, int $userId): bool {
    // This would typically query a user saved events list or similar
    // For now, returning false - this depends on your data model
    // You might have a field on user profile or a separate saved_events entity
    if ($userId === 0) {
      return FALSE;
    }

    // Placeholder for saved events logic
    return FALSE;
  }

  /**
   * Reads a scalar field value.
   */
  private function getFieldValue(NodeInterface $node, string $fieldName): mixed {
    if (!$node->hasField($fieldName) || $node->get($fieldName)->isEmpty()) {
      return NULL;
    }
    return $node->get($fieldName)->value;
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
   * Returns first non-empty field text from any entity.
   */
  private function entityText(object $entity, array $fieldCandidates): ?string {
    foreach ($fieldCandidates as $fieldName) {
      if (!method_exists($entity, 'hasField') || !$entity->hasField($fieldName) || $entity->get($fieldName)->isEmpty()) {
        continue;
      }
      $value = $entity->get($fieldName)->value ?? NULL;
      if (is_scalar($value) && trim((string) $value) !== '') {
        return trim((string) $value);
      }
    }
    return NULL;
  }

  /**
   * Converts unix timestamps to ISO 8601 format.
   */
  private function toIsoDate(mixed $value): ?string {
    if (!is_numeric($value)) {
      return NULL;
    }
    return date(DATE_ATOM, (int) $value);
  }

  /**
   * Formats unix timestamp as date string (YYYY-MM-DD).
   */
  private function formatDate(mixed $value): ?string {
    if (!is_numeric($value)) {
      return NULL;
    }
    return date('Y-m-d', (int) $value);
  }

  /**
   * Formats unix timestamp as time string (HH:MM).
   */
  private function formatTime(mixed $value): ?string {
    if (!is_numeric($value)) {
      return NULL;
    }
    return date('H:i', (int) $value);
  }

}
