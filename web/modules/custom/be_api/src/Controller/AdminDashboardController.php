<?php

declare(strict_types=1);

namespace Drupal\be_api\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\node\NodeInterface;
use Drupal\user\UserInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Provides an admin dashboard summary API for headless frontend.
 */
final class AdminDashboardController extends ControllerBase {

  public function __construct(
    private readonly EntityStorageInterface $nodeStorage,
    private readonly EntityStorageInterface $userStorage,
    private readonly AccountProxyInterface $currentUserAccount,
    private readonly FileUrlGeneratorInterface $fileUrlGenerator,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    $entityTypeManager = $container->get('entity_type.manager');

    return new self(
      $entityTypeManager->getStorage('node'),
      $entityTypeManager->getStorage('user'),
      $container->get('current_user'),
      $container->get('file_url_generator'),
    );
  }

  /**
   * Returns dashboard summary in frontend-specific shape.
   */
  public function summary(): JsonResponse {
    if ($this->currentUserAccount->isAnonymous()) {
      return new JsonResponse([
        'message' => 'Authentication required.',
      ], Response::HTTP_UNAUTHORIZED);
    }

    $eventNodes = $this->loadEvents();
    $currentUser = $this->loadCurrentUser();

    if (!$this->isAdminOrContentEditor()) {
      return new JsonResponse([
        'message' => 'Invalid Access',
      ], Response::HTTP_FORBIDDEN);
    }

    return new JsonResponse([
      'data' => [
        'id' => 'admin-dashboard-summary',
        'type' => 'dashboard--summary',
        'attributes' => [
          'welcome_message' => 'Welcome Back, Admin',
          'user_context' => $this->buildUserContext($currentUser),
          'counters' => $this->buildCounters($eventNodes),
          'registration_trends' => $this->buildRegistrationTrends(),
          'quick_actions' => $this->buildQuickActions(),
        ],
        'relationships' => [
          'pending_approvals' => $this->buildPendingApprovals(),
          'upcoming_events' => $this->buildUpcomingEvents($eventNodes),
          'recent_registrations' => $this->buildRecentRegistrations(),
        ],
      ],
    ]);
  }

  /**
   * Load all published event nodes sorted newest first.
   *
   * @return \Drupal\node\NodeInterface[]
   *   Event nodes.
   */
  private function loadEvents(): array {
    $ids = $this->nodeStorage->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', 'event')
      ->condition('status', 1)
      ->sort('field_start_date_time', 'ASC')
      ->execute();

    if (!$ids) {
      return [];
    }

    $nodes = $this->nodeStorage->loadMultiple($ids);
    return array_values(array_filter(
      $nodes,
      static fn (mixed $node): bool => $node instanceof NodeInterface
    ));
  }

  /**
   * Load current authenticated user entity.
   */
  private function loadCurrentUser(): ?UserInterface {
    if ($this->currentUserAccount->isAnonymous()) {
      return NULL;
    }

    $user = $this->userStorage->load($this->currentUserAccount->id());
    return $user instanceof UserInterface ? $user : NULL;
  }

  /**
   * Build dashboard user context.
   */
  private function buildUserContext(?UserInterface $user): array {
    if (!$user instanceof UserInterface) {
      return [
        'name' => 'Admin',
        'role' => 'Super Admin',
        'avatar' => '/media/profiles/roger.jpg',
      ];
    }

    $roles = array_values(array_filter(
      $user->getRoles(),
      static fn (string $role): bool => $role !== 'authenticated'
    ));
    $role = !empty($roles) ? ucwords(str_replace('_', ' ', $roles[0])) : 'Admin';

    return [
      'name' => $user->getDisplayName(),
      'role' => $role,
      'avatar' => $this->buildUserAvatar($user) ?? '/media/profiles/roger.jpg',
    ];
  }

  /**
   * Builds counters using available event data and sensible defaults.
   */
  private function buildCounters(array $eventNodes): array {
    $totalEvents = count($eventNodes);
    $activeEvents = 0;
    $totalRegistrations = 0;
    $pendingApprovals = 156;

    foreach ($eventNodes as $event) {
      $status = $this->nodeFieldValue($event, 'field_status');
      if ((bool) $status) {
        $activeEvents++;
      }
      $capacity = $this->nodeFieldValue($event, 'field_capacity');
      if (is_numeric($capacity)) {
        $totalRegistrations += (int) $capacity;
      }
    }

    return [
      'total_events' => $totalEvents,
      'total_registrations' => $totalRegistrations,
      'active_events' => $activeEvents,
      'pending_approvals' => $pendingApprovals,
    ];
  }

  /**
   * Static trend series until registration entities are introduced.
   */
  private function buildRegistrationTrends(): array {
    return [
      ['month' => 'Jul', 'value' => 450],
      ['month' => 'Aug', 'value' => 1400],
      ['month' => 'Sep', 'value' => 950],
      ['month' => 'Oct', 'value' => 2100],
      ['month' => 'Nov', 'value' => 1850],
      ['month' => 'Dec', 'value' => 3400],
      ['month' => 'Jan', 'value' => 2200],
      ['month' => 'Feb', 'value' => 900],
      ['month' => 'Mar', 'value' => 2400],
      ['month' => 'Apr', 'value' => 1100],
      ['month' => 'May', 'value' => 2750],
      ['month' => 'Jun', 'value' => 2600],
    ];
  }

