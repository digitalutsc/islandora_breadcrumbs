<?php

namespace Drupal\islandora_breadcrumbs;

use Drupal\views\Views;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Field\EntityReferenceFieldItemListInterface;
use Drupal\Core\Breadcrumb\BreadcrumbBuilderInterface;
use Drupal\Core\Link;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\node\Entity\Node;
use Drupal\Core\Path\PathMatcherInterface;
use Drupal\Core\Path\CurrentPathStack;
use Drupal\Core\Routing\AdminContext;
use Drupal\Core\Controller\TitleResolverInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\path_alias\AliasManagerInterface;

/**
 * Provides breadcrumbs for nodes using a configured entity reference field.
 */
class IslandoraBreadcrumbBuilder implements BreadcrumbBuilderInterface {
  use StringTranslationTrait;

  /**
   * The configuration.
   *
   * @var \Drupal\Core\Config\ImmutableConfig
   */
  protected $config;

  /**
   * Storage to load nodes.
   *
   * @var \Drupal\Core\Entity\EntityStorageInterface
   */
  protected $nodeStorage;

  /**
   * Storage to load taxonomy terms.
   *
   * @var \Drupal\Core\Entity\EntityStorageInterface
   */
  protected $termStorage;

  /**
   * Check whether is type islandora object.
   *
   * @var bool
   */
  public $isIslandora;

  /**
   * The path matcher.
   *
   * @var \Drupal\Core\Path\PathMatcherInterface
   */
  protected $pathMatcher;

  /**
   * The current path service.
   *
   * @var \Drupal\Core\Path\CurrentPathStack
   */
  protected $currentPath;

  /**
   * The router admin context.
   *
   * @var \Drupal\Core\Routing\AdminContext
   */
  protected $adminContext;

  /**
   * The title resolver.
   *
   * @var \Drupal\Core\Controller\TitleResolverInterface
   */
  protected $titleResolver;

  /**
   * The request stack.
   *
   * @var \Symfony\Component\HttpFoundation\RequestStack
   */
  protected $requestStack;

  /**
   * The entity repository.
   *
   * @var \Drupal\Core\Entity\EntityRepositoryInterface
   */
  protected $entityRepository;

  /**
   * The language manager.
   *
   * @var \Drupal\Core\Language\LanguageManagerInterface
   */
  protected $languageManager;

  /**
   * The path alias manager.
   *
   * @var \Drupal\path_alias\AliasManagerInterface
   */
  protected $pathAliasManager;

  /**
   * Constructs a breadcrumb builder.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_manager
   *   Storage to load nodes.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The configuration factory.
   * @param \Drupal\Core\Path\PathMatcherInterface $path_matcher
   *   The path matcher.
   * @param \Drupal\Core\Path\CurrentPathStack $current_path
   *   The current path service.
   * @param \Drupal\Core\Routing\AdminContext $admin_context
   *   The router admin context.
   * @param \Drupal\Core\Controller\TitleResolverInterface $title_resolver
   *   The title resolver.
   * @param \Symfony\Component\HttpFoundation\RequestStack $request_stack
   *   The request stack.
   * @param \Drupal\Core\Entity\EntityRepositoryInterface $entity_repository
   *   The entity repository.
   * @param \Drupal\Core\Language\LanguageManagerInterface $language_manager
   *   The language manager.
   * @param \Drupal\path_alias\AliasManagerInterface $path_alias_manager
   *   The path alias manager.
   */
  public function __construct(
    EntityTypeManagerInterface $entity_manager,
    ConfigFactoryInterface $config_factory,
    PathMatcherInterface $path_matcher,
    CurrentPathStack $current_path,
    AdminContext $admin_context,
    TitleResolverInterface $title_resolver,
    RequestStack $request_stack,
    EntityRepositoryInterface $entity_repository,
    LanguageManagerInterface $language_manager,
    AliasManagerInterface $path_alias_manager,
  ) {
    $this->nodeStorage = $entity_manager->getStorage('node');
    $this->termStorage = $entity_manager->getStorage('taxonomy_term');
    $this->config = $config_factory->get('islandora_breadcrumbs.breadcrumbs');
    $this->pathMatcher = $path_matcher;
    $this->currentPath = $current_path;
    $this->adminContext = $admin_context;
    $this->titleResolver = $title_resolver;
    $this->requestStack = $request_stack;
    $this->entityRepository = $entity_repository;
    $this->languageManager = $language_manager;
    $this->pathAliasManager = $path_alias_manager;
  }

