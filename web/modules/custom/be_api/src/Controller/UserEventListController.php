<?php

declare(strict_types=1);

namespace Drupal\be_api\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\node\NodeInterface;
use Drupal\path_alias\AliasManager;
use Drupal\taxonomy\TermStorageInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exposes user-facing event list data for headless frontend consumers.
 */
final class UserEventListController extends ControllerBase {

  public function __construct(
    private readonly EntityStorageInterface $nodeStorage,
    private readonly EntityTypeManagerInterface $entityTypeManagerService,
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
      $container->get('entity_type.manager'),
      $container->get('path_alias.manager'),
      $container->get('file_url_generator'),
      $container->get('current_user'),
    );
  }

  /**
   * Returns a list of published events for users.
   * Supports the optional upcoming flag to return only future events.
   */
  public function list(Request $request): JsonResponse {
    $upcomingOnly = filter_var($request->query->get('upcoming'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === TRUE;

    $query = $this->nodeStorage->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', 'event')
      ->condition('status', 1);

    if ($upcomingOnly) {
      $query->condition('field_start_date_time', time(), '>=');
    }

    $ids = $query
      ->sort('field_start_date_time', 'ASC')
      ->execute();

    return $this->buildEventsResponse($ids);
  }

  /**
   * Builds the standard events list response payload from node ids.
   */
  private function buildEventsResponse(array $ids): JsonResponse {
    if (!$ids) {
      return new JsonResponse(['data' => []]);
    }

    $events = $this->nodeStorage->loadMultiple($ids);
    $data = [];
    foreach ($events as $event) {
      if ($event instanceof NodeInterface) {
        $data[] = $this->buildEventListPayload($event);
      }
    }

    return new JsonResponse(['data' => $data]);
  }

  /**
   * Searches published events using event type, region, and date range.
   */
  public function search(Request $request): JsonResponse {
    $type = $request->query->get('event_type');
    $region = $request->query->get('region');
    $startDate = $request->query->get('start_date');
    $endDate = $request->query->get('end_date');

    if ($startDate && $endDate && strtotime($startDate) > strtotime($endDate)) {
      return new JsonResponse([
        'message' => 'The start_date must be before or equal to end_date.',
      ], Response::HTTP_BAD_REQUEST);
    }

    $query = $this->nodeStorage->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', 'event')
      ->condition('status', 1);

    if ($type) {
      $termId = $this->loadTermIdByNameOrId($type, 'event_type');
      if (!$termId) {
        return new JsonResponse([
          'message' => 'Event type not found.',
        ], Response::HTTP_BAD_REQUEST);
      }
      $query->condition('field_event_type', $termId);
    }

    if ($region) {
      $termId = $this->loadTermIdByNameOrId($region, 'country');
      if (!$termId) {
        return new JsonResponse([
          'message' => 'Region not found.',
        ], Response::HTTP_BAD_REQUEST);
      }
      $query->condition('field_country', $termId);
    }

    if ($startDate) {
      $query->condition('field_start_date_time', strtotime($startDate), '>=');
    }

    if ($endDate) {
      $endTimestamp = strtotime($endDate . ' 23:59:59');
      $query->condition('field_end_date_time', $endTimestamp, '<=');
    }

    $ids = $query->sort('field_start_date_time', 'ASC')->execute();
    return $this->buildEventsResponse($ids);
  }

  /**
   * Returns event category counts.
   */
  public function categoryCounts(): JsonResponse {
    /** @var TermStorageInterface $termStorage */
    $termStorage = $this->entityTypeManagerService->getStorage('taxonomy_term');
    $terms = $termStorage->loadTree('event_category');

    $counts = [];
    foreach ($terms as $term) {
      $count = (int) $this->nodeStorage->getQuery()
        ->accessCheck(TRUE)
        ->condition('type', 'event')
        ->condition('status', 1)
        ->condition('field_event_category', $term->tid)
        ->count()
        ->execute();

      $counts[] = [
        'categoryId' => (int) $term->tid,
        'categoryName' => $term->name,
        'count' => $count,
      ];
    }

    return new JsonResponse(['data' => $counts]);
  }

  /**
   * Returns events for a specific event category.
   */
  public function eventsByCategory(string $category): JsonResponse {
    $termId = $this->loadTermIdByNameOrId($category, 'event_category');
    if (!$termId) {
      return new JsonResponse([
        'message' => 'Event category not found.',
      ], Response::HTTP_NOT_FOUND);
    }

    $ids = $this->nodeStorage->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', 'event')
      ->condition('status', 1)
      ->condition('field_event_category', $termId)
      ->sort('field_start_date_time', 'ASC')
      ->execute();

    return $this->buildEventsResponse($ids);
  }

  /**
   * Loads a taxonomy term ID by name or numeric ID.
   */
  private function loadTermIdByNameOrId(string $value, string $vocabulary): ?int {
    if (ctype_digit($value)) {
      return (int) $value;
    }

    $terms = $this->entityTypeManagerService->getStorage('taxonomy_term')->loadByProperties([
      'name' => $value,
      'vid' => $vocabulary,
    ]);

    if (empty($terms)) {
      return NULL;
    }

    $term = reset($terms);
    return (int) $term->id();
  }

  /**
   * Converts event node to user-facing event list payload.
   */
  private function buildEventListPayload(NodeInterface $event): array {
    $startTimestamp = $this->getFieldValue($event, 'field_start_date_time');
    $endTimestamp = $this->getFieldValue($event, 'field_end_date_time');
    $path = '/node/' . $event->id();
    $alias = $this->aliasManager->getAliasByPath($path);
    $slug = trim($alias !== $path ? $alias : (string) $event->id(), '/');

    return [
      'id' => $slug,
      'type' => 'event--user',
      'attributes' => [
        'title' => $event->label(),
        'startDate' => $this->formatDate($startTimestamp),
        'startTime' => $this->formatTime($startTimestamp),
        'endDate' => $this->formatDate($endTimestamp),
        'endTime' => $this->formatTime($endTimestamp),
        'timestamp' => $this->toIsoDate($startTimestamp),
        'city' => $this->entityTitle($event, 'field_city'),
        'country' => $this->entityTitle($event, 'field_country'),
        'registrationCount' => $this->getRegistrationCount($event),
        'category' => $this->fieldText($event, 'field_category'),
        'format' => $this->fieldText($event, 'field_format'),
        'venue' => $this->fieldText($event, 'field_venue'),
      ],
      'links' => [
        'registerNow' => '/events/' . $slug . '/register',
      ],
    ];
  }

  /**
   * Gets the total registration count for an event.
   */
  private function getRegistrationCount(NodeInterface $event): int {
    // This counts the number of registration nodes linked to this event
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
