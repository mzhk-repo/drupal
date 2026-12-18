<?php

declare(strict_types=1);

namespace Drupal\university_site\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Prevents storage of document redirect responses.
 */
final class DocRedirectResponseSubscriber implements EventSubscriberInterface {

  /**
   * Applies the document route's HTTP cache policy.
   */
  public function onResponse(ResponseEvent $event): void {
    if (!$event->isMainRequest() || $event->getRequest()->attributes->get('_route') !== 'university_site.document_redirect') {
      return;
    }
    $headers = $event->getResponse()->headers;
    $headers->addCacheControlDirective('no-store');
    $headers->addCacheControlDirective('max-age', '0');
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [KernelEvents::RESPONSE => ['onResponse', -1]];
  }

}
