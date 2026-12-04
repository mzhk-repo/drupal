<?php

declare(strict_types=1);

namespace Drupal\Tests\university_site\Unit;

use Drupal\externalauth\ExternalAuthInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\university_site\Authentication\ProtectedExternalAuth;
use Drupal\user\UserInterface;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the ban on linking existing accounts through OIDC.
 */
#[Group('university_site')]
final class ProtectedExternalAuthTest extends UnitTestCase {

  /**
   * External callers must not finalize an emergency-account login.
   */
  public function testEmergencyAccountCannotBeLoggedInExternally(): void {
    $inner = $this->createMock(ExternalAuthInterface::class);
    $inner->expects($this->never())->method('userLoginFinalize');
    $account = $this->createMock(UserInterface::class);
    $account->method('id')->willReturn('1');
    $guard = new ProtectedExternalAuth($inner);
    $this->expectException(\RuntimeException::class);
    $guard->userLoginFinalize($account, 'synthetic-sub', 'oidc:generic');
  }

  /**
   * OIDC account linking is rejected before a mapping is written.
   */
  public function testOidcCannotLinkAnExistingAccount(): void {
    $inner = $this->createMock(ExternalAuthInterface::class);
    $inner->expects($this->never())->method('linkExistingAccount');
    $guard = new ProtectedExternalAuth($inner);
    $this->expectException(\RuntimeException::class);
    $guard->linkExistingAccount('synthetic-sub', 'oidc:generic', $this->createMock(UserInterface::class));
  }

  /**
   * Non-OIDC providers retain the existing linking behavior.
   */
  public function testOtherProvidersRetainLinkingBehavior(): void {
    $inner = $this->createMock(ExternalAuthInterface::class);
    $account = $this->createMock(UserInterface::class);
    $inner->expects($this->once())->method('linkExistingAccount')->with('subject', 'other', $account, NULL)->willReturn(TRUE);
    $guard = new ProtectedExternalAuth($inner);
    self::assertTrue($guard->linkExistingAccount('subject', 'other', $account));
  }

}
