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
$settings['university_oidc_poc'] = getenv('DRUPAL_OIDC_POC') === '1';
$settings['university_staging_local_login'] = getenv('DEPLOY_ENVIRONMENT') === 'development'
  && getenv('DRUPAL_STAGING_LOCAL_LOGIN') === '1';
$config['ai.settings']['allowed_hosts'] = array_values(array_filter([
  getenv('DRUPAL_TRUSTED_HOST'),
  getenv('OPENCLOUD_HOST'),
]));

$entraTenant = getenv('ENTRA_TENANT_ID');
$entraClient = getenv('ENTRA_CLIENT_ID');
if ($entraClient !== FALSE && $entraClient !== '') {
  $config['oidc.realm.university_entra']['client_id'] = $entraClient;
}
if ($entraTenant !== FALSE && $entraTenant !== '') {
  $config['oidc.realm.university_entra']['tenant_id'] = $entraTenant;
  $config['oidc.realm.university_entra']['config_url'] = 'https://login.microsoftonline.com/' . strtolower($entraTenant) . '/v2.0/.well-known/openid-configuration';
  $config['oidc.realm.university_entra']['email_claim'] = '';
  $config['oidc.realm.university_entra']['id_claim'] = 'sub';
  $config['oidc.realm.university_entra']['request_userinfo'] = FALSE;
  $config['oidc.realm.university_entra']['default_rid'] = NULL;
  $config['oidc.settings']['link_existing_account'] = FALSE;
}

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
