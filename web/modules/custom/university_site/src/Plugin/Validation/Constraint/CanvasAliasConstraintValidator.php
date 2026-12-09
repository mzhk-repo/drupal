<?php

declare(strict_types=1);

namespace Drupal\university_site\Plugin\Validation\Constraint;

use Drupal\Core\Field\FieldItemListInterface;
use Drupal\university_site\Validator\CanvasAlias;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Validates a URL alias against the reserved Canvas routes.
 */
final class CanvasAliasConstraintValidator extends ConstraintValidator {

  /**
   * {@inheritdoc}
   */
  public function validate(mixed $value, Constraint $constraint): void {
    if ($value instanceof FieldItemListInterface && $constraint instanceof CanvasAliasConstraint && !$value->isEmpty() && CanvasAlias::isReserved((string) $value->value)) {
      $this->context->buildViolation($constraint->message)->addViolation();
    }
  }

}
