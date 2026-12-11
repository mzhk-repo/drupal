<?php

declare(strict_types=1);

namespace Drupal\university_site\Authentication;

use Drupal\externalauth\AuthmapInterface;
use Drupal\user\UserInterface;

/**
 * Prevents external identities from authenticating the emergency account.
 */
final class ProtectedAuthmap implements AuthmapInterface {

  /**
   * Constructs the mapping guard.
   */
  public function __construct(private readonly AuthmapInterface $inner) {}

  /**
   * {@inheritdoc}
   *
   * @return mixed
   *   The wrapped service result.
   */
  public function save(UserInterface $account, string $provider, string $authname, $data = NULL) {
    if ((string) $account->id() === '1') {
      throw new \RuntimeException('External mapping for the emergency account is forbidden.');
    }
    if (in_array($account->getAccountName(), ['ui-content-editor', 'ui-news-editor', 'ui-news-author'], TRUE)) {
      throw new \RuntimeException('External mapping for staging test accounts is forbidden.');
    }
    return $this->inner->save($account, $provider, $authname, $data);
  }

  /**
   * {@inheritdoc}
   */
  public function getUid(string $authname, string $provider) {
    $uid = $this->inner->getUid($authname, $provider);
    if ((string) $uid === '1') {
      throw new \RuntimeException('External mapping for the emergency account is forbidden.');
    }
    return $uid;
  }

  /**
   * {@inheritdoc}
   */
  public function get(int $uid, string $provider) {
    return $this->inner->get($uid, $provider);
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>|false
   *   Stored mapping data, if present.
   */
  public function getAuthData(int $uid, string $provider) {
    return $this->inner->getAuthData($uid, $provider);
  }

  /**
   * {@inheritdoc}
   *
   * @return array<mixed>
   *   The user's mappings.
   */
  public function getAll(int $uid): array {
    return $this->inner->getAll($uid);
  }

  /**
   * {@inheritdoc}
   *
   * @return mixed
   *   The wrapped service result.
   */
  public function delete(int $uid, ?string $provider = NULL) {
    return $this->inner->delete($uid, $provider);
  }

  /**
   * {@inheritdoc}
   *
   * @return mixed
   *   The wrapped service result.
   */
  public function deleteProvider(string $provider) {
    return $this->inner->deleteProvider($provider);
  }

}
