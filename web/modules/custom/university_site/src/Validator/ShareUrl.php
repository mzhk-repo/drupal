<?php

declare(strict_types=1);

namespace Drupal\university_site\Validator;

/**
 * Validates public OpenCloud share URLs.
 */
final class ShareUrl {

  public function __construct(private readonly string $host) {}

  /**
   * Builds the policy from the configured host.
   */
  public static function fromEnvironment(): self {
    return new self(getenv('OPENCLOUD_HOST') ?: '');
  }

  /**
   * Checks a share URL against the policy.
   */
  public function isValid(string $url): bool {
    $parts = parse_url($url);
    return $this->host !== '' && $parts !== FALSE
      && ($parts['scheme'] ?? '') === 'https'
      && strcasecmp($parts['host'] ?? '', $this->host) === 0
      && (!isset($parts['port']) || $parts['port'] === 443)
      && !isset($parts['user']) && !isset($parts['pass'])
      && !isset($parts['query']) && !isset($parts['fragment'])
      && preg_match('~^/s/[A-Za-z0-9_-]+$~D', $parts['path'] ?? '') === 1;
  }

}
