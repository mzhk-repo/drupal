<?php

declare(strict_types=1);

namespace Drupal\Tests\university_site\Unit;

use Drupal\canvas\Entity\ComponentInterface;
use Drupal\canvas\Plugin\Field\FieldType\ComponentTreeItem;
use Drupal\canvas_translate_ai\Controller\AiTranslateController;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Field\FieldItemListInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Checks that only source-backed link fields bypass machine translation.
 */
final class CanvasAiLinkTest extends TestCase {

  /**
   * Checks the field schema, source value and URL before copying.
   *
   * @param array<string, mixed> $item
   *   AI translation request item.
   * @param string $fieldType
   *   Component prop field type.
   * @param string $shape
   *   Component prop schema format.
   * @param string $original
   *   Original component URI.
   * @param bool $expected
   *   Whether the URI may be copied.
   */
  #[DataProvider('linkCases')]
  public function testOnlyOriginalLinkIsCopied(array $item, string $fieldType, string $shape, string $original, bool $expected): void {
    $component = $this->createMock(ComponentInterface::class);
    $component->method('getSettings')->with('component-version')->willReturn([
      'prop_field_definitions' => [
        'link_url' => [
          'field_type' => $fieldType,
          'derived_schema_metadata' => ['string_shape' => ['format' => $shape]],
        ],
      ],
    ]);
    $treeItem = $this->createMock(ComponentTreeItem::class);
    $treeItem->method('getComponent')->willReturn($component);
    $treeItem->method('getComponentVersion')->willReturn('component-version');
    $treeItem->method('getInputs')->willReturn(['link_url' => ['uri' => $original]]);
    $items = $this->createMock(FieldItemListInterface::class);
    $items->method('offsetExists')->willReturnCallback(static fn ($index): bool => $index === 2);
    $items->method('get')->willReturn($treeItem);
    $page = $this->createMock(ContentEntityInterface::class);
    $page->method('hasField')->willReturn(TRUE);
    $page->method('get')->willReturn($items);

    $class = new \ReflectionClass(AiTranslateController::class);
    $controller = $class->newInstanceWithoutConstructor();
    $method = $class->getMethod('isOriginalHttpLink');
    self::assertSame($expected, $method->invoke($controller, $page, $item));
  }

  /**
   * Provides original link and rejected input examples.
   *
   * @return array<string, array{array<string, mixed>, string, string, string, bool}>
   *   Link cases with their expected result.
   */
  public static function linkCases(): array {
    $url = 'https://example.invalid/path?q=a%20b#part';
    $item = ['key' => 'components.2.link_url.uri', 'format' => NULL, 'source' => $url];
    return [
      'original link' => [$item, 'link', 'uri-reference', $url, TRUE],
      'changed source' => [$item, 'link', 'uri-reference', 'https://example.invalid/other', FALSE],
      'text field' => [$item, 'string', 'uri-reference', $url, FALSE],
      'wrong shape' => [$item, 'link', 'text', $url, FALSE],
      'rich text' => [array_replace($item, ['format' => 'basic_html']), 'link', 'uri-reference', $url, FALSE],
      'other field' => [
        array_replace($item, ['key' => 'components.2.link_title']), 'link', 'uri-reference', $url, FALSE,
      ],
      'missing component' => [
        array_replace($item, ['key' => 'components.4.link_url.uri']), 'link', 'uri-reference', $url, FALSE,
      ],
      'unsafe scheme' => [
        array_replace($item, ['source' => 'javascript:alert(1)']), 'link', 'uri-reference', 'javascript:alert(1)', FALSE,
      ],
      'embedded text' => [
        array_replace($item, ['source' => 'Link: ' . $url]), 'link', 'uri-reference', 'Link: ' . $url, FALSE,
      ],
    ];
  }

}
