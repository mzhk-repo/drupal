<?php

declare(strict_types=1);

namespace Drupal\Tests\university_site\Functional;

use Drupal\Core\Cache\Cache;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\media\Entity\Media;
use Drupal\media\Entity\MediaType;
use Drupal\Tests\BrowserTestBase;
use Drupal\user\Entity\Role;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the public document redirect route.
 */
#[Group('university_site')]
#[RunTestsInSeparateProcesses]
final class DocRedirectControllerTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['media', 'link', 'page_cache', 'media_entity_link', 'university_site'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    putenv('OPENCLOUD_HOST=cloud.example.org');
    parent::setUp();
    chmod($this->siteDirectory . '/settings.php', 0666);
    file_put_contents($this->siteDirectory . '/settings.php', "\nputenv('OPENCLOUD_HOST=cloud.example.org');\n", FILE_APPEND);
    FieldStorageConfig::create(['field_name' => 'field_share_url', 'entity_type' => 'media', 'type' => 'link'])->save();
    foreach (['cloud_document', 'other_document'] as $bundle) {
      MediaType::create([
        'id' => $bundle,
        'label' => $bundle,
        'source' => 'link',
        'source_configuration' => ['source_field' => 'field_share_url'],
      ])->save();
      FieldConfig::create([
        'field_name' => 'field_share_url',
        'entity_type' => 'media',
        'bundle' => $bundle,
        'label' => 'Share URL',
        'required' => TRUE,
      ])->save();
    }
    Role::load('anonymous')->grantPermission('view media')->save();
    $this->getSession()->start();
    /** @var \Behat\Mink\Driver\BrowserKitDriver<object, object> $driver */
    $driver = $this->getSession()->getDriver();
    $driver->getClient()->followRedirects(FALSE);
    $this->maximumMetaRefreshCount = 0;
  }

  /**
   * Checks redirects, access, URL validation and cache bypass.
   */
  public function testDocumentRedirect(): void {
    $this->drupalGet('/user/login');
    self::assertStringNotContainsString('no-store', (string) $this->getSession()->getResponseHeader('Cache-Control'));
    $url = 'https://cloud.example.org/s/first';
    $media = Media::create([
      'bundle' => 'cloud_document',
      'name' => 'Document',
      'field_share_url' => ['uri' => $url],
      'status' => 1,
    ]);
    $media->save();
    $path = '/doc/' . $media->id();
    $this->drupalGet($path);
    self::assertSame(302, $this->getSession()->getStatusCode(), $this->getSession()->getPage()->getContent());
    $this->assertSession()->responseHeaderEquals('Location', $url);
    $this->assertSession()->responseHeaderContains('Cache-Control', 'no-store');
    $this->assertSession()->responseHeaderContains('Cache-Control', 'max-age=0');
    $this->assertSession()->responseHeaderNotEquals('X-Drupal-Cache', 'HIT');

    /** @var \Behat\Mink\Driver\BrowserKitDriver<object, object> $driver */
    $driver = $this->getSession()->getDriver();
    $driver->getClient()->request('HEAD', $this->baseUrl . $path);
    $this->assertSession()->statusCodeEquals(302);
    $this->assertSession()->responseHeaderEquals('Location', $url);

    $media->set('field_share_url', 'https://cloud.example.org/s/second')->save();
    $this->drupalGet($path);
    $this->assertSession()->responseHeaderEquals('Location', 'https://cloud.example.org/s/second');
    $media->setUnpublished()->save();
    $this->drupalGet($path);
    self::assertContains($this->getSession()->getStatusCode(), [403, 404]);
    $this->assertSession()->responseHeaderContains('Content-Type', 'text/plain');
    $this->assertSession()->responseHeaderContains('Cache-Control', 'no-store');
    $this->assertSession()->responseHeaderContains('Cache-Control', 'max-age=0');
    self::assertSame('Not found', $this->getSession()->getPage()->getText());

    $media->setPublished()->save();
    $this->drupalGet($path);
    $this->assertSession()->statusCodeEquals(302);
    $this->assertSession()->responseHeaderNotEquals('X-Drupal-Cache', 'HIT');

    $this->drupalGet('/doc/999999');
    $this->assertSession()->statusCodeEquals(404);
    $this->assertSession()->responseHeaderContains('Content-Type', 'text/plain');
    $this->assertSession()->responseHeaderContains('Cache-Control', 'no-store');
    $this->assertSession()->responseHeaderContains('Cache-Control', 'max-age=0');
    $this->drupalGet('/doc/999999');
    $this->assertSession()->responseHeaderNotEquals('X-Drupal-Cache', 'HIT');
    $other = Media::create([
      'bundle' => 'other_document',
      'name' => 'Other',
      'field_share_url' => ['uri' => $url],
      'status' => 1,
    ]);
    $other->save();
    $this->drupalGet('/doc/' . $other->id());
    $this->assertSession()->statusCodeEquals(404);
    $this->assertSession()->responseHeaderContains('Content-Type', 'text/plain');

    Role::load('anonymous')->revokePermission('view media')->save();
    $this->drupalGet($path);
    $this->assertSession()->statusCodeEquals(403);
    $this->assertSession()->responseHeaderContains('Content-Type', 'text/plain');
    $this->assertSession()->responseHeaderContains('Cache-Control', 'no-store');
    $this->assertSession()->responseHeaderContains('Cache-Control', 'max-age=0');
    Role::load('anonymous')->grantPermission('view media')->save();

    $this->container->get('database')->update('media__field_share_url')
      ->fields(['field_share_url_uri' => 'https://other.example.org/s/token'])
      ->condition('entity_id', $media->id())->execute();
    $this->container->get('database')->update('media_revision__field_share_url')
      ->fields(['field_share_url_uri' => 'https://other.example.org/s/token'])
      ->condition('entity_id', $media->id())->execute();
    Cache::invalidateTags($media->getCacheTags());
    $this->container->get('entity_type.manager')->getStorage('media')->resetCache([$media->id()]);
    self::assertSame('https://other.example.org/s/token', Media::load($media->id())->get('field_share_url')->uri);
    $this->drupalGet($path);
    self::assertContains($this->getSession()->getStatusCode(), [403, 404]);
    $this->assertSession()->responseHeaderContains('Content-Type', 'text/plain');
    self::assertSame('Not found', $this->getSession()->getPage()->getText());
    $this->container->get('database')->update('media__field_share_url')
      ->fields(['field_share_url_uri' => $url])
      ->condition('entity_id', $media->id())->execute();
    $this->container->get('database')->update('media_revision__field_share_url')
      ->fields(['field_share_url_uri' => $url])
      ->condition('entity_id', $media->id())->execute();
    Cache::invalidateTags($media->getCacheTags());
    file_put_contents($this->siteDirectory . '/settings.php', "\nputenv('OPENCLOUD_HOST');\n", FILE_APPEND);
    $this->drupalGet($path);
    self::assertContains($this->getSession()->getStatusCode(), [403, 404]);
    $this->assertSession()->responseHeaderContains('Content-Type', 'text/plain');
    self::assertSame('Not found', $this->getSession()->getPage()->getText());
  }

}
