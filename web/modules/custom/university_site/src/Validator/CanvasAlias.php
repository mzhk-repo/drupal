<?php

declare(strict_types=1);

namespace Drupal\university_site\Validator;

/**
 * Identifies aliases reserved for Canvas routes.
 */
final class CanvasAlias {

  /**
   * Checks whether an alias overlaps a Canvas route.
   */
  public static function isReserved(string $alias): bool {
    $path = rawurldecode(trim($alias));
    return (bool) preg_match('@^/(?:uk/|en/)?canvas(?:/|$)@i', $path);
  }

}
