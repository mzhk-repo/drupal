<?php

declare(strict_types=1);

namespace Drupal\university_site\EventSubscriber;

use Drupal\Core\Routing\RouteSubscriberBase;
use Symfony\Component\Routing\RouteCollection;

/**
 * Restricts OIDC login and callback routes to the Entra realm.
 */
final class OidcRouteSubscriber extends RouteSubscriberBase {

  /**
   * {@inheritdoc}
   */
  protected function alterRoutes(RouteCollection $collection): void {
    if ($route = $collection->get('oidc.openid_connect.login')) {
      $route->setRequirement('realm', 'university_entra');
    }
    if ($route = $collection->get('oidc.openid_connect.login_redirect')) {
      $route->setRequirement('_custom_access', 'university_site.oidc_realm_access:callback');
    }
  }

}
