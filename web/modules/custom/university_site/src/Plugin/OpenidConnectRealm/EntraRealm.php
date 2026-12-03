<?php

declare(strict_types=1);

namespace Drupal\university_site\Plugin\OpenidConnectRealm;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
use Drupal\Core\Url;
use Drupal\oidc\JsonHttp\JsonHttpClientInterface;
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
    $session->set('university_entra_transaction', ['state' => $state, 'nonce' => $nonce, 'verifier' => $verifier]);
    $url = parent::getLoginUrl($state, $redirect_url);
    $query = $url->getOption('query');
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
    throw new \RuntimeException('No matching login transaction.');
  }

}
