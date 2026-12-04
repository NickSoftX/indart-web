<?php

declare(strict_types=1);

namespace Drupal\indart_site\Breadcrumb;

use Drupal\Core\Breadcrumb\Breadcrumb;
use Drupal\Core\Breadcrumb\BreadcrumbBuilderInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Controller\TitleResolverInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Link;
use Drupal\Core\Path\PathMatcherInterface;
use Drupal\Core\Routing\AdminContext;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use Drupal\taxonomy\TermInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * One breadcrumb for the public site: Principala, then the real hierarchy.
 */
final class IndartBreadcrumbBuilder implements BreadcrumbBuilderInterface {

  public function __construct(
    private readonly LanguageManagerInterface $languageManager,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly EntityRepositoryInterface $entityRepository,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly PathMatcherInterface $pathMatcher,
    private readonly AdminContext $adminContext,
    private readonly TitleResolverInterface $titleResolver,
    private readonly RequestStack $requestStack,
    private readonly TranslationInterface $stringTranslation,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function applies(RouteMatchInterface $route_match): bool {
    $route = $route_match->getRouteObject();
    return !$route || !$this->adminContext->isAdminRoute($route);
  }

  /**
   * {@inheritdoc}
   */
  public function build(RouteMatchInterface $route_match): Breadcrumb {
    $breadcrumb = new Breadcrumb();
    $breadcrumb->addCacheContexts([
      'route',
      'languages:language_interface',
      'url.path',
      'url.path.is_front',
    ]);
    if ($this->pathMatcher->isFrontPage()) {
      return $breadcrumb;
    }

    $langcode = $this->languageManager->getCurrentLanguage()->getId();
    $links = [$this->homeLink($langcode)];

    $node = $route_match->getParameter('node');
    if ($node instanceof NodeInterface) {
      if (!$node->id()) {
        return $breadcrumb->setLinks($links);
      }
      $node = $this->translatedNode($node, $langcode);
      $breadcrumb->addCacheableDependency($node);
      if ($node->bundle() === 'product') {
        $catalog = $this->catalogNode($langcode, $breadcrumb);
        if ($catalog instanceof NodeInterface) {
          $links[] = $this->entityLink($catalog);
        }
        foreach ($this->categoryChain($node, $langcode, $breadcrumb) as $term) {
          $links[] = $this->entityLink($term);
        }
      }
      $links[] = $this->entityLink($node);
      return $breadcrumb->setLinks($links);
    }

    $term = $route_match->getParameter('taxonomy_term');
    if ($term instanceof TermInterface && $term->bundle() === 'category') {
      $term = $this->translatedTerm($term, $langcode);
      $breadcrumb->addCacheableDependency($term);
      $catalog = $this->catalogNode($langcode, $breadcrumb);
      if ($catalog instanceof NodeInterface) {
        $links[] = $this->entityLink($catalog);
      }
      $storage = $this->entityTypeManager->getStorage('taxonomy_term');
      $chain = array_reverse($storage->loadAllParents((int) $term->id()));
      foreach ($chain as $ancestor) {
        if (!$ancestor instanceof TermInterface) {
          continue;
        }
        $ancestor = $this->translatedTerm($ancestor, $langcode);
        $breadcrumb->addCacheableDependency($ancestor);
        $links[] = $this->entityLink($ancestor);
      }
      return $breadcrumb->setLinks($links);
    }

    $title = $this->routeTitle($route_match);
    if ($title !== '') {
      $links[] = Link::fromTextAndUrl($title, Url::fromRouteMatch($route_match));
    }
    return $breadcrumb->setLinks($links);
  }

  /**
   * Home crumb. The prototype uses Principala, not Acasă.
   */
  private function homeLink(string $langcode): Link {
    $label = (string) $this->stringTranslation->translate('Principala', [], [
      'context' => 'indart',
      'langcode' => $langcode,
    ]);
    return Link::fromTextAndUrl($label, Url::fromRoute('<front>'));
  }

  /**
   * Catalog landing page, resolved from the configured UUID.
   */
  private function catalogNode(string $langcode, Breadcrumb $breadcrumb): ?NodeInterface {
    $uuid = trim((string) ($this->configFactory->get('indart_site.settings')->get('catalog_page_uuid') ?? ''));
    if ($uuid === '') {
      return NULL;
    }
    $entity = $this->entityRepository->loadEntityByUuid('node', $uuid);
    if (!$entity instanceof NodeInterface || !$entity->isPublished()) {
      return NULL;
    }
    $node = $this->translatedNode($entity, $langcode);
    $breadcrumb->addCacheableDependency($node);
    return $node;
  }

  /**
   * Primary category and its parents, root first. The term itself is included.
   *
   * @return list<\Drupal\taxonomy\TermInterface>
   *   Category terms from the root down to the product's category.
   */
  private function categoryChain(NodeInterface $node, string $langcode, Breadcrumb $breadcrumb): array {
    if (!$node->hasField('field_category') || $node->get('field_category')->isEmpty()) {
      return [];
    }
    $categoryItems = $node->get('field_category')->getValue();
    $preferred = end($categoryItems);
    $preferredId = (int) ($preferred['target_id'] ?? 0);
    $term = $preferredId > 0
      ? $this->entityTypeManager->getStorage('taxonomy_term')->load($preferredId)
      : $node->get('field_category')->entity;
    if (!$term instanceof TermInterface) {
      return [];
    }
    $storage = $this->entityTypeManager->getStorage('taxonomy_term');
    foreach (array_reverse($storage->loadAllParents((int) $term->id())) as $ancestor) {
      if (!$ancestor instanceof TermInterface || (int) ($ancestor->get('parent')->target_id ?? 0) !== 0) {
        continue;
      }
      $ancestor = $this->translatedTerm($ancestor, $langcode);
      $breadcrumb->addCacheableDependency($ancestor);
      return [$ancestor];
    }
    return [];
  }

  /**
   * Link whose visible text is the entity label.
   */
  private function entityLink(EntityInterface $entity): Link {
    return Link::fromTextAndUrl((string) $entity->label(), $entity->toUrl());
  }

  /**
   * Page title for routes that are not a node or a category term.
   */
  private function routeTitle(RouteMatchInterface $route_match): string {
    $request = $this->requestStack->getCurrentRequest();
    $route = $route_match->getRouteObject();
    if (!$request || !$route) {
      return '';
    }
    $title = $this->titleResolver->getTitle($request, $route);
    return trim(strip_tags((string) $title));
  }

  /**
   * Node in the active language.
   */
  private function translatedNode(NodeInterface $node, string $langcode): NodeInterface {
    return $node->hasTranslation($langcode) ? $node->getTranslation($langcode) : $node;
  }

  /**
   * Term in the active language.
   */
  private function translatedTerm(TermInterface $term, string $langcode): TermInterface {
    return $term->hasTranslation($langcode) ? $term->getTranslation($langcode) : $term;
  }

}
