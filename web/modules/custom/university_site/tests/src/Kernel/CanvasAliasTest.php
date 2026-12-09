<?php

declare(strict_types=1);

namespace Drupal\Tests\university_site\Kernel;

use Drupal\Core\Entity\EntityStorageException;
use Drupal\KernelTests\KernelTestBase;
use Drupal\path_alias\Entity\PathAlias;
use PHPUnit\Framework\Attributes\Group;

/**
 * Checks that aliases cannot shadow Canvas routes.
 */
#[Group('university_site')]
final class CanvasAliasTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'externalauth', 'oidc', 'path_alias', 'university_site'];

  /**
   * Ensures validation and storage both reject reserved aliases.
   */
  public function testReservedAliases(): void {
    $this->installEntitySchema('user');
    $this->installEntitySchema('path_alias');
    $this->installConfig(['system', 'user']);
    foreach (['/canvas', '/canvas/editor/1', '/en/Canvas/app', '/%63anvas'] as $alias) {
      $entity = PathAlias::create(['path' => '/node/1', 'alias' => $alias, 'langcode' => 'en']);
      self::assertGreaterThan(0, $entity->get('alias')->validate()->count(), $alias);
      try {
        $entity->save();
        self::fail("Alias $alias was saved.");
      }
      catch (EntityStorageException $e) {
        self::assertStringContainsString('Canvas', $e->getMessage());
      }
    }
    $allowed = PathAlias::create(['path' => '/node/1', 'alias' => '/canvas-news', 'langcode' => 'en']);
    self::assertCount(0, $allowed->get('alias')->validate());
    $allowed->save();
  }

}
