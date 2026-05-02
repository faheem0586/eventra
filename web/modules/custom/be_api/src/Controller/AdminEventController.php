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
 * Exposes admin event data for headless frontend consumers.
 */
final class AdminEventController extends ControllerBase {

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
   * Returns a list of published events.
   */
  public function list(): JsonResponse {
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

    $ids = $this->nodeStorage->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', 'event')
      ->condition('status', 1)
      ->sort('created', 'DESC')
      ->execute();

    if (!$ids) {
      return new JsonResponse(['data' => []]);
    }

    $events = $this->nodeStorage->loadMultiple($ids);
    $data = [];
    foreach ($events as $event) {
      if ($event instanceof NodeInterface) {
        $data[] = $this->buildEventPayload($event);
      }
    }

    return new JsonResponse(['data' => $data]);
  }

  /**
   * Returns one event by node id or URL slug.
   */
  public function detail(string $event_id): JsonResponse {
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

    $event = ctype_digit($event_id)
      ? $this->loadEventByNid((int) $event_id)
      : $this->loadEventBySlug($event_id);

    if (!$event instanceof NodeInterface) {
      return new JsonResponse([
        'message' => 'Event not found.',
      ], Response::HTTP_NOT_FOUND);
    }

    return new JsonResponse([
      'data' => $this->buildEventPayload($event),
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
   * Converts event node to requested custom API payload.
   */
  private function buildEventPayload(NodeInterface $event): array {
    $statusRaw = (bool) ($this->getFieldValue($event, 'field_status') ?? FALSE);
    $capacity = $this->getFieldValue($event, 'field_capacity');
    $startTimestamp = $this->getFieldValue($event, 'field_start_date_time');
    $endTimestamp = $this->getFieldValue($event, 'field_end_date_time');
    $path = '/node/' . $event->id();
    $alias = $this->aliasManager->getAliasByPath($path);
    $slug = trim($alias !== $path ? $alias : (string) $event->id(), '/');

    return [
      'id' => $slug,
      'type' => 'event--external',
      'attributes' => [
        'title' => $event->label(),
        'description' => $this->fieldText($event, 'field_about_event'),
        'status' => $statusRaw ? 'active' : 'inactive',
        'organization' => [
          'name' => $this->entityTitle($event, 'field_organizer'),
          'email' => NULL,
          'phone' => NULL,
          'website' => NULL,
        ],
        'dates' => [
          'start' => $this->toIsoDate($startTimestamp),
          'end' => $this->toIsoDate($endTimestamp),
          'timezone' => $this->fieldText($event, 'field_timezone'),
        ],
        'location' => [
          'venue' => $this->fieldText($event, 'field_venue'),
          'city' => $this->entityTitle($event, 'field_city'),
          'country' => $this->entityTitle($event, 'field_country'),
        ],
        'registration' => [
          'capacity' => is_numeric($capacity) ? (int) $capacity : NULL,
          'total_registrations' => NULL,
          'confirmed_registrations' => NULL,
          'pending_approvals' => NULL,
          'fill_rate' => NULL,
        ],
        'financials' => [
          'revenue' => NULL,
          'currency' => NULL,
        ],
      ],
      'relationships' => [
        'agenda' => $this->buildAgenda($event),
        'speakers' => $this->buildSpeakers($event),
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
   * Maps speaker nodes to API items.
   */
  private function buildSpeakers(NodeInterface $event): array {
    if (!$event->hasField('field_featured_speakers') || $event->get('field_featured_speakers')->isEmpty()) {
      return [];
    }

    $items = [];
    foreach ($event->get('field_featured_speakers')->referencedEntities() as $speaker) {
      $items[] = [
        'name' => $speaker->label(),
        'role' => $this->entityText($speaker, ['field_role', 'field_designation']),
        'organization' => $this->entityText($speaker, ['field_organization', 'field_company']),
        'image' => $this->entityImagePath($speaker, ['field_image', 'field_photo', 'field_profile_image']),
      ];
    }

    return $items;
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
   * Returns first image URL path from common image field names.
   */
  private function entityImagePath(object $entity, array $fieldCandidates): ?string {
    foreach ($fieldCandidates as $fieldName) {
      if (!method_exists($entity, 'hasField') || !$entity->hasField($fieldName) || $entity->get($fieldName)->isEmpty()) {
        continue;
      }
      $file = $entity->get($fieldName)->entity;
      if ($file && method_exists($file, 'getFileUri')) {
        $uri = $file->getFileUri();
        if (is_string($uri) && $uri !== '') {
          return $this->fileUrlGenerator->generateString($uri);
        }
      }
    }
    return NULL;
  }

  /**
   * Converts unix timestamps to ISO 8601.
   */
  private function toIsoDate(mixed $value): ?string {
    if (!is_numeric($value)) {
      return NULL;
    }
    return date(DATE_ATOM, (int) $value);
  }

  /**
   * Role gate for admin event APIs.
   */
  private function isAdminOrContentEditor(): bool {
    $roles = $this->currentUserAccount->getRoles();
    return in_array('administrator', $roles, TRUE) || in_array('content_editor', $roles, TRUE);
  }

}
