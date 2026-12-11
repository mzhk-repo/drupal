<?php

declare(strict_types=1);

namespace Drupal\university_site\Translation;

use Drupal\ai\Event\PostGenerateResponseEvent;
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
    return [PostGenerateResponseEvent::EVENT_NAME => 'restoreUrls'];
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
