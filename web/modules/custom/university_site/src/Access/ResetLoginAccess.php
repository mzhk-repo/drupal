<?php

declare(strict_types=1);

namespace Drupal\university_site\Access;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;

/**
 * Restricts one-time login links to the emergency account.
 */
final class ResetLoginAccess {

  /**
   * Checks the account specified by the reset-login route.
   */
  public function access(string $uid): AccessResultInterface {
    return ($uid === '1' ? AccessResult::allowed() : AccessResult::forbidden())
      ->addCacheContexts(['url.path']);
  }

}
