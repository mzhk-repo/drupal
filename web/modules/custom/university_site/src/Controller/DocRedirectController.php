<?php

declare(strict_types=1);

namespace Drupal\university_site\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\PageCache\ResponsePolicy\KillSwitch;
use Drupal\Core\Routing\TrustedRedirectResponse;
use Drupal\university_site\Validator\ShareUrl;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Redirects published documents to their allowed share URLs.
 */
final class DocRedirectController extends ControllerBase {

  public function __construct(
    private readonly EntityTypeManagerInterface $entities,
    private readonly ShareUrl $shareUrl,
    private readonly KillSwitch $killSwitch,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('university_site.share_url'),
      $container->get('page_cache_kill_switch'),
    );
  }

  /**
   * Redirects an accessible document, or returns a plain-text error.
   */
  public function handle(string $mid): Response {
    $this->killSwitch->trigger();
    $media = $this->entities->getStorage('media')->load($mid);
    if (!$media || $media->bundle() !== 'cloud_document' || !$media->isPublished()) {
      return new Response('Not found', 404, ['Content-Type' => 'text/plain']);
    }
    if (!$media->access('view')) {
      return new Response('Access denied', 403, ['Content-Type' => 'text/plain']);
    }
    $url = (string) ($media->get('field_share_url')->first()?->getValue()['uri'] ?? '');
    if (!$this->shareUrl->isValid($url)) {
      return new Response('Not found', 404, ['Content-Type' => 'text/plain']);
    }
    return new TrustedRedirectResponse($url, 302, ['Cache-Control' => 'no-store, max-age=0']);
  }

}
