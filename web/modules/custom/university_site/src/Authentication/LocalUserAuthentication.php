<?php

declare(strict_types=1);

namespace Drupal\university_site\Authentication;

use Drupal\Core\Site\Settings;
use Drupal\user\UserAuthenticationInterface;
use Drupal\user\UserAuthInterface;
use Drupal\user\UserInterface;

/**
 * Restricts local password authentication to the emergency account.
 */
final class LocalUserAuthentication implements UserAuthenticationInterface, UserAuthInterface {

  /**
   * Constructs the authentication guard.
   */
  public function __construct(private readonly UserAuthenticationInterface $inner) {}

  /**
   * {@inheritdoc}
   */
  public function lookupAccount($identifier): UserInterface|false {
    return $this->inner->lookupAccount($identifier);
  }

  /**
   * {@inheritdoc}
   */
  public function authenticateAccount(UserInterface $account, #[\SensitiveParameter] string $password): bool {
    return ((string) $account->id() === '1' || Settings::get('university_staging_local_login', FALSE) === TRUE)
      && $this->inner->authenticateAccount($account, $password);
  }

  /**
   * {@inheritdoc}
   */
  public function authenticate($username, #[\SensitiveParameter] $password) {
    $account = $this->lookupAccount($username);
    return $account && $this->authenticateAccount($account, $password) ? (int) $account->id() : FALSE;
  }

}
