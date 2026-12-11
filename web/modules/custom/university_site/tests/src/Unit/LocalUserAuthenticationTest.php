<?php

declare(strict_types=1);

namespace Drupal\Tests\university_site\Unit;

use Drupal\Tests\UnitTestCase;
use Drupal\Core\Site\Settings;
use Drupal\externalauth\AuthmapInterface;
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
   * The staging exception is limited to explicitly named test users.
   */
  public function testStagingLocalLoginIsExplicitlyGated(): void {
    $inner = $this->createMockForIntersectionOfInterfaces([UserAuthenticationInterface::class, UserAuthInterface::class]);
    $account = $this->createMock(UserInterface::class);
    $account->method('id')->willReturn('42');
    $account->method('getAccountName')->willReturn('ui-content-editor');
    $inner->method('authenticateAccount')->willReturn(TRUE);
    $authmap = $this->createMock(AuthmapInterface::class);
    $authmap->method('getAll')->willReturn(['oidc:university_entra' => 'synthetic']);
    $guard = new LocalUserAuthentication($inner, $authmap);
    new Settings([]);
    self::assertFalse($guard->authenticateAccount($account, 'synthetic-password'));
    new Settings(['university_staging_local_login' => TRUE, 'university_deploy_environment' => 'production']);
    self::assertFalse($guard->authenticateAccount($account, 'synthetic-password'));
    new Settings(['university_staging_local_login' => TRUE, 'university_deploy_environment' => 'development']);
    self::assertFalse($guard->authenticateAccount($account, 'synthetic-password'));
    $unmapped = $this->createMock(AuthmapInterface::class);
    $unmapped->method('getAll')->willReturn([]);
    self::assertTrue((new LocalUserAuthentication($inner, $unmapped))->authenticateAccount($account, 'synthetic-password'));
    $entra = $this->createMock(UserInterface::class);
    $entra->method('id')->willReturn('43');
    $entra->method('getAccountName')->willReturn('ordinary-entra-user');
    self::assertFalse((new LocalUserAuthentication($inner, $unmapped))->authenticateAccount($entra, 'synthetic-password'));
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
    $guard = new LocalUserAuthentication($inner, $this->createMock(AuthmapInterface::class));
    self::assertFalse($guard->authenticateAccount($other, 'synthetic-password'));
    self::assertTrue($guard->authenticateAccount($emergency, 'synthetic-password'));
    self::assertFalse($guard->authenticate('other', 'synthetic-password'));
    self::assertFalse($guard->authenticate('missing', 'synthetic-password'));
    self::assertSame(1, $guard->authenticate('emergency', 'synthetic-password'));
  }

}
