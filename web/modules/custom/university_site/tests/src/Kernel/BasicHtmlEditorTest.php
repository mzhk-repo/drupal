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

  /**
   * Checks both configured toolbars and their text format compatibility.
   */
  public function testExpandedEditorConfigurations(): void {
    $this->installConfig(['system']);
    $this->config('system.theme')->delete();
    $source = new FileStorage(DRUPAL_ROOT . '/../config/sync');
    $toolbar = explode(' ', 'undo redo | heading style | bold italic underline strikethrough subscript superscript removeFormat | alignment | bulletedList numberedList outdent indent | link blockQuote horizontalLine specialCharacters textPartLanguage | insertTable drupalInsertImage drupalMedia | code codeBlock | showBlocks fullscreen sourceEditing');
    foreach (['basic_html', 'full_html'] as $name) {
      $filter_data = $source->read('filter.format.' . $name);
      $editor_data = $source->read('editor.editor.' . $name);
      self::assertIsArray($filter_data);
      self::assertIsArray($editor_data);
      $format = FilterFormat::create($filter_data);
      $format->save();
      $editor = Editor::create($editor_data);
      self::assertSame($toolbar, $editor->getSettings()['toolbar']['items']);
      $violations = CKEditor5::validatePair($editor, $format);
      self::assertCount(0, $violations, (string) $violations);
      $media_filter = $format->filters()->get('media_embed')->getConfiguration();
      self::assertTrue($media_filter['status']);
      self::assertSame(['cloud_document' => 'cloud_document'], $media_filter['settings']['allowed_media_types']);
      self::assertFalse($editor->getSettings()['plugins']['media_media']['allow_view_mode_override']);
    }
  }

  /**
   * Ensures genuine enabled and disabled plugin conflicts remain invalid.
   */
  public function testStylePluginConflicts(): void {
    $this->installConfig(['system']);
    $this->config('system.theme')->delete();
    $source = new FileStorage(DRUPAL_ROOT . '/../config/sync');
    foreach (['basic_html', 'full_html'] as $name) {
      $filter_data = $source->read('filter.format.' . $name);
      $editor_data = $source->read('editor.editor.' . $name);
      self::assertIsArray($filter_data);
      self::assertIsArray($editor_data);
      $format = FilterFormat::create($filter_data);
      $format->save();
      foreach ([TRUE, FALSE] as $alignment_enabled) {
        $editor = Editor::create($editor_data);
        $settings = $editor->getSettings();
        if (!$alignment_enabled) {
          $settings['toolbar']['items'] = array_values(array_diff($settings['toolbar']['items'], ['alignment']));
        }
        $settings['plugins']['ckeditor5_style']['styles'][0]['element'] = '<p class="text-align-center">';
        $editor->setSettings($settings);
        $violations = CKEditor5::validatePair($editor, $format);
        $paths = [];
        foreach ($violations as $violation) {
          $paths[] = $violation->getPropertyPath();
        }
        self::assertContains('settings.plugins.ckeditor5_style.styles.0.element', $paths);
      }
    }
  }

  /**
   * Checks that the server filter preserves the fixture and removes attacks.
   */
  public function testExpandedBasicHtmlFiltering(): void {
    $this->installConfig(['system']);
    $source = new FileStorage(DRUPAL_ROOT . '/../config/sync');
    $data = $source->read('filter.format.basic_html');
    self::assertIsArray($data);
    $format = FilterFormat::create($data);
    $filter = $format->filters()->get('filter_html');
    $fixture = file_get_contents(DRUPAL_ROOT . '/../tests/fixtures/basic-html-editor.html');
    self::assertIsString($fixture);
    $output = (string) $filter->process($fixture, 'uk')->getProcessedText();
    foreach ([
      '<section', 'editorial-section', 'editorial-study', 'editorial-heading',
      'editorial-note', 'text-align-center', 'lang="en"', 'hreflang="en"',
      '<table', 'aria-label', 'scope="col"', 'language-plaintext', '<dl>',
    ] as $expected) {
      self::assertStringContainsString($expected, $output);
    }
    $unsafe = '<script>alert(1)</script><p onclick="alert(1)" style="color:red">x</p><a href="javascript:alert(1)">bad</a>';
    $output = (string) $filter->process($unsafe, 'en')->getProcessedText();
    foreach (['<script', 'onclick', 'style=', 'javascript:'] as $forbidden) {
      self::assertStringNotContainsString($forbidden, $output);
    }
  }

  /**
   * Checks that the editor expansion does not grant Full HTML to editors.
   */
  public function testFormatPermissions(): void {
    $source = new FileStorage(DRUPAL_ROOT . '/../config/sync');
    foreach (['authenticated', 'content_editor', 'news_editor', 'news_author'] as $role) {
      $data = $source->read('user.role.' . $role);
      self::assertIsArray($data);
      self::assertFalse($data['is_admin']);
      self::assertContains('use text format basic_html', $data['permissions']);
      self::assertNotContains('use text format full_html', $data['permissions']);
    }
    $administrator = $source->read('user.role.administrator');
    self::assertIsArray($administrator);
    self::assertTrue($administrator['is_admin']);
  }

}
