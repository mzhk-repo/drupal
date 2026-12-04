<?php

declare(strict_types=1);

namespace Drupal\Tests\university_site\Unit;

use Drupal\Tests\UnitTestCase;
use Drupal\university_site\Access\ResetLoginAccess;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests emergency reset-login access.
 */
#[Group('university_site')]
final class ResetLoginAccessTest extends UnitTestCase {

  /**
   * Only the local emergency account may use reset-login links.
   */
  public function testOnlyUserOneMayAccessResetLogin(): void {
    $access = new ResetLoginAccess();
    self::assertTrue($access->access('1')->isAllowed());
    self::assertTrue($access->access('2')->isForbidden());
    self::assertTrue($access->access('01')->isForbidden());
  }

}
