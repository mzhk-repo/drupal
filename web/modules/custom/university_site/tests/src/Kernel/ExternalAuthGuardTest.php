<?php

declare(strict_types=1);

namespace Drupal\Tests\university_site\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\User;
use PHPUnit\Framework\Attributes\Group;

/**
 * Exercises external authentication guards with Drupal's real storage.
 */
#[Group('university_site')]
final class ExternalAuthGuardTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'externalauth', 'oidc', 'university_site'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installSchema('externalauth', ['authmap']);
    $this->installConfig(['system', 'user']);
  }

  /**
   * Real externalauth must reject existing and new uid-1 mappings.
   */
  public function testEmergencyAccountAndRegistration(): void {
    $one = User::create(['uid' => 1, 'name' => 'synthetic-admin']);
    $one->save();
    $this->container->get('database')->insert('authmap')->fields([
      'uid' => 1,
      'provider' => 'oidc:university_entra',
      'authname' => 'synthetic-existing',
    ])->execute();
    $auth = $this->container->get('externalauth.externalauth');
    try {
      $auth->load('synthetic-existing', 'oidc:university_entra');
      self::fail('The existing mapping to uid 1 must be rejected.');
    }
    catch (\RuntimeException $e) {
      self::assertSame('External mapping for the emergency account is forbidden.', $e->getMessage());
    }
    try {
      $this->container->get('externalauth.authmap')->save($one, 'other-provider', 'synthetic-new');
      self::fail('A new mapping to uid 1 must be rejected.');
    }
    catch (\RuntimeException $e) {
      self::assertSame('External mapping for the emergency account is forbidden.', $e->getMessage());
    }
    $account = $auth->register('synthetic-sub', 'oidc:university_entra', ['name' => 'synthetic-user']);
    self::assertNotSame('1', (string) $account->id());
    self::assertSame($account->id(), $auth->load('synthetic-sub', 'oidc:university_entra')->id());
    try {
      $auth->linkExistingAccount('other-sub', 'oidc:generic', $account);
      self::fail('OIDC must not link an existing account.');
    }
    catch (\RuntimeException $e) {
      self::assertSame('Linking existing accounts through OIDC is forbidden.', $e->getMessage());
    }
  }

}
