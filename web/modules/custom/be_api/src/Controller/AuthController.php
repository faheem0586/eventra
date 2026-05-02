<?php

declare(strict_types=1);

namespace Drupal\be_api\Controller;

use Drupal\Core\Access\CsrfTokenGenerator;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\user\UserAuthInterface;
use Drupal\user\UserInterface;
use Drupal\user\UserStorageInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Handles API authentication endpoints for decoupled applications.
 */
final class AuthController extends ControllerBase {

  public function __construct(
    private readonly UserAuthInterface $userAuth,
    private readonly UserStorageInterface $userStorage,
    private readonly AccountProxyInterface $currentUserAccount,
    private readonly CsrfTokenGenerator $csrfToken
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('user.auth'),
      $container->get('entity_type.manager')->getStorage('user'),
      $container->get('current_user'),
      $container->get('csrf_token')
    );
  }

  /**
   * Authenticates the user and starts a Drupal session.
   */
  public function login(Request $request): JsonResponse {
    $payload = json_decode($request->getContent(), TRUE);

    if (!is_array($payload) || empty($payload['username']) || empty($payload['password'])) {
      return new JsonResponse([
        'message' => 'username and password are required.',
      ], Response::HTTP_BAD_REQUEST);
    }

    $uid = $this->userAuth->authenticate($payload['username'], $payload['password']);
    if (!$uid) {
      return new JsonResponse([
        'message' => 'Invalid credentials.',
      ], Response::HTTP_UNAUTHORIZED);
    }

    $account = $this->userStorage->load($uid);
    if (!$account instanceof UserInterface || !$account->isActive()) {
      return new JsonResponse([
        'message' => 'User account is blocked.',
      ], Response::HTTP_FORBIDDEN);
    }

    user_login_finalize($account);

    return new JsonResponse([
      'message' => 'Login successful.',
      'user' => $this->buildUserPayload($account),
      // Use this token for write requests with cookie auth.
      'csrf_token' => $this->csrfToken->get('rest'),
    ]);
  }

  /**
   * Ends the Drupal session.
   */
  public function logout(): JsonResponse {
    user_logout();

    return new JsonResponse([
      'message' => 'Logout successful.',
    ]);
  }

  /**
   * Returns the currently authenticated user.
   */
  public function me(): JsonResponse {
    if ($this->currentUserAccount->isAnonymous()) {
      return new JsonResponse([
        'authenticated' => FALSE,
        'user' => NULL,
      ], Response::HTTP_UNAUTHORIZED);
    }

    $account = $this->userStorage->load($this->currentUserAccount->id());
    if (!$account instanceof UserInterface) {
      return new JsonResponse([
        'authenticated' => FALSE,
        'user' => NULL,
      ], Response::HTTP_UNAUTHORIZED);
    }

    return new JsonResponse([
      'authenticated' => TRUE,
      'user' => $this->buildUserPayload($account),
    ]);
  }

  /**
   * Builds safe user data for frontend apps.
   */
  private function buildUserPayload(UserInterface $account): array {
    $roles = array_values(array_filter(
      $account->getRoles(),
      static fn (string $role): bool => $role !== 'authenticated'
    ));

    return [
      'uid' => (int) $account->id(),
      'username' => $account->getAccountName(),
      'email' => $account->getEmail(),
      'display_name' => $account->getDisplayName(),
      'roles' => $roles,
      'is_admin' => in_array('administrator', $roles, TRUE),
    ];
  }

}
