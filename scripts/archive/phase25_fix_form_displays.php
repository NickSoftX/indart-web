<?php

declare(strict_types=1);

use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\Core\Entity\Entity\EntityViewDisplay;

/**
 * Ensure key content model fields are editable from admin UI.
 */
final class IndartFormDisplayFix {

  public function run(): void {
    $this->configureProductForm();
    $this->configureProjectForm();
    $this->configureCategoryTermForm();
    $this->configureInfoTabsBlockForm();
    $this->configureProductViewDisplays();
  }

  private function configureProductForm(): void {
    $display = EntityFormDisplay::load('node.product.default')
      ?? EntityFormDisplay::create([
        'targetEntityType' => 'node',
        'bundle' => 'product',
        'mode' => 'default',
        'status' => TRUE,
      ]);

    $display->setComponent('title', ['type' => 'string_textfield', 'weight' => -20]);
    $display->setComponent('field_category', [
      'type' => 'entity_reference_autocomplete_tags',
      'weight' => -18,
      'settings' => ['match_operator' => 'CONTAINS', 'size' => 60, 'placeholder' => ''],
    ]);
    $display->setComponent('field_kicker', ['type' => 'string_textfield', 'weight' => -17]);
    $display->setComponent('field_intro', ['type' => 'text_textarea', 'weight' => -16, 'settings' => ['rows' => 5]]);
    $display->setComponent('field_gallery', ['type' => 'media_library_widget', 'weight' => -15]);
    $display->setComponent('field_specs', ['type' => 'paragraphs', 'weight' => -14, 'settings' => ['title' => 'Spec row', 'title_plural' => 'Spec rows']]);
    $display->setComponent('field_fabric_collections', ['type' => 'entity_reference_autocomplete_tags', 'weight' => -13]);
    $display->setComponent('field_interior_gallery', ['type' => 'media_library_widget', 'weight' => -12]);
    $display->setComponent('field_video', ['type' => 'entity_reference_autocomplete', 'weight' => -11]);
    $display->setComponent('field_variants', ['type' => 'paragraphs', 'weight' => -10, 'settings' => ['title' => 'Variant', 'title_plural' => 'Variants']]);
    $display->setComponent('field_price_note', ['type' => 'string_textarea', 'weight' => -9, 'settings' => ['rows' => 2]]);
    $display->setComponent('field_projects', ['type' => 'entity_reference_autocomplete_tags', 'weight' => -8]);
    $display->save();
  }

  private function configureProjectForm(): void {
    $display = EntityFormDisplay::load('node.project.default')
      ?? EntityFormDisplay::create([
        'targetEntityType' => 'node',
        'bundle' => 'project',
        'mode' => 'default',
        'status' => TRUE,
      ]);

    $display->setComponent('title', ['type' => 'string_textfield', 'weight' => -20]);
    $display->setComponent('field_category', ['type' => 'entity_reference_autocomplete_tags', 'weight' => -18]);
    $display->setComponent('field_images', ['type' => 'media_library_widget', 'weight' => -17]);
    $display->setComponent('field_video', ['type' => 'entity_reference_autocomplete', 'weight' => -16]);
    $display->setComponent('field_description', ['type' => 'text_textarea', 'weight' => -15, 'settings' => ['rows' => 5]]);
    $display->save();
  }

  private function configureCategoryTermForm(): void {
    $display = EntityFormDisplay::load('taxonomy_term.category.default')
      ?? EntityFormDisplay::create([
        'targetEntityType' => 'taxonomy_term',
        'bundle' => 'category',
        'mode' => 'default',
        'status' => TRUE,
      ]);

    $display->setComponent('name', ['type' => 'string_textfield', 'weight' => -20]);
    $display->setComponent('parent', ['type' => 'options_select', 'weight' => -19]);
    $display->setComponent('field_card_image', ['type' => 'media_library_widget', 'weight' => -18]);
    $display->setComponent('field_card_subtitle', ['type' => 'string_textfield', 'weight' => -17]);
    $display->setComponent('field_card_tagline', ['type' => 'string_textfield', 'weight' => -16]);
    $display->setComponent('field_intro', ['type' => 'text_textarea', 'weight' => -15, 'settings' => ['rows' => 4]]);
    $display->setComponent('field_show_on_home', ['type' => 'boolean_checkbox', 'weight' => -14]);
    $display->save();
  }