  /**
   * {@inheritdoc}
   */
  public function applies(RouteMatchInterface $attributes) {
    // Using getRawParameters for consistency (always gives a
    // node ID string) because getParameters sometimes returns
    // a node ID string and sometimes returns a node object.
    if ($this->pathMatcher->isFrontPage()) {
      return FALSE;
    }
    $parameters = $attributes->getParameters()->all();
    if (isset($parameters['taxonomy_term'])) {
      return TRUE;
    }
    if (isset($parameters['view_id'])) {
      return TRUE;
    }
    $nid = $attributes->getRawParameters()->get('node');
    if (!empty($nid)) {
      $node = $this->nodeStorage->load($nid);
      if (!is_null($node) && $this->nodeHasReferenceFields($node)) {
        global $_islandora_breadcrumbs_isIslandora;
        $_islandora_breadcrumbs_isIslandora = TRUE;
      }
      return (!empty($node));
    }
    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function build(RouteMatchInterface $route_match) {
    // Initialize breadcrumb and create link to Home.
    $breadcrumb = new IslandoraBreadcrumb();
    $breadcrumb->addLink(Link::createFromRoute($this->t('Home'), '<front>'));

    $parameters = $route_match->getParameters()->all();
    if (isset($parameters['taxonomy_term'])) {
      // Breadcrumb for taxonomy term.
      $term = $parameters['taxonomy_term'];
      $breadcrumb->addLink(Link::createFromRoute($term->getName(), '<none>'));

      /*
      $bundle_machine_name =  $term->bundle();
      $breadcrumb->addLink(
      Link::createFromRoute($bundle_machine_name, '<none>')
      );
       */

    }
    elseif (isset($parameters['view_id'])) {
      $path = $this->currentPath->getPath();
      $title = '';
      $path_elements = explode('/', $path);
      $nid = "";
      $node = NULL;
      foreach ($path_elements as $pe) {

        if (intval($pe)) {
          // If it's node id.
          $loaded = $this->getTranslatedNode($this->nodeStorage->load($pe));
          if (!is_null($loaded) && $this->nodeHasReferenceFields($loaded) && $this->isViewable($loaded, $breadcrumb)) {
            $node = $loaded;
            $nid = $pe;
            // If islandora object.
            $title = $node->getTitle();
          }
        }
      }

      // $title = str_replace(['-', '_'], ' ',
      // Unicode::ucwords(end($path_elements)));
      $view = Views::getView($parameters['view_id']);
      $view->setDisplay($parameters['display_id']);
      $view_title = $view->getTitle();
      if (is_null($node)) {
        $breadcrumb->addLink(Link::createFromRoute($view_title, '<none>'));
      }
      else {
        $this->setReferenceBreadcrumbs($breadcrumb, $node);
        // Updated for breadcrumb issue.
        $breadcrumb->addLink(Link::createFromRoute($title, 'entity.node.canonical', ['node' => $nid]));
      }
    }
    else {
      global $_islandora_breadcrumbs_isIslandora;
      if ($_islandora_breadcrumbs_isIslandora) {
        // Breadcrumb for islandora object.
        $nid = $route_match->getRawParameters()->get('node');
        $node = $this->nodeStorage->load($nid);
        $this->setReferenceBreadcrumbs($breadcrumb, $node);
      }

      // Add current page title to the breadcrumb.
      if ($this->config->get('includeSelf') && $breadcrumb && !$this->adminContext->isAdminRoute() && !$this->pathMatcher->isFrontPage()) {
        $title = $this->titleResolver->getTitle($this->requestStack->getCurrentRequest(), $route_match->getRouteObject());
        if (!empty($title)) {
          $breadcrumb->addLink(Link::createFromRoute($title, '<none>'));
        }
      }
    }
    $breadcrumb->addCacheContexts(['route']);
    $breadcrumb->addCacheableDependency($this->config);
    return $breadcrumb;
  }

  /**
   * Sets trail of breadcrumbs between home and current page.
   *
   * @param \Drupal\islandora_breadcrumbs\IslandoraBreadcrumb $breadcrumb
   *   Breadcrumb to set.
   * @param \Drupal\node\Entity\Node $node
   *   Node to get breadcrumb of.
   */
  protected function setReferenceBreadcrumbs(IslandoraBreadcrumb &$breadcrumb, ?Node $node = NULL) {
    if ($node == NULL) {
      return;
    }
    $breadcrumb->addCacheableDependency($node);

    // Get entities from referenced fields.
    // Leave out the entities the current user may not view.
    $referenced_entities = array_filter($this->getReferencedEntities($node),
      fn($entity) => $this->isViewable($entity, $breadcrumb));

    // Check referenced fields for members.
    foreach ($referenced_entities as $referenced_entity) {
      $node = $this->extractNode($referenced_entity);
      $refs = array_filter($this->getReferencedEntities($node),
        fn($entity) => $this->isViewable($entity, $breadcrumb));
      if (count($refs) > 0) {
        $breadcrumb->addLink(Link::createFromRoute($this->t('...'), '<none>'));
        break;
      }
    }

    // Add members to breadcrumb.
    if (count($referenced_entities) > 0) {
      $breadcrumb->addLinkSet();
    }
    foreach ($referenced_entities as $referenced_entity) {
      $referenced_entity = $this->entityRepository->getTranslationFromContext($referenced_entity);
      $node = $this->extractNode($referenced_entity);

      if ($node != NULL) {
        $breadcrumb->addCacheableDependency($node);
        $breadcrumb->addSublink($this->getViewLink($node));
      }
      else {
        $breadcrumb->addCacheableDependency($referenced_entity);
        $breadcrumb->addSublink($referenced_entity->toLink());
      }
    }
  }

  /**
   * Gets referenced fields (set from the config) of node.
   *
   * @param \Drupal\node\Entity\Node $node
   *   Node to get referenced fields from.
   *
   * @return array
   *   List of objects referenced by $node.
   */
  protected function getReferencedEntities(?Node $node = NULL) {
    $referenced_entities = [];
    if ($node == NULL) {
      return $referenced_entities;
    }
    foreach ($this->config->get('referenceFields') as $reference_field) {
      if ($node->hasField($reference_field) &&
        !$node->get($reference_field)->isEmpty() &&
        $node->get($reference_field) instanceof EntityReferenceFieldItemListInterface) {
        $entities = $node->get($reference_field)->referencedEntities();
        $referenced_entities = array_merge($referenced_entities, $entities);
      }
    }
    return $referenced_entities;
  }

  /**
   * Checks that the current user may view an entity.
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The entity.
   * @param \Drupal\islandora_breadcrumbs\IslandoraBreadcrumb $breadcrumb
   *   The breadcrumb, which gets the cacheability of the access result.
   *
   * @return bool
   *   TRUE if the entity may be named in the breadcrumb.
   */
  protected function isViewable(EntityInterface $entity, IslandoraBreadcrumb $breadcrumb) {
    $access = $entity->access('view', NULL, TRUE);
    $breadcrumb->addCacheableDependency($access);
    return $access->isAllowed();
  }

  /**
   * Determine node has entity reference fields.
   */
  protected function nodeHasReferenceFields(Node $node) {
    foreach ($this->config->get('referenceFields') as $reference_field) {
      if ($node->hasField($reference_field)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Gets link from node if it has a special view.
   *
   * @param \Drupal\node\Entity\Node $node
   *   Node to get link from.
   *
   * @return \Drupal\Core\Link
   *   Link representing node.
   */
  protected function getViewLink(Node $node) {
    $model_id = $node->hasField('field_model') ? $node->get('field_model')->target_id : NULL;
    $model = $model_id ? $this->termStorage->load($model_id) : NULL;
    if ($model && $model->get('name')->value === "Paged Content") {
      return Link::createFromRoute($node->getTitle(), "entity.node.canonical", ['node' => $node->id()]);
    }
    else {
      return $node->toLink();
    }
  }

  /**
   * Gets node translated to current language. If no, returns untranslated node.
   *
   * @param \Drupal\node\Entity\Node $node
   *   Node to be translated.
   *
   * @return \Drupal\node\Entity\Node
   *   Translated node.
   */
  protected function getTranslatedNode(?Node $node = NULL) {
    if (is_null($node)) {
      return NULL;
    }
    $langcode = $this->languageManager->getCurrentLanguage()->getId();
    if ($node->hasTranslation($langcode)) {
      $node = $node->getTranslation($langcode);
    }
    return $node;
  }

  /**
   * Extracts node from entity.
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   Entity to get node from.
   *
   * @return \Drupal\node\Entity\Node
   *   Node from entity.
   */
  protected function extractNode(EntityInterface $entity) {
    $link = $entity->toLink()->toString()->getGeneratedLink();

    // Extract node from the link.
    preg_match_all('/<a[^>]+href=([\'"])(?<href>.+?)\1[^>]*>/i', $link, $result);
    if (!empty($result)) {
      // Found a link.
      $node_url = $result['href'][0];

      $node_matched = preg_match('/node\/(\d+)/', $node_url, $matches);
      if ($node_matched === 0) {
        // Add to handle node id with alias (ark url)
        $path = $this->pathAliasManager->getPathByAlias(urldecode($node_url));
        $node_matched = preg_match('/node\/(\d+)/', $path, $matches);
      }

      if ($node_matched) {
        $nid = $matches[1];
        $node = $this->nodeStorage->load($nid);
        return $this->getTranslatedNode($node);
      }
    }
    return NULL;
  }

}
