<?php

declare(strict_types=1);

namespace Drupal\Tests\university_site\Kernel;

use Drupal\ckeditor5\Plugin\Editor\CKEditor5;
use Drupal\Core\Config\FileStorage;
use Drupal\editor\Entity\Editor;
use Drupal\filter\Entity\FilterFormat;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Checks the exported Basic HTML editor and media filter together.
 */
#[Group('university_site')]
final class BasicHtmlEditorTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'filter', 'editor', 'ckeditor5', 'media',
    'media_library', 'views',
  ];

  /**
   * The editor configuration must pass Drupal's complete validation.
   */
  public function testBasicHtmlMediaConfiguration(): void {
    $this->installConfig(['system']);
    $this->config('system.theme')->delete();
    $source = new FileStorage(DRUPAL_ROOT . '/../config/sync');
    $filter_data = $source->read('filter.format.basic_html');
    $editor_data = $source->read('editor.editor.basic_html');
    self::assertIsArray($filter_data);
    self::assertIsArray($editor_data);
    $format = FilterFormat::create($filter_data);
    $format->save();
    $editor = Editor::create($editor_data);
    $violations = CKEditor5::validatePair($editor, $format);
    self::assertCount(0, $violations, (string) $violations);
    self::assertContains('drupalMedia', $editor->getSettings()['toolbar']['items']);
    $media_filter = $format->filters()->get('media_embed')->getConfiguration();
    self::assertTrue($media_filter['status']);
    self::assertContains('cloud_document', $media_filter['settings']['allowed_media_types']);
  }

}
