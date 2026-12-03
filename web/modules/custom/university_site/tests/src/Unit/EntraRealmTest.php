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
use Drupal\oidc\JsonHttp\JsonHttpPostRequestInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\university_site\Plugin\OpenidConnectRealm\EntraRealm;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\DataProvider;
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
   * A valid signed token must not reach login until all safeguards exist.
   */
  #[DataProvider('invalidSignedTokenCases')]
  public function testInvalidSignedTokenIsRejected(string $failure): void {
    $encode = static fn(string $bytes): string => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    self::assertNotFalse($key);
    $details = openssl_pkey_get_details($key);
    self::assertIsArray($details);
    $jwks = $this->createMock(KeyValueStoreInterface::class);
    $jwks->method('get')->willReturn([
      'kid' => 'test-key',
      'kty' => 'RSA',
      'alg' => 'RS256',
      'n' => $encode($details['rsa']['n']),
      'e' => $encode($details['rsa']['e']),
    ]);
    $config = $this->createMock(KeyValueStoreInterface::class);
    $config->method('get')->willReturn([
      '_url' => 'https://login.example.test/discovery',
      'authorization_endpoint' => 'https://login.example.test/authorize',
      'token_endpoint' => 'https://login.example.test/token',
      'issuer' => 'https://login.example.test/tenant/v2.0',
    ]);
    $factory = $this->createMock(KeyValueFactoryInterface::class);
    $factory->method('get')->willReturnMap([
      ['oidc.jwks.university_entra', $jwks],
      ['oidc.config', $config],
    ]);
    $entities = $this->createMock(EntityTypeManagerInterface::class);
    $entities->method('getStorage')->willReturn($this->createMock(EntityStorageInterface::class));
    $token = '';
    $http = $this->createMock(JsonHttpClientInterface::class);
    $http->expects($this->once())->method('post')->willReturnCallback(static function () use (&$token): array {
      return ['id_token' => $token, 'access_token' => 'synthetic-access', 'token_type' => 'Bearer', 'expires_in' => 300];
    });
    $time = $this->createMock(TimeInterface::class);
    $time->method('getRequestTime')->willReturn(time());
    $request = Request::create('/oidc/login/university_entra');
    $request->setSession(new Session(new MockArraySessionStorage()));
    $requests = new RequestStack();
    $requests->push($request);
    $realm = new EntraRealm(['client_id' => 'synthetic-client', 'config_url' => 'https://login.example.test/discovery'], 'university_entra', [], $factory, $http, $time, $this->createMock(LoggerInterface::class), $entities, $requests);
    $redirect = $this->createMock(Url::class);
    $redirect->method('setAbsolute')->willReturnSelf();
    $redirect->method('toString')->willReturn((new GeneratedUrl())->setGeneratedUrl('https://site.example.test/oidc/login-redirect'));
    $query = $realm->getLoginUrl('signed-state', $redirect)->getOption('query');
    $header = $encode((string) json_encode(['alg' => 'RS256', 'kid' => 'test-key', 'typ' => 'JWT']));
    $claims = $encode((string) json_encode([
      'iss' => $failure === 'issuer' ? 'https://other.example.test/tenant/v2.0' : 'https://login.example.test/tenant/v2.0',
      'aud' => $failure === 'audience' ? 'wrong-client' : 'synthetic-client',
      'tid' => 'synthetic-tenant',
      'sub' => 'synthetic-sub',
      'nonce' => $failure === 'nonce' ? 'wrong-nonce' : $query['nonce'],
      'exp' => time() + ($failure === 'expired' ? -120 : 300),
      'groups' => ['synthetic-group'],
    ]));
    $payload = $header . '.' . $claims;
    self::assertTrue(openssl_sign($payload, $signature, $key, OPENSSL_ALGO_SHA256));
    if ($failure === 'signature') {
      $signature[0] = chr(ord($signature[0]) ^ 1);
    }
    $token = $payload . '.' . $encode($signature);

    $failure_exception = NULL;
    try {
      $realm->getJsonWebTokensForLogin('signed-state', 'synthetic-code');
    }
    catch (\Throwable $e) {
      $failure_exception = $e;
    }
    self::assertInstanceOf(\RuntimeException::class, $failure_exception);
    self::assertNotSame('ID-token validation is not yet implemented.', $failure_exception->getMessage());
    if ($failure === 'nonce') {
      self::assertSame('Invalid ID-token nonce.', $failure_exception->getMessage());
    }
  }

  /**
   * Provides independent nonce and signature failures.
   *
   * @return array<string, array{string}>
   *   Failure cases.
   */
  public static function invalidSignedTokenCases(): array {
    return [
      'nonce' => ['nonce'],
      'signature' => ['signature'],
      'issuer' => ['issuer'],
      'audience' => ['audience'],
      'expired' => ['expired'],
    ];
  }

  /**
   * An older callback cannot consume the newer login's PKCE verifier.
   */
  public function testOldCallbackDoesNotConsumeNewTransaction(): void {
    $store = $this->createMock(KeyValueStoreInterface::class);
    $store->method('get')->willReturn([
      '_url' => 'https://login.example.test/discovery',
      'authorization_endpoint' => 'https://login.example.test/authorize',
      'token_endpoint' => 'https://login.example.test/token',
    ]);
    $factory = $this->createMock(KeyValueFactoryInterface::class);
    $factory->method('get')->willReturn($store);
    $entities = $this->createMock(EntityTypeManagerInterface::class);
    $entities->method('getStorage')->willReturn($this->createMock(EntityStorageInterface::class));
    $http = $this->createMock(JsonHttpClientInterface::class);
    $challenge = '';
    $http->expects($this->once())->method('post')->willReturnCallback(static function (JsonHttpPostRequestInterface $request) use (&$challenge): array {
      $params = $request->getFormParams();
      self::assertSame('synthetic-code', $params['code']);
      self::assertSame('authorization_code', $params['grant_type']);
      self::assertSame('https://site.example.test/oidc/login-redirect', $params['redirect_uri']);
      $actual = rtrim(strtr(base64_encode(hash('sha256', $params['code_verifier'], TRUE)), '+/', '-_'), '=');
      self::assertSame($challenge, $actual);
      return [];
    });
    $time = $this->createMock(TimeInterface::class);
    $time->method('getRequestTime')->willReturn(1_800_000_000);
    $request = Request::create('/oidc/login/university_entra');
    $request->setSession(new Session(new MockArraySessionStorage()));
    $requests = new RequestStack();
    $requests->push($request);
    $realm = new EntraRealm(['client_id' => 'synthetic-client', 'config_url' => 'https://login.example.test/discovery'], 'university_entra', [], $factory, $http, $time, $this->createMock(LoggerInterface::class), $entities, $requests);
    $redirect = $this->createMock(Url::class);
    $redirect->method('setAbsolute')->willReturnSelf();
    $redirect->method('toString')->willReturn((new GeneratedUrl())->setGeneratedUrl('https://site.example.test/oidc/login-redirect'));
    $realm->getLoginUrl('old-state', $redirect);
    $challenge = $realm->getLoginUrl('new-state', $redirect)->getOption('query')['code_challenge'];
    try {
      $realm->getJsonWebTokensForLogin('old-state', 'synthetic-code');
      self::fail('An outdated callback must be rejected.');
    }
    catch (\RuntimeException $e) {
      self::assertSame('No matching login transaction.', $e->getMessage());
    }
    try {
      $realm->getJsonWebTokensForLogin('new-state', 'synthetic-code');
      self::fail('An incomplete token response must be rejected.');
    }
    catch (\RuntimeException $e) {
      self::assertSame('Some data is missing in the token response', $e->getMessage());
    }
    $this->expectExceptionMessage('No matching login transaction.');
    $realm->getJsonWebTokensForLogin('new-state', 'synthetic-code');
  }

  /**
   * A transaction older than the allowed window must not reach the IdP.
   */
  public function testExpiredTransactionIsRejected(): void {
    $store = $this->createMock(KeyValueStoreInterface::class);
    $store->method('get')->willReturn([
      '_url' => 'https://login.example.test/discovery',
      'authorization_endpoint' => 'https://login.example.test/authorize',
    ]);
    $factory = $this->createMock(KeyValueFactoryInterface::class);
    $factory->method('get')->willReturn($store);
    $entities = $this->createMock(EntityTypeManagerInterface::class);
    $entities->method('getStorage')->willReturn($this->createMock(EntityStorageInterface::class));
    $http = $this->createMock(JsonHttpClientInterface::class);
    $http->expects($this->never())->method('post');
    $time = $this->createMock(TimeInterface::class);
    $time->method('getRequestTime')->willReturnOnConsecutiveCalls(1000, 1301);
    $request = Request::create('/oidc/login/university_entra');
    $request->setSession(new Session(new MockArraySessionStorage()));
    $requests = new RequestStack();
    $requests->push($request);
    $realm = new EntraRealm(['client_id' => 'synthetic-client', 'config_url' => 'https://login.example.test/discovery'], 'university_entra', [], $factory, $http, $time, $this->createMock(LoggerInterface::class), $entities, $requests);
    $redirect = $this->createMock(Url::class);
    $redirect->method('setAbsolute')->willReturnSelf();
    $redirect->method('toString')->willReturn((new GeneratedUrl())->setGeneratedUrl('https://site.example.test/oidc/login-redirect'));
    $realm->getLoginUrl('expired-state', $redirect);
    $this->expectExceptionMessage('Invalid or expired login transaction.');
    $realm->getJsonWebTokensForLogin('expired-state', 'synthetic-code');
  }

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
