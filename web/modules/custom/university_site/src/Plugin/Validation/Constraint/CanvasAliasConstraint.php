<?php

declare(strict_types=1);

namespace Drupal\university_site\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * Prevents aliases from shadowing Canvas routes.
 */
#[Constraint(id: 'CanvasAlias', label: new TranslatableMarkup('Reserved Canvas alias'))]
final class CanvasAliasConstraint extends SymfonyConstraint {

  /**
   * The message shown for a reserved alias.
   */
  public string $message = 'This alias is reserved for Canvas.';

}
