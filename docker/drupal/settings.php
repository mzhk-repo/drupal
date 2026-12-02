<?php

/**
 * Drupal settings shared by container environments.
 */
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
