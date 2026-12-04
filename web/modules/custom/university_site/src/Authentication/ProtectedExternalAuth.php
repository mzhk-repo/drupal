<?php

declare(strict_types=1);

namespace Drupal\university_site\Authentication;

use Drupal\externalauth\ExternalAuthInterface;
use Drupal\user\UserInterface;

/**
 * Prevents OIDC from linking existing local accounts.
 */
final class ProtectedExternalAuth implements ExternalAuthInterface {

  /**
   * Constructs the external authentication guard.
   */
  public function __construct(private readonly ExternalAuthInterface $inner) {}

  /**
   * {@inheritdoc}
   */
  public function load(string $authname, string $provider) {
    return $this->inner->load($authname, $provider);
  }

  /**
   * {@inheritdoc}
   */
  public function login(string $authname, string $provider) {
    return $this->inner->login($authname, $provider);
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<mixed> $account_data
   */
  public function register(string $authname, string $provider, array $account_data = [], $authmap_data = NULL) {
    return $this->inner->register($authname, $provider, $account_data, $authmap_data);
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<mixed> $account_data
   */
  public function loginRegister(string $authname, string $provider, array $account_data = [], $authmap_data = NULL) {
    return $this->inner->loginRegister($authname, $provider, $account_data, $authmap_data);
  }

  /**
   * {@inheritdoc}
   */
  public function userLoginFinalize(UserInterface $account, string $authname, string $provider): UserInterface {
    if ((string) $account->id() === '1') {
      throw new \RuntimeException('External login for the emergency account is forbidden.');
    }
    return $this->inner->userLoginFinalize($account, $authname, $provider);
  }

  /**
   * {@inheritdoc}
   */
  public function linkExistingAccount(string $authname, string $provider, UserInterface $account, $authmap_data = NULL) {
    if (str_starts_with($provider, 'oidc:')) {
      throw new \RuntimeException('Linking existing accounts through OIDC is forbidden.');
    }
    return $this->inner->linkExistingAccount($authname, $provider, $account, $authmap_data);
  }

}
