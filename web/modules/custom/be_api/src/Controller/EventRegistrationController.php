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
 * Handles event registration for users.
 */
final class EventRegistrationController extends ControllerBase {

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
   * Register a user for an event.
   */
  public function register(Request $request, string $event_id): JsonResponse {
    // Check if user is logged in
    if ($this->currentUserAccount->isAnonymous()) {
      return new JsonResponse([
        'message' => 'Authentication required. Please log in to register for events.',
        'redirect' => '/login',
      ], Response::HTTP_UNAUTHORIZED);
    }

    // Get and validate event
    $event = $this->loadEvent($event_id);
    if (!$event instanceof NodeInterface) {
      return new JsonResponse([
        'message' => 'Event not found.',
      ], Response::HTTP_NOT_FOUND);
    }

    // Get JSON request body
    $data = json_decode($request->getContent(), TRUE);
    if (!$data) {
      return new JsonResponse([
        'message' => 'Invalid request body. JSON expected.',
      ], Response::HTTP_BAD_REQUEST);
    }

    // Validate required fields
    $errors = $this->validateRegistrationData($data);
    if (!empty($errors)) {
      return new JsonResponse([
        'message' => 'Validation errors.',
        'errors' => $errors,
      ], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    try {
      // Create event registration node
      $registration = $this->nodeStorage->create([
        'type' => 'event_registration',
        'title' => $data['full_name'] . ' - ' . $event->label(),
        'field_user' => $this->currentUserAccount->id(),
        'field_event' => $event->id(),
        'field_full_name' => $data['full_name'],
        'field_email' => $data['email'],
        'field_company_name' => $data['company_name'] ?? NULL,
        'field_job_title' => $data['job_title'] ?? NULL,
        'field_attendee_type' => $data['attendee_type'] ?? 'listener',
        'field_notes' => $data['notes'] ?? NULL,
        'field_registration_status' => 'pending',
        'status' => 1,
      ]);

      $registration->save();

      return new JsonResponse([
        'message' => 'Registration successful. Pending admin approval.',
        'data' => [
          'registrationId' => $registration->id(),
          'eventId' => $event->id(),
          'status' => 'pending',
          'registeredAt' => date(DATE_ATOM, $registration->getCreatedTime()),
        ],
      ], Response::HTTP_CREATED);
    } catch (\Exception $e) {
      return new JsonResponse([
        'message' => 'Failed to create registration.',
        'error' => $e->getMessage(),
      ], Response::HTTP_INTERNAL_SERVER_ERROR);
    }
  }

  /**
   * Loads an event by node id or URL slug.
   */
  private function loadEvent(string $event_id): ?NodeInterface {
    if (ctype_digit($event_id)) {
      $node = $this->nodeStorage->load((int) $event_id);
    } else {
      // Try to load by slug
      $aliasManager = $this->container->get('path_alias.manager');
      $candidate = '/' . trim($event_id, '/');
      $path = $aliasManager->getPathByAlias($candidate);
      if (!preg_match('/^\/node\/(\d+)$/', $path, $matches)) {
        return NULL;
      }
      $node = $this->nodeStorage->load((int) $matches[1]);
    }

    if (!$node instanceof NodeInterface || $node->bundle() !== 'event') {
      return NULL;
    }

    return $node;
  }

  /**
   * Validates registration form data.
   */
  private function validateRegistrationData(array $data): array {
    $errors = [];

    // Validate required fields
    if (empty($data['full_name'])) {
      $errors['full_name'] = 'Full name is required.';
    } elseif (strlen($data['full_name']) > 255) {
      $errors['full_name'] = 'Full name cannot exceed 255 characters.';
    }

    if (empty($data['email'])) {
      $errors['email'] = 'Email is required.';
    } elseif (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
      $errors['email'] = 'Invalid email format.';
    }

    // Validate optional fields
    if (isset($data['company_name']) && strlen($data['company_name']) > 255) {
      $errors['company_name'] = 'Company name cannot exceed 255 characters.';
    }

    if (isset($data['job_title']) && strlen($data['job_title']) > 255) {
      $errors['job_title'] = 'Job title cannot exceed 255 characters.';
    }

    // Validate attendee type
    if (isset($data['attendee_type'])) {
      $validTypes = ['speaker', 'listener'];
      if (!in_array($data['attendee_type'], $validTypes, TRUE)) {
        $errors['attendee_type'] = 'Invalid attendee type. Must be "speaker" or "listener".';
      }
    }

    return $errors;
  }

}
