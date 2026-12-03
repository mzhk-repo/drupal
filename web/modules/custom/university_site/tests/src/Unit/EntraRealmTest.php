<?php

declare(strict_types=1);

namespace Drupal\Tests\university_site\Unit;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
use Drupal\Core\KeyValueStore\KeyValueStoreInterface;
use Drupal\oidc\JsonHttp\JsonHttpClientInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\university_site\Plugin\OpenidConnectRealm\EntraRealm;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * Tests the public Entra realm login contract.
 *
 * @group university_site
 */
final class EntraRealmTest extends UnitTestCase {

  /**
   * A callback without a matching login must fail before token exchange.
   */
  public function testCallbackWithoutLoginIsRejected(): void {
    $key_value = $this->createMock(KeyValueStoreInterface::class);
    $factory = $this->createMock(KeyValueFactoryInterface::class);
    $factory->method('get')->willReturn($key_value);
    $entities = $this->createMock(EntityTypeManagerInterface::class);
    $entities->method('getStorage')->willReturn($this->createMock(EntityStorageInterface::class));
    $http = $this->createMock(JsonHttpClientInterface::class);
    $http->expects($this->never())->method('post');
    $request = Request::create('/oidc/login-redirect');
    $request->setSession(new Session(new MockArraySessionStorage()));
    $requests = new RequestStack();
    $requests->push($request);
    $realm = new EntraRealm([], 'university_entra', [], $factory, $http, $this->createMock(TimeInterface::class), $this->createMock(LoggerInterface::class), $entities, $requests);

    $this->expectException(\RuntimeException::class);
    $realm->getJsonWebTokensForLogin('unmatched-state', 'synthetic-code');
  }

}
