<?php

declare(strict_types=1);

namespace Drupal\Tests\university_site\Unit;

use Drupal\Tests\UnitTestCase;
use Drupal\Core\Site\Settings;
use Drupal\university_site\Authentication\LocalUserAuthentication;
use Drupal\user\UserAuthenticationInterface;
use Drupal\user\UserAuthInterface;
use Drupal\user\UserInterface;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests password authentication for the local emergency account.
 */
#[Group('university_site')]
final class LocalUserAuthenticationTest extends UnitTestCase {

  /**
   * Staging permits normal password authentication when enabled.
   */
  public function testStagingLocalAuthentication(): void {
    $inner = $this->createMockForIntersectionOfInterfaces([UserAuthenticationInterface::class, UserAuthInterface::class]);
    $account = $this->createMock(UserInterface::class);
    $account->method('id')->willReturn('42');
    $inner->method('authenticateAccount')->willReturnCallback(static fn($user, $password): bool => $password === 'correct');
    $guard = new LocalUserAuthentication($inner);
    new Settings([]);
    self::assertFalse($guard->authenticateAccount($account, 'correct'));
    new Settings(['university_staging_local_login' => TRUE]);
    self::assertTrue($guard->authenticateAccount($account, 'correct'));
    self::assertFalse($guard->authenticateAccount($account, 'wrong'));
    new Settings([]);
  }

  /**
   * Passwords for other accounts must not be checked or accepted.
   */
  public function testPasswordAuthenticationIsRestrictedToUserOne(): void {
    $inner = $this->createMockForIntersectionOfInterfaces([UserAuthenticationInterface::class, UserAuthInterface::class]);
    $emergency = $this->createMock(UserInterface::class);
    $emergency->method('id')->willReturn('1');
    $other = $this->createMock(UserInterface::class);
    $other->method('id')->willReturn('2');
    $inner->method('lookupAccount')->willReturnMap([
      ['emergency', $emergency],
      ['other', $other],
      ['missing', FALSE],
    ]);
    $inner->expects($this->exactly(2))->method('authenticateAccount')->with($emergency, 'synthetic-password')->willReturn(TRUE);
    $guard = new LocalUserAuthentication($inner);
    self::assertFalse($guard->authenticateAccount($other, 'synthetic-password'));
    self::assertTrue($guard->authenticateAccount($emergency, 'synthetic-password'));
    self::assertFalse($guard->authenticate('other', 'synthetic-password'));
    self::assertFalse($guard->authenticate('missing', 'synthetic-password'));
    self::assertSame(1, $guard->authenticate('emergency', 'synthetic-password'));
  }

}
