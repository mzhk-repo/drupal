<?php

declare(strict_types=1);

namespace Drupal\Tests\university_site\Unit;

use Drupal\oidc\OpenidConnectSessionInterface;
use Drupal\Core\Routing\RouteBuildEvent;
use Drupal\Tests\UnitTestCase;
use Drupal\university_site\Access\OidcRealmAccess;
use Drupal\university_site\EventSubscriber\OidcRouteSubscriber;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * Tests the accepted realm for the OIDC callback.
 */
#[Group('university_site')]
final class OidcRealmAccessTest extends UnitTestCase {

  /**
   * Reject callbacks for any other realm or an absent realm.
   */
  public function testOnlyEntraRealmCallbackIsAllowed(): void {
    $session = $this->createMock(OpenidConnectSessionInterface::class);
    $session->method('getRealmPluginId')->willReturnOnConsecutiveCalls('university_entra', 'generic:test', NULL);
    $access = new OidcRealmAccess($session);
    self::assertTrue($access->callback()->isAllowed());
    self::assertTrue($access->callback()->isForbidden());
    self::assertTrue($access->callback()->isForbidden());
  }

  /**
   * Both login and callback routes retain their other access requirements.
   */
  public function testRoutesRequireTheEntraRealm(): void {
    $routes = new RouteCollection();
    $login = new Route('/oidc/login/{realm}', [], ['realm' => '.+', '_user_is_logged_in' => 'FALSE']);
    $callback = new Route('/oidc/login-redirect', [], ['_oidc_openid_connect_redirect' => 'TRUE']);
    $routes->add('oidc.openid_connect.login', $login);
    $routes->add('oidc.openid_connect.login_redirect', $callback);
    (new OidcRouteSubscriber())->onAlterRoutes(new RouteBuildEvent($routes));
    self::assertSame('university_entra', $login->getRequirement('realm'));
    self::assertSame('FALSE', $login->getRequirement('_user_is_logged_in'));
    self::assertSame('university_site.oidc_realm_access:callback', $callback->getRequirement('_custom_access'));
    self::assertSame('TRUE', $callback->getRequirement('_oidc_openid_connect_redirect'));
  }

}
