<?php

declare(strict_types=1);

namespace Drupal\Tests\university_site\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the portal's Dublin Core tag names.
 */
#[Group('university_site')]
final class DublinCoreMetatagTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'field', 'text', 'filter', 'token', 'metatag', 'metatag_dc', 'metatag_open_graph',
    'schema_metatag', 'schema_article', 'externalauth', 'oidc', 'university_site',
  ];

  /**
   * The plugin manager emits DC names for the core element set.
   */
  public function testDublinCoreTagNames(): void {
    $manager = $this->container->get('plugin.manager.metatag.tag');
    $plugin = $manager->createInstance('dcterms_title');
    $plugin->setValue('Example');
    $output = $plugin->output();
    self::assertSame('DC.title', $output['#attributes']['name']);
    self::assertSame('Example', $output['#attributes']['content']);
    self::assertSame('og:title', $manager->getDefinition('og_title')['name']);
    $language = $manager->createInstance('university_schema_article_in_language');
    $language->setValue('uk');
    $output = $language->output();
    self::assertSame('inLanguage', $output['#attributes']['name']);
    self::assertSame('uk', $output['#attributes']['content']);

    $publisher = $manager->createInstance('schema_article_publisher');
    $publisher->setValue([
      '@type' => 'Organization',
      '@id' => 'https://example.invalid/#organization',
      'name' => 'Example University',
    ]);
    $output = $publisher->output();
    self::assertSame('publisher', $output['#attributes']['name']);
    self::assertSame('Organization', $output['#attributes']['content']['@type']);
    self::assertSame('https://example.invalid/#organization', $output['#attributes']['content']['@id']);
    self::assertSame('Example University', $output['#attributes']['content']['name']);
  }

}
