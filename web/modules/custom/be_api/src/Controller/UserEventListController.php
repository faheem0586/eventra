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
 * Exposes user-facing event list data for headless frontend consumers.
 */
final class UserEventListController extends ControllerBase {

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
   * Returns a list of published events for users.
   */
  public function list(): JsonResponse {
    $ids = $this->nodeStorage->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', 'event')
      ->condition('status', 1)
      ->sort('field_start_date_time', 'ASC')
      ->execute();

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
