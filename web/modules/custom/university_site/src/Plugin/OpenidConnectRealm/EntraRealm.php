<?php

declare(strict_types=1);

namespace Drupal\university_site\Plugin\OpenidConnectRealm;

use Drupal\oidc\Plugin\OpenidConnectRealm\GenericOpenidConnectRealm;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Entra realm for the university portal.
 *
 * @OpenidConnectRealm(
 *   id = "university_entra",
 *   name = @Translation("University Entra")
 * )
 */
class EntraRealm extends GenericOpenidConnectRealm {

  /**
   * A callback must be tied to an outstanding login transaction.
   */
  public function getJsonWebTokensForLogin($state, $code) {
    throw new \RuntimeException('No matching login transaction.');
  }

}
