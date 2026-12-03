<?php

/**
 * @file
 * Drupal settings shared by container environments.
 */

use Symfony\Component\HttpFoundation\Request;

$readSecret = static function (string $name): string {
  $path = '/run/secrets/' . $name;
  $value = @file_get_contents($path);
  if ($value === FALSE || trim($value) === '') {
    throw new \RuntimeException("Missing or empty secret: $name");
  }
  return trim($value);
};

$databases['default']['default'] = [
  'database' => 'drupal',
  'username' => 'drupal',
  'password' => $readSecret('drupal_db_password'),
  'host' => 'mariadb',
  'port' => '3306',
  'driver' => 'mysql',
  'prefix' => '',
  'namespace' => 'Drupal\\mysql\\Driver\\Database\\mysql',
  'autoload' => 'core/modules/mysql/src/Driver/Database/mysql/',
];
$settings['hash_salt'] = $readSecret('drupal_hash_salt');
$settings['config_sync_directory'] = '../config/sync';
$settings['file_private_path'] = '../private';

$trustedHost = getenv('DRUPAL_TRUSTED_HOST');
$trustedProxies = getenv('DRUPAL_TRUSTED_PROXIES');
if ($trustedHost || $trustedProxies) {
  if (!$trustedHost || !$trustedProxies) {
    throw new \RuntimeException('Trusted host and proxies must be configured together.');
  }
  $settings['trusted_host_patterns'] = ['^' . preg_quote($trustedHost, '/') . '$'];
  $settings['reverse_proxy'] = TRUE;
  $settings['reverse_proxy_addresses'] = explode(',', $trustedProxies);
  $settings['reverse_proxy_trusted_headers'] = Request::HEADER_X_FORWARDED_FOR
    | Request::HEADER_X_FORWARDED_PROTO
    | Request::HEADER_X_FORWARDED_PORT;
}
