<?php

declare(strict_types=1);

namespace Drupal\university_site\Access;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\oidc\OpenidConnectSessionInterface;

/**
 * Restricts OIDC callbacks to the university Entra realm.
 */
final class OidcRealmAccess {

  /**
   * Constructs the realm access check.
   */
  public function __construct(private readonly OpenidConnectSessionInterface $session) {}

  /**
   * Checks the realm stored in the current OIDC session.
   */
  public function callback(): AccessResultInterface {
    return ($this->session->getRealmPluginId() === 'university_entra' ? AccessResult::allowed() : AccessResult::forbidden())
      ->setCacheMaxAge(0);
  }

}
