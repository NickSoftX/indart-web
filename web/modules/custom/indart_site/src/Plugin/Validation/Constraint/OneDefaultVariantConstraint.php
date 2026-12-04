<?php

declare(strict_types=1);

namespace Drupal\indart_site\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * A product has one default variant.
 */
#[Constraint(
  id: 'IndartOneDefaultVariant',
  label: new TranslatableMarkup('O singură variantă implicită', [], ['context' => 'indart']),
)]
final class OneDefaultVariantConstraint extends SymfonyConstraint {

  public string $message = 'Un produs are o singură variantă implicită.';

}
