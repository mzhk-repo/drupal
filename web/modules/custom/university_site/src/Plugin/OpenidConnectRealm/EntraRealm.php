<?php

declare(strict_types=1);

namespace Drupal\university_site\Plugin\OpenidConnectRealm;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
use Drupal\Core\KeyValueStore\KeyValueStoreExpirableInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\Site\Settings;
use Drupal\Core\Url;
use Drupal\oidc\JsonHttp\JsonHttpClientInterface;
use Drupal\oidc\JsonHttp\JsonHttpPostRequest;
use Drupal\oidc\Plugin\OpenidConnectRealm\GenericOpenidConnectRealm;
use Drupal\oidc\Token;
use Psr\Log\LoggerInterface;
use Sop\JWX\JWT\JWT;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Entra realm for the university portal.
 *
 * @OpenidConnectRealm(
 *   id = "university_entra",
 *   name = @Translation("University Entra")
 * )
 */
final class EntraRealm extends GenericOpenidConnectRealm {

  /**
   * Constructs the realm with the current request stack.
   *
   * @param array<string, mixed> $configuration
   *   Plugin configuration.
   * @param string $plugin_id
   *   Plugin ID.
   * @param mixed $plugin_definition
   *   Plugin definition.
   * @param \Drupal\Core\KeyValueStore\KeyValueFactoryInterface $key_value_factory
   *   Key-value factory.
   * @param \Drupal\oidc\JsonHttp\JsonHttpClientInterface $json_http_client
   *   HTTP client.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   Time service.
   * @param \Psr\Log\LoggerInterface $logger
   *   Logger.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   Entity manager.
   * @param \Symfony\Component\HttpFoundation\RequestStack $requests
   *   Request stack.
   * @param \Drupal\Core\Lock\LockBackendInterface $locks
   *   Shared lock backend.
   * @param \Drupal\Core\KeyValueStore\KeyValueStoreExpirableInterface $usedTransactions
   *   Shared storage for consumed transactions.
   */
  public function __construct(array $configuration, $plugin_id, $plugin_definition, KeyValueFactoryInterface $key_value_factory, JsonHttpClientInterface $json_http_client, TimeInterface $time, LoggerInterface $logger, EntityTypeManagerInterface $entity_type_manager, protected RequestStack $requests, protected LockBackendInterface $locks, protected KeyValueStoreExpirableInterface $usedTransactions) {
    parent::__construct($configuration, $plugin_id, $plugin_definition, $key_value_factory, $json_http_client, $time, $logger, $entity_type_manager);
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<string, mixed> $configuration
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $used = $container->get('keyvalue.expirable')->get('university_site.oidc_used');
    if (!$used instanceof KeyValueStoreExpirableInterface) {
      throw new \RuntimeException('Expirable transaction storage is required.');
    }
    return new static($configuration, $plugin_id, $plugin_definition, $container->get('keyvalue'), $container->get('oidc.json_http_client'), $container->get('datetime.time'), $container->get('logger.channel.oidc'), $container->get('entity_type.manager'), $container->get('request_stack'), $container->get('lock'), $used);
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   Configuration without the client secret.
   */
  public function getConfiguration() {
    $configuration = parent::getConfiguration();
    $configuration['client_secret'] = NULL;
    return $configuration;
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   Realm configuration form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   Form state.
   *
   * @return array<string, mixed>
   *   Realm configuration form.
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    $form = parent::buildConfigurationForm($form, $form_state);
    $form['general']['client_secret'] = ['#type' => 'value', '#value' => NULL];
    return $form;
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   Realm configuration form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   Form state.
   *
   * @param-out array<mixed> $form
   *   Submitted form.
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state): void {
    parent::submitConfigurationForm($form, $form_state);
    $this->configuration['client_secret'] = NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getLoginUrl($state, Url $redirect_url) {
    $request = $this->requests->getCurrentRequest();
    /** @var mixed $state */
    if (!$request || !$request->hasSession() || !is_string($state) || $state === '') {
      throw new \RuntimeException('A login session and state are required.');
    }
    $session = $request->getSession();
    $nonce = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    $url = parent::getLoginUrl($state, $redirect_url);
    $query = $url->getOption('query');
    $session->set('university_entra_transaction', [
      'state' => $state,
      'nonce' => $nonce,
      'verifier' => $verifier,
      'redirect_uri' => $query['redirect_uri'],
      'created' => $this->time->getCurrentTime(),
    ]);
    $query['nonce'] = $nonce;
    $query['code_challenge_method'] = 'S256';
    $query['code_challenge'] = rtrim(strtr(base64_encode(hash('sha256', $verifier, TRUE)), '+/', '-_'), '=');
    return $url->setOption('query', $query);
  }

  /**
   * {@inheritdoc}
   *
   * @return list<string>
   *   Scopes added to the required OpenID scope.
   */
  protected function getScopes(): array {
    return ['profile', 'email'];
  }

  /**
   * {@inheritdoc}
   */
  protected function getOpenidConnectConfig($key = NULL) {
    $tenant = $this->configuration['tenant_id'] ?? NULL;
    if (!is_string($tenant) || !preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i', $tenant) || ($this->configuration['config_url'] ?? NULL) !== 'https://login.microsoftonline.com/' . strtolower($tenant) . '/v2.0/.well-known/openid-configuration') {
      throw new \RuntimeException('Untrusted discovery URL.');
    }
    return parent::getOpenidConnectConfig($key);
  }

  /**
   * {@inheritdoc}
   */
  protected function getTokenEndpoint() {
    $endpoint = parent::getTokenEndpoint();
    if ($endpoint !== 'https://login.microsoftonline.com/' . strtolower($this->configuration['tenant_id']) . '/oauth2/v2.0/token') {
      throw new \RuntimeException('Untrusted token endpoint.');
    }
    return $endpoint;
  }

  /**
   * {@inheritdoc}
   */
  protected function getAuthorizationEndpoint() {
    $endpoint = parent::getAuthorizationEndpoint();
    if ($endpoint !== 'https://login.microsoftonline.com/' . strtolower($this->configuration['tenant_id']) . '/oauth2/v2.0/authorize') {
      throw new \RuntimeException('Untrusted authorization endpoint.');
    }
    return $endpoint;
  }

  /**
   * {@inheritdoc}
   */
  protected function getJwksUrl() {
    $endpoint = parent::getJwksUrl();
    if ($endpoint !== 'https://login.microsoftonline.com/' . strtolower($this->configuration['tenant_id']) . '/discovery/v2.0/keys') {
      throw new \RuntimeException('Untrusted JWKS endpoint.');
    }
    return $endpoint;
  }

  /**
   * A callback must be tied to an outstanding login transaction.
   */
  public function getJsonWebTokensForLogin($state, $code) {
    $request = $this->requests->getCurrentRequest();
    $session = $request && $request->hasSession() ? $request->getSession() : NULL;
    $transaction = $session?->get('university_entra_transaction');
    /** @var mixed $state */
    if (!is_string($state) || $state === '' || !is_array($transaction) || !isset($transaction['state']) || !is_string($transaction['state']) || !hash_equals($transaction['state'], $state)) {
      throw new \RuntimeException('No matching login transaction.');
    }
    $session->remove('university_entra_transaction');
    $now = $this->time->getCurrentTime();
    /** @var mixed $code */
    if (!isset($transaction['created'], $transaction['nonce'], $transaction['verifier'], $transaction['redirect_uri']) || !is_int($transaction['created']) || !is_string($transaction['nonce']) || $transaction['nonce'] === '' || !is_string($transaction['verifier']) || $transaction['verifier'] === '' || !is_string($transaction['redirect_uri']) || $transaction['redirect_uri'] === '' || $transaction['created'] > $now || $now - $transaction['created'] > 300 || !is_string($code) || $code === '') {
      throw new \RuntimeException('Invalid or expired login transaction.');
    }
    $key = hash('sha256', $transaction['nonce']);
    $lock = 'university_site.oidc.' . $key;
    if (!$this->locks->acquire($lock, 600.0)) {
      throw new \RuntimeException('Login transaction is already being processed.');
    }
    try {
      if (!$this->usedTransactions->setWithExpireIfNotExists($key, TRUE, 600)) {
        throw new \RuntimeException('Login transaction has already been consumed.');
      }
    }
    finally {
      $this->locks->release($lock);
    }
    $secret = @file_get_contents('/run/secrets/entra_client_secret');
    if ($secret === FALSE || trim($secret) === '') {
      throw new \RuntimeException('Client secret is unavailable.');
    }
    $tokens = $this->getJsonWebTokens(
      JsonHttpPostRequest::create($this->getTokenEndpoint())
        ->addFormParameter('client_id', $this->getClientId())
        ->addFormParameter('client_secret', $secret)
        ->addFormParameter('code', $code)
        ->addFormParameter('grant_type', 'authorization_code')
        ->addFormParameter('redirect_uri', $transaction['redirect_uri'])
        ->addFormParameter('code_verifier', $transaction['verifier'])
    );
    $nonce = $tokens->getClaim('nonce');
    if (!is_string($nonce) || !hash_equals($transaction['nonce'], $nonce)) {
      throw new \RuntimeException('Invalid ID-token nonce.');
    }
    $jwt = new JWT($tokens->getIdToken()->getValue());
    if ($jwt->header()->algorithm()->value() !== 'RS256') {
      throw new \RuntimeException('Invalid ID-token algorithm.');
    }
    $expiration = $tokens->getClaim('exp');
    if (!is_int($expiration) || $expiration <= $this->time->getCurrentTime()) {
      throw new \RuntimeException('Invalid ID-token expiration.');
    }
    $issued_at = $tokens->getClaim('iat');
    if (!is_int($issued_at) || $issued_at > $this->time->getCurrentTime()) {
      throw new \RuntimeException('Invalid ID-token issued-at time.');
    }
    $tenant = $this->configuration['tenant_id'] ?? NULL;
    $token_tenant = $tokens->getClaim('tid');
    $issuer = $tokens->getClaim('iss');
    if (!is_string($tenant) || !preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i', $tenant) || !is_string($token_tenant) || !hash_equals(strtolower($tenant), strtolower($token_tenant)) || $issuer !== 'https://login.microsoftonline.com/' . strtolower($tenant) . '/v2.0') {
      throw new \RuntimeException('Invalid ID-token tenant.');
    }
    $subject = $tokens->getClaim('sub');
    if (!is_string($subject) || $subject === '') {
      throw new \RuntimeException('Invalid ID-token subject.');
    }
    if (($this->configuration['id_claim'] ?? NULL) !== 'sub' || $tokens->getId() !== $subject) {
      throw new \RuntimeException('ID-token identity must use sub.');
    }
    $audience = $tokens->getClaim('aud');
    $authorized_party = $tokens->getClaim('azp');
    if ((is_array($audience) && count($audience) > 1 && !is_string($authorized_party)) || ($authorized_party !== NULL && $authorized_party !== $this->getClientId())) {
      throw new \RuntimeException('Invalid ID-token authorized party.');
    }
    $groups = $tokens->getClaim('groups');
    if ($groups !== NULL && (!is_array($groups) || !array_is_list($groups) || count(array_filter($groups, static fn($group): bool => !is_string($group) || $group === '')) > 0)) {
      throw new \RuntimeException('Invalid ID-token groups.');
    }
    if (Settings::get('university_oidc_poc', FALSE) === TRUE) {
      return $tokens;
    }
    throw new \RuntimeException('ID-token validation is not yet implemented.');
  }

  /**
   * {@inheritdoc}
   */
  protected function getUserinfoEndpoint() {
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getJsonWebTokensForRefresh(Token $refresh_token) {
    throw new \RuntimeException('Token refresh is disabled.');
  }

}
