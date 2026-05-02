<?php

declare(strict_types=1);

namespace Drupal\be_api\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\user\UserInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Provides a basic user dashboard API for headless frontend.
 */
final class UserDashboardController extends ControllerBase {

  public function __construct(
    private readonly AccountProxyInterface $currentUserAccount,
    private readonly EntityStorageInterface $userStorage,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('current_user'),
      $container->get('entity_type.manager')->getStorage('user'),
    );
  }

  /**
   * Returns dashboard summary for authenticated user panel.
   */
  public function summary(): JsonResponse {
    if ($this->currentUserAccount->isAnonymous()) {
      return new JsonResponse([
        'message' => 'Authentication required.',
      ], Response::HTTP_UNAUTHORIZED);
    }

    $user = $this->userStorage->load($this->currentUserAccount->id());
    if (!$user instanceof UserInterface) {
      return new JsonResponse([
        'message' => 'User not found.',
      ], Response::HTTP_NOT_FOUND);
    }

    return new JsonResponse([
      'data' => [
        'id' => 'user-dashboard-summary',
        'type' => 'dashboard--user-summary',
        'attributes' => [
          'welcome_message' => 'Welcome back',
          'user' => [
            'uid' => (int) $user->id(),
            'username' => $user->getAccountName(),
            'display_name' => $user->getDisplayName(),
            'email' => $user->getEmail(),
            'roles' => $user->getRoles(),
          ],
        ],
      ],
    ]);
  }

}
