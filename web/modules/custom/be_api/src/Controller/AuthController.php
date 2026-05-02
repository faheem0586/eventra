<?php

declare(strict_types=1);

namespace Drupal\be_api\Controller;

use Drupal\Core\Access\CsrfTokenGenerator;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\user\Entity\User;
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
   * Registers a new user account.
   */
  public function register(Request $request): JsonResponse {
    $payload = json_decode($request->getContent(), TRUE);

    if (!is_array($payload)) {
      return new JsonResponse([
        'message' => 'Invalid request body. JSON expected.',
      ], Response::HTTP_BAD_REQUEST);
    }

    $required = ['full_name', 'email', 'password', 'confirm_password'];
    foreach ($required as $field) {
      if (empty($payload[$field]) || !is_string($payload[$field])) {
        return new JsonResponse([
          'message' => sprintf('%s is required.', ucwords(str_replace('_', ' ', $field))),
        ], Response::HTTP_BAD_REQUEST);
      }
    }

    if ($payload['password'] !== $payload['confirm_password']) {
      return new JsonResponse([
        'message' => 'Password and confirm password do not match.',
      ], Response::HTTP_BAD_REQUEST);
    }

    if (strlen($payload['password']) < 8) {
      return new JsonResponse([
        'message' => 'Password must be at least 8 characters long.',
      ], Response::HTTP_BAD_REQUEST);
    }

    if (!filter_var($payload['email'], FILTER_VALIDATE_EMAIL)) {
      return new JsonResponse([
        'message' => 'Invalid email address.',
      ], Response::HTTP_BAD_REQUEST);
    }

    $existing = $this->userStorage->loadByProperties(['mail' => $payload['email']]);
    if (!empty($existing)) {
      return new JsonResponse([
        'message' => 'A user with that email address already exists.',
      ], Response::HTTP_CONFLICT);
    }

    $account = User::create([
      'name' => $payload['email'],
      'mail' => $payload['email'],
      'status' => 1,
      'pass' => $payload['password'],
      'field_full_name' => $payload['full_name'],
      'field_phone' => $payload['phone_number'] ?? NULL,
      'field_organization' => $payload['organization'] ?? NULL,
    ]);

    try {
      $account->save();
      user_login_finalize($account);

      return new JsonResponse([
        'message' => 'Account created successfully.',
        'user' => $this->buildUserPayload($account),
        'csrf_token' => $this->csrfToken->get('rest'),
      ], Response::HTTP_CREATED);
    }
    catch (\Exception $e) {
      return new JsonResponse([
        'message' => 'Unable to create account.',
        'error' => $e->getMessage(),
      ], Response::HTTP_INTERNAL_SERVER_ERROR);
    }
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
