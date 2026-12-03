<?php

declare(strict_types=1);

namespace Drupal\Tests\university_site\Unit;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\GeneratedUrl;
use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
use Drupal\Core\KeyValueStore\KeyValueStoreInterface;
use Drupal\Core\Url;
use Drupal\oidc\JsonHttp\JsonHttpClientInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\university_site\Plugin\OpenidConnectRealm\EntraRealm;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * Tests the public Entra realm login contract.
 */
#[Group('university_site')]
final class EntraRealmTest extends UnitTestCase {

  /**
   * An authorization request without a session must fail closed.
   */
  public function testLoginWithoutSessionIsRejected(): void {
    $factory = $this->createMock(KeyValueFactoryInterface::class);
    $factory->method('get')->willReturn($this->createMock(KeyValueStoreInterface::class));
    $entities = $this->createMock(EntityTypeManagerInterface::class);
    $entities->method('getStorage')->willReturn($this->createMock(EntityStorageInterface::class));
    $http = $this->createMock(JsonHttpClientInterface::class);
    $http->expects($this->never())->method('get');
    $requests = new RequestStack();
    $requests->push(Request::create('/oidc/login/university_entra'));
    $realm = new EntraRealm([], 'university_entra', [], $factory, $http, $this->createMock(TimeInterface::class), $this->createMock(LoggerInterface::class), $entities, $requests);
    $this->expectException(\RuntimeException::class);
    $realm->getLoginUrl('synthetic-state', $this->createMock(Url::class));
  }

  /**
   * A login request must bind a nonce and S256 challenge to the session.
   */
  public function testLoginUsesNonceAndPkce(): void {
    $key_value = $this->createMock(KeyValueStoreInterface::class);
    $key_value->method('get')->willReturn([
      '_url' => 'https://login.example.test/discovery',
      'authorization_endpoint' => 'https://login.example.test/authorize',
    ]);
    $factory = $this->createMock(KeyValueFactoryInterface::class);
    $factory->method('get')->willReturn($key_value);
    $entities = $this->createMock(EntityTypeManagerInterface::class);
    $entities->method('getStorage')->willReturn($this->createMock(EntityStorageInterface::class));
    $request = Request::create('/oidc/login/university_entra');
    $request->setSession(new Session(new MockArraySessionStorage()));
    $requests = new RequestStack();
    $requests->push($request);
    $realm = new EntraRealm([
      'client_id' => 'synthetic-client',
      'config_url' => 'https://login.example.test/discovery',
      'scopes' => ['openid', 'profile', 'email'],
    ], 'university_entra', [], $factory, $this->createMock(JsonHttpClientInterface::class), $this->createMock(TimeInterface::class), $this->createMock(LoggerInterface::class), $entities, $requests);
    $redirect = $this->createMock(Url::class);
    $redirect->method('setAbsolute')->willReturnSelf();
    $redirect->method('toString')->willReturn((new GeneratedUrl())->setGeneratedUrl('https://site.example.test/oidc/login-redirect'));

    $query = $realm->getLoginUrl('synthetic-state', $redirect)->getOption('query');
    self::assertSame('code', $query['response_type'] ?? NULL);
    self::assertSame('synthetic-state', $query['state'] ?? NULL);
    $scopes = explode(' ', $query['scope'] ?? '');
    sort($scopes);
    self::assertSame(['email', 'openid', 'profile'], $scopes);
    self::assertNotEmpty($query['nonce'] ?? NULL);
    self::assertSame('S256', $query['code_challenge_method'] ?? NULL);
    self::assertNotEmpty($query['code_challenge'] ?? NULL);
    $next_query = $realm->getLoginUrl('next-state', $redirect)->getOption('query');
    self::assertNotSame($query['nonce'], $next_query['nonce']);
    self::assertNotSame($query['code_challenge'], $next_query['code_challenge']);
  }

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
