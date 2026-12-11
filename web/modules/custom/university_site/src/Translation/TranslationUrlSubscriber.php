<?php

declare(strict_types=1);

namespace Drupal\university_site\Translation;

use Drupal\ai\Event\PostGenerateResponseEvent;
use Drupal\ai\Event\PreGenerateResponseEvent;
use Drupal\ai\OperationType\Chat\ChatInput;
use Drupal\ai\OperationType\Chat\ChatMessage;
use Drupal\ai\OperationType\Chat\ChatOutput;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Restores protected URLs after the AI HostnameFilter processed output.
 */
final class TranslationUrlSubscriber implements EventSubscriberInterface {

  public function __construct(
    private readonly TranslationUrlGuard $guard,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      PreGenerateResponseEvent::EVENT_NAME => 'protectUrls',
      PostGenerateResponseEvent::EVENT_NAME => 'restoreUrls',
    ];
  }

  /**
   * Protects every AI Translate chat request, including reused providers.
   */
  public function protectUrls(PreGenerateResponseEvent $event): void {
    $input = $event->getInput();
    if (!$input instanceof ChatInput
      || !in_array('ai_translate', $event->getTags(), TRUE)
      || $input->getRequestMetadataValue(TranslationUrlGuard::METADATA_KEY) !== NULL) {
      return;
    }
    $this->guard->protect($input);
    $metadata = $input->getRequestMetadataValue(TranslationUrlGuard::METADATA_KEY);
    if ($metadata !== NULL) {
      $event->setMetadata(TranslationUrlGuard::METADATA_KEY, $metadata);
    }
  }

  /**
   * Restores URLs for translation-scoped requests.
   */
  public function restoreUrls(PostGenerateResponseEvent $event): void {
    $metadata = $event->getMetadata(TranslationUrlGuard::METADATA_KEY);
    if (!is_array($metadata)) {
      return;
    }
    $output = $event->getOutput();
    $normalized = $output instanceof ChatOutput ? $output->getNormalized() : NULL;
    if (!$normalized instanceof ChatMessage) {
      throw new \RuntimeException('AI translation returned an unsupported output.');
    }
    $normalized->setText($this->guard->restore($normalized->getText(), $metadata));
  }

}
