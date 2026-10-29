<?php

declare(strict_types=1);

namespace Drupal\indart_demo\Drush\Commands;

use Drupal\indart_demo\Service\DemoContentGenerator;
use Drush\Attributes as CLI;
use Drush\Commands\AutowireTrait;
use Drush\Commands\DrushCommands;

/**
 * Drush commands for disposable demo catalog products.
 */
final class IndartDemoCommands extends DrushCommands {

  use AutowireTrait;

  /**
   * Constructs the command object.
   */
  public function __construct(
    private readonly DemoContentGenerator $generator,
  ) {
    parent::__construct();
  }

  /**
   * Create or update demo catalog products from YAML.
   */
  #[CLI\Command(name: 'indart:demo-generate')]
  #[CLI\Usage(name: 'drush indart:demo-generate', description: 'Create or update demo catalog products from YAML.')]
  public function generate(): void {
    $stats = $this->generator->generate();
    foreach ($stats["log"] as $line) {
      $this->logger()->notice($line);
    }
    $this->io()->success(sprintf(
      "Demo catalog: %d created, %d updated, %d skipped, %d pruned.",
      $stats["created"],
      $stats["updated"],
      $stats["skipped"],
      $stats["pruned"] ?? 0,
    ));
  }

  /**
   * Delete products flagged as demo. Real catalog content is kept.
   */
  #[CLI\Command(name: 'indart:demo-remove')]
  #[CLI\Usage(name: 'drush indart:demo-remove', description: 'Delete demo catalog products only.')]
  public function remove(): void {
    $deleted = $this->generator->remove();
    $this->io()->success(sprintf("Removed %d demo products.", $deleted));
  }

}
