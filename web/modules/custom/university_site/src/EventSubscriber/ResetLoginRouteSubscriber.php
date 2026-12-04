<?php

declare(strict_types=1);

namespace Drupal\university_site\EventSubscriber;

use Drupal\Core\Routing\RouteSubscriberBase;
use Symfony\Component\Routing\RouteCollection;

/**
 * Adds an account restriction to the one-time login route.
 */
final class ResetLoginRouteSubscriber extends RouteSubscriberBase {

  /**
   * {@inheritdoc}
   */
  protected function alterRoutes(RouteCollection $collection): void {
    if ($route = $collection->get('user.reset.login')) {
      $route->setRequirement('_custom_access', '\\Drupal\\university_site\\Access\\ResetLoginAccess::access');
    }
  }

}
