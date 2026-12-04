<?php

declare(strict_types=1);

namespace Drupal\indart_site\Plugin\Validation\Constraint;

use Drupal\node\NodeInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Rejects a product with more than one default variant.
 */
final class OneDefaultVariantConstraintValidator extends ConstraintValidator {

  /**
   * {@inheritdoc}
   */
  public function validate(mixed $value, Constraint $constraint): void {
    if (!$value instanceof NodeInterface || $value->bundle() !== 'product' || !$value->hasField('field_variants')) {
      return;
    }
    if (!$constraint instanceof OneDefaultVariantConstraint) {
      return;
    }
    $defaults = 0;
    foreach ($value->get('field_variants') as $item) {
      $variant = $item->entity;
      if ($variant && $variant->hasField('field_is_default') && (int) $variant->get('field_is_default')->value === 1) {
        $defaults++;
      }
    }
    if ($defaults > 1) {
      $this->context->buildViolation($constraint->message)
        ->atPath('field_variants')
        ->addViolation();
    }
  }

}
