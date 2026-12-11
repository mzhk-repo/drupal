<?php

declare(strict_types=1);

namespace Drupal\Tests\university_site\Unit;

use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Verifies the structural part of AI translation output.
 */
#[Group('university_site')]
final class TranslationHtmlStructureTest extends UnitTestCase {

  /**
   * Compares Basic and Full HTML without treating translated text as drift.
   */
  #[DataProvider('htmlProvider')]
  public function testPreservesTechnicalHtml(string $source, string $translation): void {
    self::assertSame($this->signature($source), $this->signature($translation));
  }

  /**
   * Fails when a translation changes a technical URL or Media UUID.
   */
  public function testDetectsTechnicalAttributeDrift(): void {
    $source = '<p class="lead"><a href="/news">Новини</a><drupal-media data-entity-uuid="media-1" data-entity-type="media"></drupal-media></p>';
    $translation = '<p class="changed"><a href="https://evil.example/news">News</a><drupal-media data-entity-uuid="media-2" data-entity-type="media"></drupal-media></p>';

    self::assertNotSame($this->signature($source), $this->signature($translation));
  }

  /**
   * Fails when a translation moves a child to a different parent.
   */
  public function testDetectsNestingDrift(): void {
    $source = '<section><p><strong>Source</strong></p><ul><li>Item</li></ul></section>';
    $translation = '<section><p>Source</p><ul><li><strong>Item</strong></li></ul></section>';

    self::assertNotSame($this->signature($source), $this->signature($translation));
  }

  /**
   * Supplies representative Basic and Full HTML fixtures.
   *
   * @return array<string, array{string, string}>
   *   Translation fixture pairs.
   */
  public static function htmlProvider(): array {
    return [
      'basic-html' => [
        '<section class="editorial-section" id="study"><h2 id="heading">Навчальна інформація</h2><p class="note">Текст <img data-entity-uuid="file-1" data-entity-type="file" src="/files/image.png" alt="Зображення"><drupal-media data-entity-uuid="media-1" data-entity-type="media"></drupal-media></p><pre><code>literal &lt;sample&gt;</code></pre></section>',
        '<section class="editorial-section" id="study"><h2 id="heading">Study information</h2><p class="note">Text <img data-entity-uuid="file-1" data-entity-type="file" src="/files/image.png" alt="Image"><drupal-media data-entity-uuid="media-1" data-entity-type="media"></drupal-media></p><pre><code>literal &lt;sample&gt;</code></pre></section>',
      ],
      'full-html' => [
        '<table class="table" style="width:75%" aria-label="Розклад"><caption>Заняття</caption><tr><th rowspan="2">День</th><td colspan="2"><a href="https://cloud.example.org/s/abc">Документ</a></td></tr></table>',
        '<table class="table" style="width:75%" aria-label="Schedule"><caption>Classes</caption><tr><th rowspan="2">Day</th><td colspan="2"><a href="https://cloud.example.org/s/abc">Document</a></td></tr></table>',
      ],
    ];
  }

  /**
   * Builds a recursive signature that excludes human-readable attribute text.
   *
   * @return list<array{string, string, array<string, string>, string}>
   *   Element paths, names, technical attributes and protected code text.
   */
  private function signature(string $html): array {
    $document = new \DOMDocument();
    $previous = libxml_use_internal_errors(TRUE);
    $document->loadHTML('<!doctype html><html><body>' . $html . '</body></html>');
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    $signature = [];
    $visit = static function (\DOMElement $element, string $path) use (&$visit, &$signature): void {
      $attributes = [];
      foreach ($element->attributes as $attribute) {
        $attributes[$attribute->name] = in_array(
          $attribute->name,
          ['alt', 'title', 'aria-label', 'data-caption'],
          TRUE,
        ) ? '<translated>' : $attribute->value;
      }
      ksort($attributes);
      $current = $path . '/' . $element->tagName;
      $code = in_array($element->tagName, ['pre', 'code'], TRUE)
        ? $element->textContent
        : '';
      $signature[] = [$current, $element->tagName, $attributes, $code];
      foreach ($element->childNodes as $child) {
        if ($child instanceof \DOMElement) {
          $visit($child, $current);
        }
      }
    };
    $body = $document->getElementsByTagName('body')->item(0);
    if ($body instanceof \DOMElement) {
      foreach ($body->childNodes as $child) {
        if ($child instanceof \DOMElement) {
          $visit($child, '/html/body');
        }
      }
    }
    return $signature;
  }

}