  /**
   * Returns static quick actions for dashboard cards.
   */
  private function buildQuickActions(): array {
    return [
      [
        'id' => 'new_internal',
        'label' => 'Create New Internal Event',
        'type' => 'primary',
      ],
      [
        'id' => 'new_external',
        'label' => 'Create External Event',
        'type' => 'secondary',
      ],
      [
        'id' => 'qr_codes',
        'label' => 'View QR Codes',
        'type' => 'utility',
      ],
    ];
  }

  /**
   * Placeholder approval rows until registration workflow is added.
   */
  private function buildPendingApprovals(): array {
    return [
      [
        'id' => 'reg-9921',
        'attendee' => 'Ann Saris',
        'email' => 'annsaris@gmail.com',
        'event' => 'International Day of Peace',
        'submitted' => '2026-04-28T14:20:00Z',
        'time_ago' => '5 min ago',
      ],
      [
        'id' => 'reg-9922',
        'attendee' => 'John Doe',
        'email' => 'j.doe@example.com',
        'event' => 'Global Tech Summit 2026',
        'submitted' => '2026-04-28T15:10:00Z',
        'time_ago' => '1 hour ago',
      ],
    ];
  }

  /**
   * Build upcoming event cards from first two future events.
   */
  private function buildUpcomingEvents(array $eventNodes): array {
    $items = [];

    foreach (array_slice($eventNodes, 0, 2) as $index => $event) {
      $start = $this->nodeFieldValue($event, 'field_start_date_time');
      $city = $this->referencedLabel($event, 'field_city');
      $country = $this->referencedLabel($event, 'field_country');
      $capacity = $this->nodeFieldValue($event, 'field_capacity');
      $status = (bool) ($this->nodeFieldValue($event, 'field_status') ?? FALSE);

      $items[] = [
        'id' => 'event-' . ($index + 1),
        'title' => $event->label(),
        'date' => is_numeric($start) ? gmdate('Y-m-d', (int) $start) : NULL,
        'location' => trim(implode(', ', array_filter([$city, $country]))),
        'attendees' => is_numeric($capacity) ? (int) $capacity : 0,
        'status' => $status ? 'active' : 'inactive',
      ];
    }

    // Keep contract stable for frontend when no events exist.
    if (empty($items)) {
      return [
        [
          'id' => 'event-1',
          'title' => 'Global Tech Summit 2026',
          'date' => '2026-05-14',
          'location' => 'Dubai, UAE',
          'attendees' => 1240,
          'status' => 'active',
        ],
        [
          'id' => 'event-2',
          'title' => 'International Day of Peace',
          'date' => '2026-05-14',
          'location' => 'Dubai, UAE',
          'attendees' => 1240,
          'status' => 'active',
        ],
      ];
    }

    return $items;
  }

  /**
   * Placeholder recent registrations until registration entity is added.
   */
  private function buildRecentRegistrations(): array {
    return [
      [
        'attendee' => 'Ann Saris',
        'email' => 'annsaris@gmail.com',
        'event' => 'Global Tech Summit 2026',
        'time_ago' => '5 min ago',
        'status' => 'confirmed',
      ],
    ];
  }

  /**
   * Get scalar value from node field.
   */
  private function nodeFieldValue(NodeInterface $node, string $fieldName): mixed {
    if (!$node->hasField($fieldName) || $node->get($fieldName)->isEmpty()) {
      return NULL;
    }
    return $node->get($fieldName)->value;
  }

  /**
   * Get referenced entity label from node field.
   */
  private function referencedLabel(NodeInterface $node, string $fieldName): ?string {
    if (!$node->hasField($fieldName) || $node->get($fieldName)->isEmpty()) {
      return NULL;
    }

    $entity = $node->get($fieldName)->entity;
    return $entity ? $entity->label() : NULL;
  }

  /**
   * Build user avatar path if picture exists.
   */
  private function buildUserAvatar(UserInterface $user): ?string {
    if (!$user->hasField('user_picture') || $user->get('user_picture')->isEmpty()) {
      return NULL;
    }

    $file = $user->get('user_picture')->entity;
    if (!$file || !method_exists($file, 'getFileUri')) {
      return NULL;
    }

    $uri = $file->getFileUri();
    if (!is_string($uri) || $uri === '') {
      return NULL;
    }

    return $this->fileUrlGenerator->generateString($uri);
  }

  /**
   * Role gate for admin dashboard API.
   */
  private function isAdminOrContentEditor(): bool {
    $roles = $this->currentUserAccount->getRoles();
    return in_array('administrator', $roles, TRUE) || in_array('content_editor', $roles, TRUE);
  }

}
