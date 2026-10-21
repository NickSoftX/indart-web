<?php

declare(strict_types=1);

namespace Drupal\Tests\indart_site\Kernel;

use Drupal\Core\Language\LanguageInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\paragraphs\Entity\ParagraphsType;

/**
 * Verifies symmetric host translation with translatable paragraph fields.
 */
final class ParagraphTranslationSymmetryTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'content_translation',
    'entity_reference_revisions',
    'file',
    'field',
    'language',
    'paragraphs',
    'system',
    'text',
    'user',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installSchema('system', ['sequences']);
    $this->installEntitySchema('file');
    $this->installEntitySchema('paragraph');
    $this->installConfig(['language', 'content_translation']);
  }

  public function testParagraphTranslationsStayIsolatedAfterRoEdit(): void {
    ConfigurableLanguage::createFromLangcode('ro')->save();
    ConfigurableLanguage::createFromLangcode('ru')->save();
    $this->config('system.site')->set('default_langcode', 'ro')->save();

    ParagraphsType::create([
      'id' => 'section_heading',
      'label' => 'Section heading',
    ])->save();

    FieldStorageConfig::create([
      'field_name' => 'field_section_title',
      'entity_type' => 'paragraph',
      'type' => 'string',
      'cardinality' => 1,
      'translatable' => TRUE,
    ])->save();

    FieldConfig::create([
      'field_name' => 'field_section_title',
      'entity_type' => 'paragraph',
      'bundle' => 'section_heading',
      'label' => 'Section title',
      'required' => FALSE,
      'translatable' => TRUE,
    ])->save();

    \Drupal::service('entity_field.manager')->clearCachedFieldDefinitions();

    $this->enableTranslationForBundle('paragraph', 'section_heading');

    $paragraph = Paragraph::create([
      'type' => 'section_heading',
      'langcode' => 'ro',
      'field_section_title' => [
        ['value' => 'CL RO Unu'],
      ],
    ]);
    $paragraph->save();

    $paragraph->addTranslation('ru', [
      'field_section_title' => [
        ['value' => 'CL RU Один'],
      ],
    ])->save();

    $reloaded = Paragraph::load($paragraph->id());
    $this->assertSame('CL RO Unu', $this->extractTitle($reloaded, 'ro'));
    $this->assertSame('CL RU Один', $this->extractTitle($reloaded, 'ru'));

    $ro = $reloaded->getTranslation('ro');
    $ro->setNewRevision(TRUE);
    $ro->set('field_section_title', [
      ['value' => 'CL RO Unu modificat'],
    ]);
    $ro->save();

    $afterRoEdit = Paragraph::load($paragraph->id());
    $this->assertSame('CL RO Unu modificat', $this->extractTitle($afterRoEdit, 'ro'));
    $this->assertSame('CL RU Один', $this->extractTitle($afterRoEdit, 'ru'));
  }

  /**
   * Enables content translation for one bundle.
   */
  private function enableTranslationForBundle(string $entityTypeId, string $bundle): void {
    $settings = \Drupal\language\Entity\ContentLanguageSettings::loadByEntityTypeBundle($entityTypeId, $bundle);
    $settings->setDefaultLangcode(LanguageInterface::LANGCODE_SITE_DEFAULT);
    $settings->setLanguageAlterable(TRUE);
    $settings->setThirdPartySetting('content_translation', 'enabled', TRUE);
    $settings->save();
  }

  private function extractTitle(Paragraph $paragraph, string $langcode): string {
    $translated = $paragraph->hasTranslation($langcode) ? $paragraph->getTranslation($langcode) : $paragraph;
    return (string) ($translated->get('field_section_title')->value ?? '');
  }

}

