<?php

declare(strict_types=1);

namespace Drupal\Tests\university_site\Kernel;

use Drupal\Core\Config\FileStorage;
use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\Role;
use PHPUnit\Framework\Attributes\Group;

/**
 * Checks the exported editorial roles through the Drupal role API.
 */
#[Group('university_site')]
final class RolePermissionsTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user'];

  /**
   * Editorial roles must not have administrative permissions.
   */
  public function testEditorialRolesHaveNoAdministrativePermissions(): void {
    $source = new FileStorage(DRUPAL_ROOT . '/../config/sync');
    self::assertFalse($source->exists('user.role.news_moderator'));
    foreach (['content_editor', 'news_editor', 'news_author'] as $id) {
      $config = $source->read('user.role.' . $id);
      self::assertIsArray($config, "The exported $id role must exist.");
      $this->container->get('config.storage')->write('user.role.' . $id, $config);
      $role = Role::load($id);
      self::assertNotNull($role);
      self::assertFalse($role->isAdmin());
      if ($id === 'news_editor') {
        self::assertTrue($role->hasPermission('delete any news content'));
      }
      elseif ($id === 'news_author') {
        self::assertFalse($role->hasPermission('delete any news content'));
      }
      self::assertSame(
        $id === 'news_editor',
        $role->hasPermission('edit any news content'),
      );
      self::assertTrue($role->hasPermission('create ai content translation'));
      self::assertFalse($role->hasPermission('use text format full_html'));
      foreach ($role->getPermissions() as $permission) {
        self::assertStringStartsNotWith('administer ', $permission);
      }
    }
  }

}
