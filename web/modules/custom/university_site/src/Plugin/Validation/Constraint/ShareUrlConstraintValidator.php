<?php

declare(strict_types=1);

namespace Drupal\university_site\Plugin\Validation\Constraint;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\university_site\Validator\ShareUrl;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

/**
 * Validates the field value against the OpenCloud URL policy.
 */
final class ShareUrlConstraintValidator extends ConstraintValidator implements ContainerInjectionInterface {

  public function __construct(private readonly ShareUrl $validator) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('university_site.share_url'));
  }

  /**
   * {@inheritdoc}
   */
  public function validate(mixed $value, Constraint $constraint): void {
    if (!$value instanceof FieldItemListInterface || !$constraint instanceof ShareUrlConstraint) {
      throw new UnexpectedTypeException($value, FieldItemListInterface::class);
    }
    if (!$value->isEmpty() && !$this->validator->isValid((string) ($value->first()->getValue()['uri'] ?? ''))) {
      $this->context->buildViolation($constraint->message)->addViolation();
    }
  }

}
