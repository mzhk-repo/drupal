<?php

declare(strict_types=1);

namespace Drupal\university_site\Translation;

use Drupal\ai\OperationType\Chat\ChatInput;
use Drupal\Component\Uuid\UuidInterface;

/**
 * Protects original URLs while an AI provider translates surrounding text.
 */
final class TranslationUrlGuard {

  public const METADATA_KEY = 'university_site_translation_urls';

  public function __construct(
    private readonly UuidInterface $uuid,
  ) {}

  /**
   * Replaces HTTP(S) URLs in translation input with request-scoped tokens.
   */
  public function protect(ChatInput $input): void {
    $urls = [];
    $orderedUrls = [];
    $messages = $input->getMessages();
    $prefix = '__DRUPAL_AI_URL_' . strtoupper(str_replace('-', '_', $this->uuid->generate())) . '_';

    foreach ($messages as $message) {
      $text = preg_replace_callback(
        '~\b(?:href|src|cite|action|formaction|poster|srcset)\s*=\s*(["\'])(.*?)\1~isu',
        function (array $match) use (&$urls, $prefix): string {
          $value = $match[2];
          if (!$this->isSafeUrlValue($value)) {
            return $match[0];
          }
          return substr($match[0], 0, -strlen($value) - 1)
            . $this->tokenize($value, $urls, $prefix)
            . $match[1];
        },
        $message->getText(),
      );
      if ($text === NULL) {
        throw new \RuntimeException('Could not protect URLs for AI translation.');
      }
      $text = preg_replace_callback(
        '~https?://[^\s<>"\'`]+~iu',
        function (array $match) use (&$urls, $prefix): string {
          return $this->tokenize($match[0], $urls, $prefix);
        },
        $text,
      );
      if ($text === NULL) {
        throw new \RuntimeException('Could not protect URLs for AI translation.');
      }
      // The attribute pass runs before the plain URL pass. Record tokens in
      // their actual source order, not in the order they were allocated.
      preg_match_all('~' . preg_quote($prefix, '~') . '[0-9]+__~', $text, $matches);
      foreach ($matches[0] as $token) {
        if (!isset($urls[$token]) || isset($orderedUrls[$token])) {
          throw new \RuntimeException('Could not order protected URLs for AI translation.');
        }
        $orderedUrls[$token] = $urls[$token];
      }
      $message->setText($text);
    }

    if (count($urls) !== count($orderedUrls)) {
      throw new \RuntimeException('Could not order protected URLs for AI translation.');
    }
    if ($urls !== []) {
      $input->setRequestMetadataValue(self::METADATA_KEY, [
        'tokens' => array_keys($orderedUrls),
        'urls' => array_values($orderedUrls),
      ]);
      $input->setMessages($messages);
    }
  }

  /**
   * Restores protected URLs after provider output filtering.
   *
   * @param string $text
   *   Filtered provider output.
   * @param array<string, mixed> $metadata
   *   Protected URL metadata stored on the provider request.
   */
  public function restore(string $text, array $metadata): string {
    $tokens = $metadata['tokens'] ?? NULL;
    $urls = $metadata['urls'] ?? NULL;
    if (!is_array($tokens) || !is_array($urls) || count($tokens) !== count($urls)) {
      throw new \RuntimeException('Invalid protected URL metadata.');
    }

    $positions = [];
    foreach ($tokens as $index => $token) {
      if (!is_string($token) || $token === '') {
        throw new \RuntimeException('Invalid protected URL metadata.');
      }
      $occurrences = substr_count($text, $token);
      if ($occurrences !== 1) {
        throw new \RuntimeException(sprintf(
          'AI response did not preserve the protected URL tokens. Token index %d: %d occurrences.',
          $index,
          $occurrences,
        ));
      }
      $positions[$index] = strpos($text, $token);
    }
    $sorted = $positions;
    sort($sorted);
    if ($positions !== $sorted) {
      throw new \RuntimeException('AI response changed protected URL ordering.');
    }
    if (preg_match('~https?://~i', $text)) {
      throw new \RuntimeException('AI response added an unapproved URL.');
    }
    preg_match_all(
      '~\b(?:href|src|cite|action|formaction|poster|srcset)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))~iu',
      $text,
      $attributes,
      PREG_SET_ORDER,
    );
    foreach ($attributes as $attribute) {
      $value = $attribute[1] !== '' ? $attribute[1] : ($attribute[2] !== '' ? $attribute[2] : ($attribute[3] ?? ''));
      if (!in_array($value, $tokens, TRUE)) {
        throw new \RuntimeException('AI response added or changed a URL attribute.');
      }
    }

    foreach ($tokens as $index => $token) {
      $url = $urls[$index] ?? NULL;
      if (!is_string($url)) {
        throw new \RuntimeException('Invalid protected URL value.');
      }
      $text = str_replace($token, $url, $text);
    }
    return $text;
  }

  /**
   * Creates one request-scoped token for an original URL value.
   *
   * @param string $url
   *   Original URL value.
   * @param array<string, string> $urls
   *   Token to original URL mapping.
   * @param string $prefix
   *   Request-scoped token prefix.
   */
  private function tokenize(string $url, array &$urls, string $prefix): string {
    $token = $prefix . count($urls) . '__';
    $urls[$token] = $url;
    return $token;
  }

  /**
   * Whether a URL value is safe to restore after output filtering.
   */
  private function isSafeUrlValue(string $value): bool {
    return preg_match('~^(?:https?://|//|/|\.{1,2}/|\#|\?|mailto:|tel:)~i', $value) === 1;
  }

}
