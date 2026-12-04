<?php

declare(strict_types=1);

namespace Drupal\indart_site\EventSubscriber;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Core\Theme\ThemeInitializationInterface;
use Drupal\Core\Theme\ThemeManagerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The Mercury shell uses Gin. The preview route keeps the site theme.
 */
final class MercuryEditorThemeSubscriber implements EventSubscriberInterface {

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly ThemeManagerInterface $themeManager,
    private readonly ThemeInitializationInterface $themeInitialization,
    private readonly LanguageManagerInterface $languageManager,
    private readonly TranslationInterface $translation,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // Routing runs at 32. The theme has to be set after the route exists.
    return [KernelEvents::REQUEST => ['setEditorTheme', 31]];
  }

  /**
   * Forces the configured editor theme on Mercury shell routes.
   */
  public function setEditorTheme(RequestEvent $event): void {
    if (!$event->isMainRequest()) {
      return;
    }
    $route = $event->getRequest()->attributes->get('_route_object');
    if (!$route || !$route->getOption('_mercury_editor_route')) {
      return;
    }
    $theme = (string) ($this->configFactory->get('mercury_editor.settings')->get('edit_screen_theme') ?: 'gin');
    if ($theme === '') {
      return;
    }
    $this->themeManager->setActiveTheme($this->themeInitialization->initTheme($theme));
    // Language is negotiated before routing, so the admin language is missed.
    $this->languageManager->reset(LanguageInterface::TYPE_INTERFACE);
    $language = $this->languageManager->getCurrentLanguage();
    $this->languageManager->setConfigOverrideLanguage($language);
    $this->translation->setDefaultLangcode($language->getId());
  }

}
