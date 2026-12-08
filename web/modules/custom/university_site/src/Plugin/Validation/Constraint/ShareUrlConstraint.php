<?php

declare(strict_types=1);

namespace Drupal\university_site\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * Validates an OpenCloud share link.
 */
#[Constraint(id: 'ShareUrl', label: new TranslatableMarkup('OpenCloud share URL'))]
final class ShareUrlConstraint extends SymfonyConstraint {

  /**
   * Violation message.
   *
   * @var string
   */
  public string $message = 'Enter an allowed OpenCloud share URL.';

}