  private function configureInfoTabsBlockForm(): void {
    $display = EntityFormDisplay::load('block_content.info_tabs.default')
      ?? EntityFormDisplay::create([
        'targetEntityType' => 'block_content',
        'bundle' => 'info_tabs',
        'mode' => 'default',
        'status' => TRUE,
      ]);

    $display->setComponent('info', ['type' => 'string_textfield', 'weight' => -20, 'region' => 'content']);
    $display->setComponent('field_payment', ['type' => 'text_textarea', 'weight' => -19, 'region' => 'content', 'settings' => ['rows' => 6]]);
    $display->setComponent('field_delivery', ['type' => 'text_textarea', 'weight' => -18, 'region' => 'content', 'settings' => ['rows' => 6]]);
    $display->setComponent('field_assembly', ['type' => 'text_textarea', 'weight' => -17, 'region' => 'content', 'settings' => ['rows' => 6]]);
    $display->save();

    $viewDisplay = EntityViewDisplay::load('block_content.info_tabs.full');
    if ($viewDisplay) {
      $viewDisplay->setComponent('field_payment', ['type' => 'text_default', 'label' => 'above', 'weight' => 0, 'region' => 'content']);
      $viewDisplay->setComponent('field_delivery', ['type' => 'text_default', 'label' => 'above', 'weight' => 1, 'region' => 'content']);
      $viewDisplay->setComponent('field_assembly', ['type' => 'text_default', 'label' => 'above', 'weight' => 2, 'region' => 'content']);
      $viewDisplay->save();
    }
  }

  private function configureProductViewDisplays(): void {
    $card = EntityViewDisplay::load('node.product.card');
    if ($card) {
      $card->setComponent('field_gallery', ['type' => 'entity_reference_entity_view', 'label' => 'hidden', 'weight' => 0]);
      $card->setComponent('field_kicker', ['type' => 'string', 'label' => 'hidden', 'weight' => 1]);
      $card->setComponent('field_intro', ['type' => 'text_summary_or_trimmed', 'label' => 'hidden', 'weight' => 2, 'settings' => ['trim_length' => 140]]);
      $card->save();
    }

    $full = EntityViewDisplay::load('node.product.full');
    if ($full) {
      $full->setComponent('field_intro', ['type' => 'text_default', 'label' => 'hidden', 'weight' => 0]);
      $full->setComponent('field_gallery', ['type' => 'entity_reference_entity_view', 'label' => 'hidden', 'weight' => 1]);
      $full->setComponent('field_specs', ['type' => 'entity_reference_revisions_entity_view', 'label' => 'hidden', 'weight' => 2]);
      $full->setComponent('field_fabric_collections', ['type' => 'entity_reference_label', 'label' => 'hidden', 'weight' => 3]);
      $full->setComponent('field_interior_gallery', ['type' => 'entity_reference_entity_view', 'label' => 'hidden', 'weight' => 4]);
      $full->setComponent('field_video', ['type' => 'entity_reference_entity_view', 'label' => 'hidden', 'weight' => 5]);
      $full->setComponent('field_variants', ['type' => 'entity_reference_revisions_entity_view', 'label' => 'hidden', 'weight' => 6]);
      $full->setComponent('field_projects', ['type' => 'entity_reference_entity_view', 'label' => 'hidden', 'weight' => 7]);
      $full->save();
    }
  }

}

(new IndartFormDisplayFix())->run();
print "Phase 2.5 form/view display fixes applied.\n";
