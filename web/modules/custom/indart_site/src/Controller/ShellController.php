<?php

declare(strict_types=1);

namespace Drupal\indart_site\Controller;

use Drupal\Core\Controller\ControllerBase;

/**
 * Returns shell content used for header/footer visual diffing.
 */
final class ShellController extends ControllerBase {

  /**
   * Build shell page main content placeholder.
   */
  public function shell(): array {
    return [
      "#type" => "container",
      "#attributes" => [
        "class" => ["indart-shell-main"],
        "data-diff-mask" => "main",
      ],
      "inner" => [
        "#markup" => "",
      ],
      "#cache" => [
        "max-age" => 0,
      ],
    ];
  }

  /**
   * Build catalog page from the category cards View.
   */
  public function catalog(): array {
    if (function_exists("views_embed_view")) {
      $build = views_embed_view("category_cards", "block_catalog");
      if (is_array($build)) {
        return $build;
      }
    }
    return $this->shell();
  }

}
