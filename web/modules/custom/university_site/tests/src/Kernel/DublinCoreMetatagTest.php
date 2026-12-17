<?php

declare(strict_types=1);

namespace Drupal\Tests\university_site\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\schema_metatag\SchemaMetatagManager;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests the portal's Dublin Core tag names.
 */
#[Group('university_site')]
final class DublinCoreMetatagTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'field', 'text', 'filter', 'language', 'node', 'token', 'metatag', 'metatag_dc',
    'metatag_dc_advanced', 'metatag_open_graph', 'schema_metatag', 'schema_article',
    'schema_organization', 'externalauth', 'oidc', 'university_site',
  ];

  /**
   * The plugin manager emits DC names for the core element set.
   */
  public function testDublinCoreTagNames(): void {
    $manager = $this->container->get('plugin.manager.metatag.tag');
    $elements = [
      'contributor', 'coverage', 'creator', 'date', 'description', 'format',
      'identifier', 'language', 'publisher', 'relation', 'rights', 'source',
      'subject', 'title', 'type',
    ];
    foreach ($elements as $element) {
      $plugin = $manager->createInstance('dcterms_' . $element);
      $plugin->setValue('https://example.invalid/test');
      $output = $plugin->output();
      self::assertSame('DC.' . $element, $output['#attributes']['name']);
      self::assertSame('https://example.invalid/test', $output['#attributes']['content']);
    }
    self::assertSame('og:title', $manager->getDefinition('og_title')['name']);
    self::assertSame('dcterms.hasFormat', $manager->getDefinition('dcterms_has_format')['name']);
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

  /**
   * Serializes organization and article data through Schema Metatag.
   */
  public function testOrganizationAndNewsJsonLd(): void {
    $manager = $this->container->get('plugin.manager.metatag.tag');
    $id = 'https://example.invalid/#organization';
    $names = [
      'uk' => 'Львівський державний університет безпеки життєдіяльності',
      'en' => 'Lviv State University of Life Safety',
    ];
    foreach ($names as $langcode => $name) {
      $values = [
        'schema_organization_type' => 'CollegeOrUniversity',
        'schema_organization_id' => $id,
        'schema_organization_name' => $name,
        'schema_article_type' => 'NewsArticle',
        'schema_article_headline' => 'Example news',
        'university_schema_article_in_language' => $langcode,
        'schema_article_publisher' => [
          '@type' => 'Organization',
          '@id' => $id,
          'name' => $name,
        ],
      ];
      $elements = [];
      foreach ($values as $plugin_id => $value) {
        $plugin = $manager->createInstance($plugin_id);
        $plugin->setValue($value);
        $elements[$plugin_id] = [$plugin->output()];
      }
      $json = SchemaMetatagManager::encodeJsonld(SchemaMetatagManager::parseJsonld($elements));
      $data = json_decode($json, TRUE, 512, JSON_THROW_ON_ERROR);
      self::assertSame('https://schema.org', $data['@context']);
      self::assertCount(2, $data['@graph']);
      [$university, $article] = $data['@graph'];
      self::assertSame('CollegeOrUniversity', $university['@type']);
      self::assertSame($id, $university['@id']);
      self::assertSame($name, $university['name']);
      self::assertSame('NewsArticle', $article['@type']);
      self::assertSame($langcode, $article['inLanguage']);
      self::assertSame('Organization', $article['publisher']['@type']);
      self::assertSame($id, $article['publisher']['@id']);
      self::assertSame($name, $article['publisher']['name']);
    }
  }

  /**
   * Replaces tokens inside the serialized publisher before emitting JSON-LD.
   */
  public function testPublisherTokenSerialization(): void {
    $this->installConfig(['system', 'language', 'metatag']);
    ConfigurableLanguage::createFromLangcode('uk')->save();
    $names = ['uk' => 'Львівський університет', 'en' => 'Lviv University'];
    $this->config('system.site')->set('name', $names['uk'])->save();
    /** @var \Drupal\language\ConfigurableLanguageManagerInterface $language_manager */
    $language_manager = $this->container->get('language_manager');
    $language_manager->getLanguageConfigOverride('en', 'system.site')->set('name', $names['en'])->save();
    $request = Request::create('https://example.invalid/news');
    $this->container->get('request_stack')->push($request);
    $this->container->get('router.request_context')->fromRequest($request);
    $this->container->get('router.request_context')->setCompleteBaseUrl('https://example.invalid');
    $tags = [
      'schema_article_type' => 'NewsArticle',
      'schema_article_headline' => 'News',
      'schema_article_publisher' => SchemaMetatagManager::serialize([
        '@type' => 'Organization',
        '@id' => '[site:base-url]/#organization',
        'name' => '[site:name]',
      ]),
    ];
    foreach ($names as $langcode => $name) {
      $language_manager->setConfigOverrideLanguage($language_manager->getLanguage($langcode));
      $raw = $this->container->get('metatag.manager')->generateRawElements($tags);
      $elements = array_map(static fn(array $element): array => [$element], $raw);
      $json = SchemaMetatagManager::encodeJsonld(SchemaMetatagManager::parseJsonld($elements));
      $article = json_decode($json, TRUE, 512, JSON_THROW_ON_ERROR)['@graph'][0];
      self::assertSame('NewsArticle', $article['@type']);
      self::assertSame('https://example.invalid/#organization', $article['publisher']['@id']);
      self::assertSame($name, $article['publisher']['name']);
    }
    $this->container->get('request_stack')->pop();
  }

  /**
   * Uses the language of each translated news entity in JSON-LD.
   */
  public function testNewsTranslationLanguageToken(): void {
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['system', 'user', 'node', 'language', 'metatag']);
    ConfigurableLanguage::createFromLangcode('uk')->save();
    NodeType::create(['type' => 'news', 'name' => 'News'])->save();
    $node = Node::create([
      'type' => 'news',
      'langcode' => 'uk',
      'title' => 'Новина',
      'status' => 1,
    ]);
    $node->addTranslation('en', ['title' => 'News', 'status' => 1]);
    $node->save();
    $manager = $this->container->get('metatag.manager');
    foreach (['uk', 'en'] as $langcode) {
      $raw = $manager->generateRawElements([
        'schema_article_type' => 'NewsArticle',
        'schema_article_headline' => '[node:title]',
        'university_schema_article_in_language' => '[node:langcode]',
      ], $node->getTranslation($langcode));
      $elements = array_map(static fn(array $element): array => [$element], $raw);
      $json = SchemaMetatagManager::encodeJsonld(SchemaMetatagManager::parseJsonld($elements));
      $article = json_decode($json, TRUE, 512, JSON_THROW_ON_ERROR)['@graph'][0];
      self::assertSame('NewsArticle', $article['@type']);
      self::assertSame($langcode, $article['inLanguage']);
      $empty = $manager->generateRawElements([
        'og_description' => '[node:summary]',
        'schema_article_description' => '[node:summary]',
      ], $node->getTranslation($langcode));
      self::assertArrayNotHasKey('og_description', $empty);
      self::assertArrayNotHasKey('schema_article_description', $empty);
    }
  }

}
