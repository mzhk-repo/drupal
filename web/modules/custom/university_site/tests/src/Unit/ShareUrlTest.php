<?php

declare(strict_types=1);

namespace Drupal\Tests\university_site\Unit;

use Drupal\Tests\UnitTestCase;
use Drupal\university_site\Validator\ShareUrl;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the OpenCloud URL policy.
 */
#[Group('university_site')]
final class ShareUrlTest extends UnitTestCase {

  /**
   * Checks allowed and rejected URLs.
   */
  public function testAllowedShareUrls(): void {
    $validator = new ShareUrl('cloud.example.org');
    self::assertTrue($validator->isValid('https://cloud.example.org/s/abc123'));
    self::assertTrue($validator->isValid('https://cloud.example.org:443/s/abc123'));
    self::assertFalse((new ShareUrl(''))->isValid('https://cloud.example.org/s/abc123'));
    foreach ([
      'http://cloud.example.org/s/abc',
      'https://other.example.org/s/abc',
      'https://cloud.example.org:444/s/abc',
      'https://cloud.example.org/other/abc',
      'https://cloud.example.org.evil/..@cloud.example.org',
      'https://evil@cloud.example.org/s/abc',
      'https://user:password@cloud.example.org/s/abc',
      'https://cloud.example.org/s/abc?next=evil',
      'https://cloud.example.org/s/abc#fragment',
      'https://cloud.example.org/s/abc/extra',
      'https://cloud.example.org/s/',
    ] as $url) {
      self::assertFalse($validator->isValid($url), $url);
    }
  }

}
