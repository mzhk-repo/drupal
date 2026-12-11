<?php

declare(strict_types=1);

namespace Drupal\Tests\university_site\Unit;

use Drupal\ai\OperationType\Chat\ChatInput;
use Drupal\ai\OperationType\Chat\ChatMessage;
use Drupal\ai\Event\PreGenerateResponseEvent;
use Drupal\Component\Uuid\UuidInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\university_site\Translation\TranslationUrlGuard;
use Drupal\university_site\Translation\TranslationUrlSubscriber;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests translation-scoped URL preservation.
 */
#[Group('university_site')]
final class TranslationUrlGuardTest extends UnitTestCase {

  /**
   * Protects each Canvas bulk item when the provider is reused.
   */
  public function testProtectsPercentEncodedUrlOnEveryBulkRequest(): void {
    $guard = $this->createGuard();
    $subscriber = new TranslationUrlSubscriber($guard);
    $url = 'https://ui-two.canvas.example/docs?v=%D1%82%D0%B5%D1%81%D1%82&mode=full#chapter';

    foreach ([1, 2] as $request_id) {
      $input = new ChatInput([new ChatMessage('user', "Canvas text $request_id $url")]);
      $event = new PreGenerateResponseEvent(
        requestThreadId: (string) $request_id,
        providerId: 'gemini',
        operationType: 'chat',
        configuration: [],
        input: $input,
        modelId: 'models/gemini-3.1-flash-lite',
        tags: ['ai_translate'],
      );

      $subscriber->protectUrls($event);
      $metadata = $input->getRequestMetadataValue(TranslationUrlGuard::METADATA_KEY);

      self::assertIsArray($metadata);
      self::assertStringNotContainsString($url, $input->getMessages()[0]->getText());
      self::assertSame([$url], $metadata['urls']);
      self::assertSame($metadata, $event->getMetadata(TranslationUrlGuard::METADATA_KEY));
    }
  }

  /**
   * Preserves exact URLs while allowing surrounding text to change.
   */
  public function testRoundTripPreservesHttpUrls(): void {
    $guard = $this->createGuard();
    $input = new ChatInput([
      new ChatMessage(
        'user',
        '<a href="https://example.edu/a%20b?x=1&amp;y=2#part">Український текст</a> <a href="/news">Новини</a> https://other.test/path?q=one#two',
      ),
    ]);
    $guard->protect($input);
    $metadata = $input->getRequestMetadataValue(TranslationUrlGuard::METADATA_KEY);
    $protected = $input->getMessages()[0]->getText();

    self::assertIsArray($metadata);
    self::assertStringNotContainsString('https://', $protected);

    $translated = str_replace(
      ['Український текст', 'Новини'],
      ['English text', 'News'],
      $protected,
    );
    self::assertSame(
      '<a href="https://example.edu/a%20b?x=1&amp;y=2#part">English text</a> <a href="/news">News</a> https://other.test/path?q=one#two',
      $guard->restore($translated, $metadata),
    );
  }

  /**
   * Rejects swapped URL tokens.
   */
  public function testRejectsSwappedUrls(): void {
    $guard = $this->createGuard();
    $input = new ChatInput([
      new ChatMessage(
        'user',
        '<a href="https://one.example/a">One</a><a href="https://two.example/b">Two</a>',
      ),
    ]);
    $guard->protect($input);
    $metadata = $input->getRequestMetadataValue(TranslationUrlGuard::METADATA_KEY);
    self::assertIsArray($metadata);
    $protected = $input->getMessages()[0]->getText();
    $tokens = $metadata['tokens'];
    self::assertIsArray($tokens);

    $swapped = str_replace(
      [$tokens[0], $tokens[1]],
      ['__FIRST__', '__SECOND__'],
      $protected,
    );
    $swapped = str_replace(['__FIRST__', '__SECOND__'], [$tokens[1], $tokens[0]], $swapped);
    $this->expectException(\RuntimeException::class);
    $guard->restore($swapped, $metadata);
  }

  /**
   * Rejects an AI-added URL.
   */
  public function testRejectsAddedUrl(): void {
    $guard = $this->createGuard();
    $input = new ChatInput([new ChatMessage('user', 'https://source.example/a')]);
    $guard->protect($input);
    $metadata = $input->getRequestMetadataValue(TranslationUrlGuard::METADATA_KEY);
    self::assertIsArray($metadata);

    $this->expectException(\RuntimeException::class);
    $guard->restore(
      $input->getMessages()[0]->getText() . ' https://source.example/added',
      $metadata,
    );
  }

  /**
   * Rejects an AI-added relative URL.
   */
  public function testRejectsAddedRelativeUrl(): void {
    $guard = $this->createGuard();
    $input = new ChatInput([new ChatMessage('user', '<a href="/news">Новини</a>')]);
    $guard->protect($input);
    $metadata = $input->getRequestMetadataValue(TranslationUrlGuard::METADATA_KEY);
    self::assertIsArray($metadata);

    $this->expectException(\RuntimeException::class);
    $guard->restore(
      $input->getMessages()[0]->getText() . ' <a href="/added">Added</a>',
      $metadata,
    );
  }

  /**
   * Creates a URL guard with a deterministic request token.
   */
  private function createGuard(): TranslationUrlGuard {
    $uuid = $this->createMock(UuidInterface::class);
    $uuid->method('generate')->willReturn('12345678-1234-1234-1234-123456789abc');
    return new TranslationUrlGuard($uuid);
  }

}
