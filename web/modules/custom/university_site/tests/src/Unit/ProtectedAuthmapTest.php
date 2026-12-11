<?php

declare(strict_types=1);

namespace Drupal\Tests\university_site\Unit;

use Drupal\externalauth\AuthmapInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\university_site\Authentication\ProtectedAuthmap;
use Drupal\user\UserInterface;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests protection of the local emergency account in external mappings.
 */
#[Group('university_site')]
final class ProtectedAuthmapTest extends UnitTestCase {

  /**
   * Test accounts cannot acquire external identity mappings.
   */
  public function testStagingTestAccountMappingIsRejected(): void {
    $inner = $this->createMock(AuthmapInterface::class);
    $inner->expects($this->never())->method('save');
    $account = $this->createMock(UserInterface::class);
    $account->method('id')->willReturn('42');
    $account->method('getAccountName')->willReturn('ui-content-editor');
    $guard = new ProtectedAuthmap($inner);
    $this->expectException(\RuntimeException::class);
    $guard->save($account, 'oidc:university_entra', 'synthetic-subject');
  }

  /**
   * Existing mappings to the emergency account must fail closed.
   */
  public function testExistingEmergencyMappingIsRejected(): void {
    $inner = $this->createMock(AuthmapInterface::class);
    $inner->method('getUid')->willReturn(1);
    $guard = new ProtectedAuthmap($inner);
    $this->expectException(\RuntimeException::class);
    $guard->getUid('synthetic-subject', 'oidc:university_entra');
  }

  /**
   * A new external mapping must not be written for the emergency account.
   */
  public function testNewEmergencyMappingIsRejected(): void {
    $inner = $this->createMock(AuthmapInterface::class);
    $inner->expects($this->never())->method('save');
    $account = $this->createMock(UserInterface::class);
    $account->method('id')->willReturn('1');
    $guard = new ProtectedAuthmap($inner);
    $this->expectException(\RuntimeException::class);
    $guard->save($account, 'other-provider', 'synthetic-subject');
  }

  /**
   * Normal users and absent mappings retain their original behavior.
   */
  public function testNormalMappingsArePreserved(): void {
    $inner = $this->createMock(AuthmapInterface::class);
    $inner->method('getUid')->willReturnMap([
      ['known', 'provider', 2],
      ['missing', 'provider', FALSE],
    ]);
    $account = $this->createMock(UserInterface::class);
    $account->method('id')->willReturn('2');
    $inner->expects($this->once())->method('save')->with($account, 'provider', 'known', NULL);
    $guard = new ProtectedAuthmap($inner);
    self::assertSame(2, $guard->getUid('known', 'provider'));
    self::assertFalse($guard->getUid('missing', 'provider'));
    $guard->save($account, 'provider', 'known');
  }

}
