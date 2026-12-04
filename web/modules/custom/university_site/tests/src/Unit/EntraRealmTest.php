<?php

declare(strict_types=1);

namespace Drupal\Tests\university_site\Unit;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\GeneratedUrl;
use Drupal\Core\Form\FormState;
use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
use Drupal\Core\KeyValueStore\KeyValueStoreInterface;
use Drupal\Core\KeyValueStore\KeyValueStoreExpirableInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\Site\Settings;
use Drupal\Core\Url;
use Drupal\oidc\JsonHttp\JsonHttpClientInterface;
use Drupal\oidc\JsonHttp\JsonHttpPostRequestInterface;
use Drupal\oidc\Token;
use Drupal\Tests\UnitTestCase;
use Drupal\university_site\Plugin\OpenidConnectRealm\EntraRealm;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\LoggerInterface;
use Sop\JWX\JWT\Exception\ValidationException;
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
   * Submitted credentials must not be returned for configuration storage.
   */
  public function testSubmittedSecretIsNotStored(): void {
    $factory = $this->createMock(KeyValueFactoryInterface::class);
    $factory->method('get')->willReturn($this->createMock(KeyValueStoreInterface::class));
    $entities = $this->createMock(EntityTypeManagerInterface::class);
    $entities->method('getStorage')->willReturn($this->createMock(EntityStorageInterface::class));
    $realm = new EntraRealm(['client_secret' => 'synthetic-existing-secret'], 'university_entra', [], $factory, $this->createMock(JsonHttpClientInterface::class), $this->createMock(TimeInterface::class), $this->createMock(LoggerInterface::class), $entities, new RequestStack(), $this->makeLock(), $this->makeUsed());
    self::assertEmpty($realm->getConfiguration()['client_secret']);
    $form = [];
    $state = new FormState();
    $state->setValue('client_secret', 'synthetic-secret-must-not-be-stored');
    $realm->submitConfigurationForm($form, $state);
    self::assertEmpty($realm->getConfiguration()['client_secret']);
  }

  /**
   * An untrusted discovery URL must not receive an HTTP request.
   */
  public function testUntrustedDiscoveryIsRejected(): void {
    $factory = $this->createMock(KeyValueFactoryInterface::class);
    $factory->method('get')->willReturn($this->createMock(KeyValueStoreInterface::class));
    $entities = $this->createMock(EntityTypeManagerInterface::class);
    $entities->method('getStorage')->willReturn($this->createMock(EntityStorageInterface::class));
    $http = $this->createMock(JsonHttpClientInterface::class);
    $http->expects($this->never())->method('get');
    $request = Request::create('/oidc/login/university_entra');
    $request->setSession(new Session(new MockArraySessionStorage()));
    $requests = new RequestStack();
    $requests->push($request);
    $realm = new EntraRealm([
      'tenant_id' => '00000000-0000-4000-8000-000000000001',
      'config_url' => 'https://attacker.example.test/discovery',
    ], 'university_entra', [], $factory, $http, $this->createMock(TimeInterface::class), $this->createMock(LoggerInterface::class), $entities, $requests, $this->makeLock(), $this->makeUsed());
    $this->expectExceptionMessage('Untrusted discovery URL.');
    $realm->getLoginUrl('synthetic-state', $this->createMock(Url::class));
  }

  /**
   * An untrusted authorization endpoint must not receive a login redirect.
   */
  public function testUntrustedAuthorizationEndpointIsRejected(): void {
    $tenant = '00000000-0000-4000-8000-000000000001';
    $discovery = 'https://login.microsoftonline.com/' . $tenant . '/v2.0/.well-known/openid-configuration';
    $store = $this->createMock(KeyValueStoreInterface::class);
    $store->method('get')->willReturn([
      '_url' => $discovery,
      'authorization_endpoint' => 'https://attacker.example.test/authorize',
    ]);
    $factory = $this->createMock(KeyValueFactoryInterface::class);
    $factory->method('get')->willReturn($store);
    $entities = $this->createMock(EntityTypeManagerInterface::class);
    $entities->method('getStorage')->willReturn($this->createMock(EntityStorageInterface::class));
    $request = Request::create('/oidc/login/university_entra');
    $request->setSession(new Session(new MockArraySessionStorage()));
    $requests = new RequestStack();
    $requests->push($request);
    $realm = new EntraRealm(['tenant_id' => $tenant, 'config_url' => $discovery], 'university_entra', [], $factory, $this->createMock(JsonHttpClientInterface::class), $this->createMock(TimeInterface::class), $this->createMock(LoggerInterface::class), $entities, $requests, $this->makeLock(), $this->makeUsed());
    $this->expectExceptionMessage('Untrusted authorization endpoint.');
    $realm->getLoginUrl('synthetic-state', $this->createMock(Url::class));
  }

  /**
   * An untrusted token endpoint must not receive the client secret.
   */
  public function testUntrustedTokenEndpointIsRejected(): void {
    $tenant = '00000000-0000-4000-8000-000000000001';
    $discovery = 'https://login.microsoftonline.com/' . $tenant . '/v2.0/.well-known/openid-configuration';
    $store = $this->createMock(KeyValueStoreInterface::class);
    $store->method('get')->willReturn([
      '_url' => $discovery,
      'authorization_endpoint' => 'https://login.microsoftonline.com/' . $tenant . '/oauth2/v2.0/authorize',
      'token_endpoint' => 'https://attacker.example.test/token',
    ]);
    $factory = $this->createMock(KeyValueFactoryInterface::class);
    $factory->method('get')->willReturn($store);
    $entities = $this->createMock(EntityTypeManagerInterface::class);
    $entities->method('getStorage')->willReturn($this->createMock(EntityStorageInterface::class));
    $http = $this->createMock(JsonHttpClientInterface::class);
    $http->expects($this->never())->method('post');
    $request = Request::create('/oidc/login/university_entra');
    $request->setSession(new Session(new MockArraySessionStorage()));
    $requests = new RequestStack();
    $requests->push($request);
    $time = $this->createMock(TimeInterface::class);
    $time->method('getCurrentTime')->willReturn(1800000000);
    $realm = new EntraRealm(['tenant_id' => $tenant, 'config_url' => $discovery], 'university_entra', [], $factory, $http, $time, $this->createMock(LoggerInterface::class), $entities, $requests, $this->makeLock(), $this->makeUsed());
    $redirect = $this->createMock(Url::class);
    $redirect->method('setAbsolute')->willReturnSelf();
    $redirect->method('toString')->willReturn((new GeneratedUrl())->setGeneratedUrl('https://site.example.test/callback'));
    $realm->getLoginUrl('state', $redirect);
    $this->expectExceptionMessage('Untrusted token endpoint.');
    $realm->getJsonWebTokensForLogin('state', 'code');
  }

  /**
   * A forged signing-key endpoint must not be fetched.
   */
  public function testUntrustedJwksEndpointIsRejected(): void {
    $tenant = '00000000-0000-4000-8000-000000000001';
    $discovery = 'https://login.microsoftonline.com/' . $tenant . '/v2.0/.well-known/openid-configuration';
    $store = $this->createMock(KeyValueStoreInterface::class);
    $store->method('get')->willReturn(['_url' => $discovery, 'jwks_uri' => 'https://attacker.example.test/keys']);
    $factory = $this->createMock(KeyValueFactoryInterface::class);
    $factory->method('get')->willReturn($store);
    $entities = $this->createMock(EntityTypeManagerInterface::class);
    $entities->method('getStorage')->willReturn($this->createMock(EntityStorageInterface::class));
    $http = $this->createMock(JsonHttpClientInterface::class);
    $http->expects($this->never())->method('get');
    $realm = new EntraRealm(['tenant_id' => $tenant, 'config_url' => $discovery], 'university_entra', [], $factory, $http, $this->createMock(TimeInterface::class), $this->createMock(LoggerInterface::class), $entities, new RequestStack(), $this->makeLock(), $this->makeUsed());
    $this->expectExceptionMessage('Untrusted JWKS endpoint.');
    $realm->updateJwks();
  }

  /**
   * Refresh must not bypass login-bound nonce and token checks.
   */
  public function testRefreshIsDisabled(): void {
    $factory = $this->createMock(KeyValueFactoryInterface::class);
    $factory->method('get')->willReturn($this->createMock(KeyValueStoreInterface::class));
    $entities = $this->createMock(EntityTypeManagerInterface::class);
    $entities->method('getStorage')->willReturn($this->createMock(EntityStorageInterface::class));
    $http = $this->createMock(JsonHttpClientInterface::class);
    $http->expects($this->never())->method('post');
    $realm = new EntraRealm([], 'university_entra', [], $factory, $http, $this->createMock(TimeInterface::class), $this->createMock(LoggerInterface::class), $entities, new RequestStack(), $this->makeLock(), $this->makeUsed());
    $this->expectExceptionMessage('Token refresh is disabled.');
    $realm->getJsonWebTokensForRefresh(new Token('synthetic-refresh', 0));
  }

  /**
   * Two requests with the same pre-read session must not exchange twice.
   */
  public function testParallelCallbacksExchangeAtMostOnce(): void {
    $store = $this->createMock(KeyValueStoreInterface::class);
    $store->method('get')->willReturn([
      '_url' => 'https://login.microsoftonline.com/00000000-0000-4000-8000-000000000001/v2.0/.well-known/openid-configuration',
      'authorization_endpoint' => 'https://login.microsoftonline.com/00000000-0000-4000-8000-000000000001/oauth2/v2.0/authorize',
      'token_endpoint' => 'https://login.microsoftonline.com/00000000-0000-4000-8000-000000000001/oauth2/v2.0/token',
    ]);
    $factory = $this->createMock(KeyValueFactoryInterface::class);
    $factory->method('get')->willReturn($store);
    $entities = $this->createMock(EntityTypeManagerInterface::class);
    $entities->method('getStorage')->willReturn($this->createMock(EntityStorageInterface::class));
    $http = $this->createMock(JsonHttpClientInterface::class);
    $http->expects($this->once())->method('post')->willReturn([]);
    $time = $this->createMock(TimeInterface::class);
    $time->method('getRequestTime')->willReturn(1_800_000_000);
    $time->method('getCurrentTime')->willReturn(1_800_000_000);
    $requests_a = new RequestStack();
    $request_a = Request::create('/oidc/login/university_entra');
    $request_a->setSession(new Session(new MockArraySessionStorage()));
    $requests_a->push($request_a);
    $config = [
      'client_id' => 'synthetic-client',
      'tenant_id' => '00000000-0000-4000-8000-000000000001',
      'config_url' => 'https://login.microsoftonline.com/00000000-0000-4000-8000-000000000001/v2.0/.well-known/openid-configuration',
    ];
    $locks = $this->makeLock();
    $used = $this->createMock(KeyValueStoreExpirableInterface::class);
    $seen = [];
    $used->method('setWithExpireIfNotExists')->willReturnCallback(static function (string $key) use (&$seen): bool {
      if (isset($seen[$key])) {
        return FALSE;
      }
      $seen[$key] = TRUE;
      return TRUE;
    });
    $realm_a = new EntraRealm($config, 'university_entra', [], $factory, $http, $time, $this->createMock(LoggerInterface::class), $entities, $requests_a, $locks, $used);
    $redirect = $this->createMock(Url::class);
    $redirect->method('setAbsolute')->willReturnSelf();
    $redirect->method('toString')->willReturn((new GeneratedUrl())->setGeneratedUrl('https://site.example.test/oidc/login-redirect'));
    $realm_a->getLoginUrl('same-state', $redirect);
    $requests_b = new RequestStack();
    $request_b = Request::create('/oidc/login-redirect');
    $request_b->setSession(new Session(new MockArraySessionStorage()));
    $request_b->getSession()->replace($request_a->getSession()->all());
    $requests_b->push($request_b);
    $realm_b = new EntraRealm($config, 'university_entra', [], $factory, $http, $time, $this->createMock(LoggerInterface::class), $entities, $requests_b, $locks, $used);

    foreach ([$realm_a, $realm_b] as $realm) {
      try {
        $realm->getJsonWebTokensForLogin('same-state', 'synthetic-code');
        self::fail('The incomplete synthetic token response must fail.');
      }
      catch (\RuntimeException) {
        // Expected: the second snapshot must be rejected before HTTP.
      }
    }
  }

  /**
   * Signed token cases reach the expected validation gate.
   */
  #[DataProvider('signedTokenCases')]
  public function testSignedTokenValidation(string $failure): void {
    $encode = static fn(string $bytes): string => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    self::assertNotFalse($key);
    $details = openssl_pkey_get_details($key);
    self::assertIsArray($details);
    $jwks = $this->createMock(KeyValueStoreInterface::class);
    $algorithm = $failure === 'algorithm' ? 'RS512' : 'RS256';
    $tenant = '00000000-0000-4000-8000-000000000001';
    $issuer = 'https://login.microsoftonline.com/' . $tenant . '/v2.0';
    $jwks->method('get')->willReturn([
      'kid' => 'test-key',
      'kty' => 'RSA',
      'alg' => $algorithm,
      'n' => $encode($details['rsa']['n']),
      'e' => $encode($details['rsa']['e']),
    ]);
    $config = $this->createMock(KeyValueStoreInterface::class);
    $config->method('get')->willReturn([
      '_url' => 'https://login.microsoftonline.com/00000000-0000-4000-8000-000000000001/v2.0/.well-known/openid-configuration',
      'authorization_endpoint' => 'https://login.microsoftonline.com/00000000-0000-4000-8000-000000000001/oauth2/v2.0/authorize',
      'token_endpoint' => 'https://login.microsoftonline.com/00000000-0000-4000-8000-000000000001/oauth2/v2.0/token',
      'issuer' => $failure === 'issuer-forged-discovery' ? 'https://other.example.test/v2.0' : $issuer,
      'userinfo_endpoint' => 'https://login.example.test/userinfo',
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
    $http->expects($this->never())->method('get');
    $http->expects($this->once())->method('post')->willReturnCallback(static function () use (&$token): array {
      return ['id_token' => $token, 'access_token' => 'synthetic-access', 'token_type' => 'Bearer', 'expires_in' => 300];
    });
    $time = $this->createMock(TimeInterface::class);
    $time->method('getRequestTime')->willReturn(time());
    $time->method('getCurrentTime')->willReturn(time());
    $request = Request::create('/oidc/login/university_entra');
    $request->setSession(new Session(new MockArraySessionStorage()));
    $requests = new RequestStack();
    $requests->push($request);
    $realm = new EntraRealm([
      'client_id' => 'synthetic-client',
      'tenant_id' => '00000000-0000-4000-8000-000000000001',
      'config_url' => 'https://login.microsoftonline.com/00000000-0000-4000-8000-000000000001/v2.0/.well-known/openid-configuration',
      'request_userinfo' => TRUE,
      'id_claim' => $failure === 'wrong-id-claim' ? 'email' : 'sub',
    ], 'university_entra', [], $factory, $http, $time, $this->createMock(LoggerInterface::class), $entities, $requests, $this->makeLock(), $this->makeUsed());
    $redirect = $this->createMock(Url::class);
    $redirect->method('setAbsolute')->willReturnSelf();
    $redirect->method('toString')->willReturn((new GeneratedUrl())->setGeneratedUrl('https://site.example.test/oidc/login-redirect'));
    $query = $realm->getLoginUrl('signed-state', $redirect)->getOption('query');
    $header = $encode((string) json_encode(['alg' => $algorithm, 'kid' => 'test-key', 'typ' => 'JWT']));
    $audience = in_array($failure, ['azp-missing', 'azp-wrong', 'azp-valid'], TRUE)
      ? ['synthetic-client', 'other-client'] : 'synthetic-client';
    $claim_values = [
      'iss' => $failure === 'issuer-forged-discovery' ? 'https://other.example.test/v2.0' : ($failure === 'issuer' ? 'https://other.example.test/tenant/v2.0' : $issuer),
      'aud' => $failure === 'audience' ? 'wrong-client' : $audience,
      'tid' => $failure === 'tenant' ? 'wrong-tenant' : $tenant,
      'sub' => $failure === 'sub' ? '' : 'synthetic-sub',
      'email' => $failure === 'wrong-id-claim' ? 'synthetic-sub' : 'user@example.test',
      'nonce' => $failure === 'nonce' ? 'wrong-nonce' : $query['nonce'],
      'exp' => time() + ($failure === 'expired' ? -120 : 300),
      'iat' => time() + ($failure === 'future-iat' ? 120 : -10),
      'nbf' => time() + ($failure === 'future-nbf' ? 120 : -10),
      'groups' => $failure === 'groups' ? ['synthetic-group', 42] : ['synthetic-group'],
    ];
    if ($failure === 'missing-exp') {
      unset($claim_values['exp']);
    }
    if ($failure === 'missing-iat') {
      unset($claim_values['iat']);
    }
    if ($failure === 'azp-wrong') {
      $claim_values['azp'] = 'wrong-client';
    }
    if ($failure === 'azp-valid') {
      $claim_values['azp'] = 'synthetic-client';
    }
    if ($failure === 'no-groups') {
      unset($claim_values['groups']);
    }
    $claims = $encode((string) json_encode($claim_values));
    $payload = $header . '.' . $claims;
    self::assertTrue(openssl_sign($payload, $signature, $key, $algorithm === 'RS512' ? OPENSSL_ALGO_SHA512 : OPENSSL_ALGO_SHA256));
    if ($failure === 'signature') {
      $signature[0] = chr(ord($signature[0]) ^ 1);
    }
    $token = $payload . '.' . $encode($signature);

    try {
      Settings::getInstance();
      $original_settings = Settings::getAll();
    }
    catch (\BadMethodCallException) {
      $original_settings = [];
    }
    new Settings(['university_oidc_poc' => $failure !== 'valid-gated'] + $original_settings);
    $failure_exception = NULL;
    $result = NULL;
    try {
      $result = $realm->getJsonWebTokensForLogin('signed-state', 'synthetic-code');
    }
    catch (\Throwable $e) {
      $failure_exception = $e;
    }
    finally {
      new Settings($original_settings);
    }
    if (in_array($failure, ['valid', 'azp-valid', 'no-groups'], TRUE)) {
      self::assertNull($failure_exception);
      self::assertSame('synthetic-sub', $result->getId());
      self::assertSame($failure === 'no-groups' ? NULL : ['synthetic-group'], $result->getClaim('groups'));
      return;
    }
    self::assertInstanceOf(\RuntimeException::class, $failure_exception);
    $expected = [
      'nonce' => 'Invalid ID-token nonce.',
      'signature' => 'JWS signature is invalid.',
      'issuer' => "Validation of claim 'iss' failed.",
      'audience' => "Validation of claim 'aud' failed.",
      'expired' => "Validation of claim 'exp' failed.",
      'valid-gated' => 'ID-token validation is not yet implemented.',
      'algorithm' => 'Invalid ID-token algorithm.',
      'missing-exp' => 'Invalid ID-token expiration.',
      'tenant' => 'Invalid ID-token tenant.',
      'issuer-forged-discovery' => 'Invalid ID-token tenant.',
      'sub' => 'Invalid ID-token subject.',
      'azp-missing' => 'Invalid ID-token authorized party.',
      'azp-wrong' => 'Invalid ID-token authorized party.',
      'groups' => 'Invalid ID-token groups.',
      'future-iat' => 'Invalid ID-token issued-at time.',
      'missing-iat' => 'Invalid ID-token issued-at time.',
      'future-nbf' => "Validation of claim 'nbf' failed.",
      'wrong-id-claim' => 'ID-token identity must use sub.',
    ];
    self::assertSame($expected[$failure], $failure_exception->getMessage());
    if (in_array($failure, ['signature', 'issuer', 'audience', 'expired', 'future-nbf'], TRUE)) {
      self::assertInstanceOf(ValidationException::class, $failure_exception);
    }
  }

  /**
   * Provides signed-token validation and control cases.
   *
   * @return array<string, array{string}>
   *   Failure cases.
   */
  public static function signedTokenCases(): array {
    return [
      'nonce' => ['nonce'],
      'signature' => ['signature'],
      'issuer' => ['issuer'],
      'audience' => ['audience'],
      'expired' => ['expired'],
      'valid' => ['valid'],
      'valid-gated' => ['valid-gated'],
      'azp-valid' => ['azp-valid'],
      'no-groups' => ['no-groups'],
      'algorithm' => ['algorithm'],
      'missing-exp' => ['missing-exp'],
      'tenant' => ['tenant'],
      'issuer-forged-discovery' => ['issuer-forged-discovery'],
      'sub' => ['sub'],
      'azp-missing' => ['azp-missing'],
      'azp-wrong' => ['azp-wrong'],
      'groups' => ['groups'],
      'future-iat' => ['future-iat'],
      'missing-iat' => ['missing-iat'],
      'future-nbf' => ['future-nbf'],
      'wrong-id-claim' => ['wrong-id-claim'],
    ];
  }

  /**
   * An older callback cannot consume the newer login's PKCE verifier.
   */
  public function testOldCallbackDoesNotConsumeNewTransaction(): void {
    $store = $this->createMock(KeyValueStoreInterface::class);
    $store->method('get')->willReturn([
      '_url' => 'https://login.microsoftonline.com/00000000-0000-4000-8000-000000000001/v2.0/.well-known/openid-configuration',
      'authorization_endpoint' => 'https://login.microsoftonline.com/00000000-0000-4000-8000-000000000001/oauth2/v2.0/authorize',
      'token_endpoint' => 'https://login.microsoftonline.com/00000000-0000-4000-8000-000000000001/oauth2/v2.0/token',
    ]);
    $factory = $this->createMock(KeyValueFactoryInterface::class);
    $factory->method('get')->willReturn($store);
    $entities = $this->createMock(EntityTypeManagerInterface::class);
    $entities->method('getStorage')->willReturn($this->createMock(EntityStorageInterface::class));
    $http = $this->createMock(JsonHttpClientInterface::class);
    $challenge = '';
    $http->expects($this->once())->method('post')->willReturnCallback(static function (JsonHttpPostRequestInterface $request) use (&$challenge): array {
      $params = $request->getFormParams();
      self::assertNull($request->getBasicAuth());
      self::assertSame('synthetic-client', $params['client_id'] ?? NULL);
      self::assertSame('synthetic-test-secret', $params['client_secret'] ?? NULL);
      self::assertSame('synthetic-code', $params['code']);
      self::assertSame('authorization_code', $params['grant_type']);
      self::assertSame('https://site.example.test/oidc/login-redirect', $params['redirect_uri']);
      $actual = rtrim(strtr(base64_encode(hash('sha256', $params['code_verifier'], TRUE)), '+/', '-_'), '=');
      self::assertSame($challenge, $actual);
      return [];
    });
    $time = $this->createMock(TimeInterface::class);
    $time->method('getRequestTime')->willReturn(1_800_000_000);
    $time->method('getCurrentTime')->willReturn(1_800_000_000);
    $request = Request::create('/oidc/login/university_entra');
    $request->setSession(new Session(new MockArraySessionStorage()));
    $requests = new RequestStack();
    $requests->push($request);
    $realm = new EntraRealm([
      'client_id' => 'synthetic-client',
      'tenant_id' => '00000000-0000-4000-8000-000000000001',
      'config_url' => 'https://login.microsoftonline.com/00000000-0000-4000-8000-000000000001/v2.0/.well-known/openid-configuration',
    ], 'university_entra', [], $factory, $http, $time, $this->createMock(LoggerInterface::class), $entities, $requests, $this->makeLock(), $this->makeUsed());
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
      '_url' => 'https://login.microsoftonline.com/00000000-0000-4000-8000-000000000001/v2.0/.well-known/openid-configuration',
      'authorization_endpoint' => 'https://login.microsoftonline.com/00000000-0000-4000-8000-000000000001/oauth2/v2.0/authorize',
    ]);
    $factory = $this->createMock(KeyValueFactoryInterface::class);
    $factory->method('get')->willReturn($store);
    $entities = $this->createMock(EntityTypeManagerInterface::class);
    $entities->method('getStorage')->willReturn($this->createMock(EntityStorageInterface::class));
    $http = $this->createMock(JsonHttpClientInterface::class);
    $http->expects($this->never())->method('post');
    $time = $this->createMock(TimeInterface::class);
    $time->method('getRequestTime')->willReturn(1000);
    $time->method('getCurrentTime')->willReturnOnConsecutiveCalls(1000, 1301);
    $request = Request::create('/oidc/login/university_entra');
    $request->setSession(new Session(new MockArraySessionStorage()));
    $requests = new RequestStack();
    $requests->push($request);
    $realm = new EntraRealm([
      'client_id' => 'synthetic-client',
      'tenant_id' => '00000000-0000-4000-8000-000000000001',
      'config_url' => 'https://login.microsoftonline.com/00000000-0000-4000-8000-000000000001/v2.0/.well-known/openid-configuration',
    ], 'university_entra', [], $factory, $http, $time, $this->createMock(LoggerInterface::class), $entities, $requests, $this->makeLock(), $this->makeUsed());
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
    $realm = new EntraRealm([], 'university_entra', [], $factory, $http, $this->createMock(TimeInterface::class), $this->createMock(LoggerInterface::class), $entities, $requests, $this->makeLock(), $this->makeUsed());
    $this->expectException(\RuntimeException::class);
    $realm->getLoginUrl('synthetic-state', $this->createMock(Url::class));
  }

  /**
   * A login request must bind a nonce and S256 challenge to the session.
   */
  public function testLoginUsesNonceAndPkce(): void {
    $key_value = $this->createMock(KeyValueStoreInterface::class);
    $key_value->method('get')->willReturn([
      '_url' => 'https://login.microsoftonline.com/00000000-0000-4000-8000-000000000001/v2.0/.well-known/openid-configuration',
      'authorization_endpoint' => 'https://login.microsoftonline.com/00000000-0000-4000-8000-000000000001/oauth2/v2.0/authorize',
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
      'tenant_id' => '00000000-0000-4000-8000-000000000001',
      'config_url' => 'https://login.microsoftonline.com/00000000-0000-4000-8000-000000000001/v2.0/.well-known/openid-configuration',
      'scopes' => ['openid', 'profile', 'email'],
    ], 'university_entra', [], $factory, $this->createMock(JsonHttpClientInterface::class), $this->createMock(TimeInterface::class), $this->createMock(LoggerInterface::class), $entities, $requests, $this->makeLock(), $this->makeUsed());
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
    $realm = new EntraRealm([], 'university_entra', [], $factory, $http, $this->createMock(TimeInterface::class), $this->createMock(LoggerInterface::class), $entities, $requests, $this->makeLock(), $this->makeUsed());

    $this->expectException(\RuntimeException::class);
    $realm->getJsonWebTokensForLogin('unmatched-state', 'synthetic-code');
  }

  /**
   * Creates a cooperative test lock.
   */
  private function makeLock(): LockBackendInterface {
    $lock = $this->createMock(LockBackendInterface::class);
    $lock->method('acquire')->willReturn(TRUE);
    return $lock;
  }

  /**
   * Creates a test store that accepts a consumed marker.
   */
  private function makeUsed(): KeyValueStoreExpirableInterface {
    $store = $this->createMock(KeyValueStoreExpirableInterface::class);
    $store->method('setWithExpireIfNotExists')->willReturn(TRUE);
    return $store;
  }

}
