<?php

declare(strict_types=1);

namespace Drupal\Tests\university_site\Kernel;

use Drupal\Core\Config\FileStorage;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\KernelTests\KernelTestBase;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\pathauto\Entity\PathautoPattern;
use PHPUnit\Framework\Attributes\Group;

/**
 * Checks the exported news alias configuration through Drupal entities.
 */
#[Group('university_site')]
final class NewsAliasTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'field', 'text', 'user', 'node', 'path', 'path_alias',
    'pathauto', 'token', 'filter', 'language',
  ];

  /**
   * A published news item receives a dated, transliterated public alias.
   */
  public function testPublishedNewsAlias(): void {
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('path_alias');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['system', 'user', 'node', 'pathauto', 'language']);
    ConfigurableLanguage::createFromLangcode('uk')->save();

    $source = new FileStorage(DRUPAL_ROOT . '/../config/sync');
    foreach (['node.type.news', 'pathauto.pattern.news', 'pathauto.settings', 'user.role.anonymous'] as $name) {
      $config = $source->read($name);
      self::assertIsArray($config, "The exported $name configuration must exist.");
      if ($name === 'node.type.news') {
        NodeType::create($config)->save();
      }
      elseif ($name === 'pathauto.pattern.news') {
        PathautoPattern::create($config)->save();
      }
      else {
        $this->container->get('config.factory')->getEditable($name)->setData($config)->save();
      }
    }
    $this->container->get('config.factory')->reset();
    $this->container->get('entity_field.manager')->clearCachedFieldDefinitions();
    $this->container->get('router.builder')->rebuild();

    $created = 1796644800;
    $node = Node::create([
      'type' => 'news',
      'title' => 'Новина',
      'langcode' => 'uk',
      'status' => 1,
      'created' => $created,
      'changed' => $created,
      'path' => ['pathauto' => TRUE],
    ]);
    $node->save();
    $this->container->get('entity_type.manager')->getStorage('node')->resetCache([$node->id()]);
    $node = Node::load($node->id());

    self::assertNotNull($node);
    self::assertTrue($node->isPublished());
    self::assertSame((string) $created, (string) $node->getCreatedTime());
    self::assertSame((string) $created, (string) $node->getChangedTime());
    self::assertTrue($node->access('view', new AnonymousUserSession()));
    self::assertSame('/news/2026-12-07/novyna', $this->container->get('path_alias.manager')
      ->getAliasByPath('/node/' . $node->id(), 'uk'));

    $duplicate = Node::create([
      'type' => 'news',
      'title' => 'Новина',
      'langcode' => 'uk',
      'status' => 0,
      'created' => $created,
      'path' => ['pathauto' => TRUE],
    ]);
    $duplicate->save();
    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $storage->resetCache([$duplicate->id()]);
    $duplicate = Node::load($duplicate->id());
    self::assertNotNull($duplicate);
    self::assertFalse($duplicate->isPublished());
    $aliases = $this->container->get('path_alias.manager');
    $duplicateAlias = $aliases->getAliasByPath('/node/' . $duplicate->id(), 'uk');
    self::assertMatchesRegularExpression('~^/news/2026-12-07/novyna-[0-9]+$~', $duplicateAlias);
    self::assertNotSame($aliases->getAliasByPath('/node/' . $node->id(), 'uk'), $duplicateAlias);
    self::assertSame('/node/' . $duplicate->id(), $aliases->getPathByAlias($duplicateAlias, 'uk'));

    $node->setTitle('Змінена новина');
    $node->save();
    $aliases->cacheClear();
    self::assertSame('/news/2026-12-07/novyna', $aliases->getAliasByPath('/node/' . $node->id(), 'uk'));
    self::assertSame('/node/' . $node->id(), $aliases->getPathByAlias('/news/2026-12-07/novyna', 'uk'));
  }

}
