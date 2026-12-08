<?php

declare(strict_types=1);

namespace Drupal\Tests\university_site\Kernel;

use Drupal\Core\Entity\EntityStorageException;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\media\Entity\Media;
use Drupal\media\Entity\MediaType;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests validation when saving cloud document media.
 */
#[Group('university_site')]
final class ShareUrlTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'field', 'file', 'image', 'media', 'link', 'filter',
    'text', 'externalauth', 'oidc', 'university_site', 'media_entity_link',
  ];

  /**
   * Rejects an invalid URL during validation and save.
   */
  public function testShareUrlConstraintAndSave(): void {
    putenv('OPENCLOUD_HOST=cloud.example.org');
    $this->installEntitySchema('user');
    $this->installEntitySchema('media');
    $this->installEntitySchema('file');
    $this->installSchema('file', ['file_usage']);
    $this->installConfig(['system', 'user', 'media']);
    FieldStorageConfig::create(['field_name' => 'field_share_url', 'entity_type' => 'media', 'type' => 'link'])->save();
    MediaType::create([
      'id' => 'cloud_document',
      'label' => 'Cloud document',
      'source' => 'link',
      'source_configuration' => ['source_field' => 'field_share_url'],
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_share_url',
      'entity_type' => 'media',
      'bundle' => 'cloud_document',
      'label' => 'URL',
      'required' => TRUE,
    ])->save();
    $valid = Media::create([
      'bundle' => 'cloud_document',
      'name' => 'Valid',
      'field_share_url' => ['uri' => 'https://cloud.example.org/s/token'],
    ]);
    self::assertCount(0, $valid->get('field_share_url')->validate());
    $valid->save();
    $invalid = Media::create([
      'bundle' => 'cloud_document',
      'name' => 'Invalid',
      'field_share_url' => ['uri' => 'https://evil.example/s/token'],
    ]);
    self::assertGreaterThan(0, count($invalid->get('field_share_url')->validate()));
    $this->expectException(EntityStorageException::class);
    $invalid->save();
  }

}
