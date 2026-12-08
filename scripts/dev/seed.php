<?php

/**
 * @file
 * Populate a disposable local Drupal installation with sample content.
 */

declare(strict_types=1);

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\university_site\Validator\ShareUrl;
use Drupal\user\UserInterface;

if (getenv('DRUPAL_DEV_FIXTURES') !== '1') {
  throw new RuntimeException('Fixtures require the local development environment.');
}
$host = getenv('OPENCLOUD_HOST') ?: '';
$policy = new ShareUrl($host);
if (!$policy->isValid('https://' . $host . '/s/fixture1')) {
  throw new RuntimeException('Set OPENCLOUD_HOST to a valid development hostname.');
}

$manager = \Drupal::entityTypeManager();
$ids = static function (string $kind, int $number): string {
  return sprintf('d7a10000-0000-4000-8000-%s%011d', $kind, $number);
};
$ensure = static function (string $type, string $uuid, array $values) use ($manager) {
  $storage = $manager->getStorage($type);
  $existing = $storage->loadByProperties(['uuid' => $uuid]);
  if ($existing) {
    $entity = reset($existing);
    $expected_bundle = $values['bundle'] ?? $values['type'] ?? NULL;
    if ($expected_bundle !== NULL && $entity->bundle() !== $expected_bundle) {
      throw new RuntimeException('Fixture UUID belongs to another bundle: ' . $uuid);
    }
    return $entity;
  }
  $entity = $storage->create(['uuid' => $uuid] + $values);
  if (!$entity instanceof ContentEntityInterface) {
    throw new RuntimeException('Fixture requires a content entity.');
  }
  // OIDC's calculated display name requires an already saved user ID.
  $checks = $type === 'user' ? ['name', 'mail', 'roles'] : [NULL];
  foreach ($checks as $field) {
    $violations = $field === NULL ? $entity->validate() : $entity->get($field)->validate();
    if (count($violations)) {
      throw new RuntimeException((string) $violations);
    }
  }
  $entity->save();
  return $entity;
};

foreach (['news_author', 'news_editor'] as $index => $role) {
  $name = 'fixture_' . $role;
  $uuid = $ids('1', $index + 1);
  if (!$manager->getStorage('user')->loadByProperties(['uuid' => $uuid]) && $manager->getStorage('user')->loadByProperties(['name' => $name])) {
    throw new RuntimeException('Fixture account name is already in use: ' . $name);
  }
  $account = $ensure('user', $uuid, [
    'name' => $name,
    'mail' => $name . '@example.invalid',
    'pass' => bin2hex(random_bytes(24)),
    'status' => 1,
    'roles' => [$role],
  ]);
  if (!$account instanceof UserInterface) {
    throw new RuntimeException('Fixture account has an invalid entity type.');
  }
  if ($role === 'news_author') {
    $author = $account;
    $author_id = $account->id();
  }
}

$directory = 'public://university-fixtures';
if (!\Drupal::service('file_system')->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY)) {
  throw new RuntimeException('Could not prepare fixture directory.');
}
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/aWQAAAAASUVORK5CYII=', TRUE);
$files = [
  ['image', 'field_media_image', 'png', $png],
  ['image', 'field_media_image', 'png', $png],
  ['document', 'field_media_document', 'txt', "Development fixture document.\n"],
];
foreach ($files as $index => [$bundle, $field, $extension, $data]) {
  $number = $index + 1;
  $media_uuid = $ids('2', $number);
  if ($manager->getStorage('media')->loadByProperties(['uuid' => $media_uuid])) {
    continue;
  }
  $uri = $directory . '/fixture-' . $number . '.' . $extension;
  $existing_files = $manager->getStorage('file')->loadByProperties(['uuid' => $ids('5', $number)]);
  if ($existing_files) {
    $file = reset($existing_files);
  }
  else {
    $file = \Drupal::service('file.repository')->writeData($data, $uri, FileExists::Error);
    $file->set('uuid', $ids('5', $number));
    $file->setPermanent();
    $file->save();
  }
  $ensure('media', $media_uuid, [
    'bundle' => $bundle,
    'name' => 'Fixture ' . $bundle . ' ' . $number,
    'status' => 1,
    $field => ['target_id' => $file->id(), 'alt' => 'Fixture image'],
  ]);
}

for ($i = 1; $i <= 2; $i++) {
  $ensure('media', $ids('3', $i), [
    'bundle' => 'cloud_document',
    'name' => 'Fixture cloud document ' . $i,
    'status' => $i === 1,
    'field_share_url' => ['uri' => 'https://' . $host . '/s/fixture' . $i],
  ]);
}
\Drupal::service('account_switcher')->switchTo($author);
for ($i = 1; $i <= 10; $i++) {
  $ensure('node', $ids('4', $i), [
    'type' => 'news',
    'uid' => $author_id,
    'title' => 'Fixture news ' . $i,
    'langcode' => 'uk',
    'status' => $i <= 8,
    'body' => ['value' => '<p>Development fixture news item.</p>', 'format' => 'basic_html'],
  ]);
}
\Drupal::service('account_switcher')->switchBack();
foreach (['user' => ['1', 2], 'media' => ['2', 3], 'node' => ['4', 10]] as $type => [$kind, $count]) {
  for ($i = 1; $i <= $count; $i++) {
    if (!$manager->getStorage($type)->loadByProperties(['uuid' => $ids($kind, $i)])) {
      throw new RuntimeException('Missing fixture ' . $type . ' ' . $i);
    }
  }
}
for ($i = 1; $i <= 2; $i++) {
  if (!$manager->getStorage('media')->loadByProperties(['uuid' => $ids('3', $i)])) {
    throw new RuntimeException('Missing fixture cloud document ' . $i);
  }
}
echo "Development fixtures are present.\n";
