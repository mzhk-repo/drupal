<?php

declare(strict_types=1);

namespace Drupal\university_site\Plugin\OpenidConnectRealm;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
use Drupal\Core\Url;
use Drupal\oidc\JsonHttp\JsonHttpClientInterface;
use Drupal\oidc\JsonHttp\JsonHttpPostRequest;
use Drupal\oidc\Plugin\OpenidConnectRealm\GenericOpenidConnectRealm;
use Psr\Log\LoggerInterface;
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
   */
  public function __construct(array $configuration, $plugin_id, $plugin_definition, KeyValueFactoryInterface $key_value_factory, JsonHttpClientInterface $json_http_client, TimeInterface $time, LoggerInterface $logger, EntityTypeManagerInterface $entity_type_manager, protected RequestStack $requests) {
    parent::__construct($configuration, $plugin_id, $plugin_definition, $key_value_factory, $json_http_client, $time, $logger, $entity_type_manager);
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<string, mixed> $configuration
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static($configuration, $plugin_id, $plugin_definition, $container->get('keyvalue'), $container->get('oidc.json_http_client'), $container->get('datetime.time'), $container->get('logger.channel.oidc'), $container->get('entity_type.manager'), $container->get('request_stack'));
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
      'created' => $this->time->getRequestTime(),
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
    $now = $this->time->getRequestTime();
    /** @var mixed $code */
    if (!isset($transaction['created'], $transaction['nonce'], $transaction['verifier'], $transaction['redirect_uri']) || !is_int($transaction['created']) || !is_string($transaction['nonce']) || $transaction['nonce'] === '' || !is_string($transaction['verifier']) || $transaction['verifier'] === '' || !is_string($transaction['redirect_uri']) || $transaction['redirect_uri'] === '' || $transaction['created'] > $now || $now - $transaction['created'] > 300 || !is_string($code) || $code === '') {
      throw new \RuntimeException('Invalid or expired login transaction.');
    }
    $secret = @file_get_contents('/run/secrets/entra_client_secret');
    if ($secret === FALSE || $secret === '') {
      throw new \RuntimeException('Client secret is unavailable.');
    }
    $tokens = $this->getJsonWebTokens(
      JsonHttpPostRequest::create($this->getTokenEndpoint())
        ->setBasicAuth($this->getClientId(), $secret)
        ->addFormParameter('code', $code)
        ->addFormParameter('grant_type', 'authorization_code')
        ->addFormParameter('redirect_uri', $transaction['redirect_uri'])
        ->addFormParameter('code_verifier', $transaction['verifier'])
    );
    $nonce = $tokens->getClaim('nonce');
    if (!is_string($nonce) || !hash_equals($transaction['nonce'], $nonce)) {
      throw new \RuntimeException('Invalid ID-token nonce.');
    }
    throw new \RuntimeException('ID-token validation is not yet implemented.');
  }

  /**
   * {@inheritdoc}
   */
  protected function getUserinfoEndpoint() {
    return NULL;
  }

}
