<?php

namespace Drupal\Tests\islandora_breadcrumbs\Functional;

use Drupal\Core\Field\FieldStorageDefinitionInterface;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\field\Traits\EntityReferenceFieldCreationTrait;

/**
 * Shared setup: an Islandora-like content model and the breadcrumb block.
 *
 * The "islandora_object" type has field_member_of (unlimited references to
 * nodes) and field_model (a reference to a term in "islandora_models"), as
 * on the sites. The "page" type has neither.
 */
abstract class IslandoraBreadcrumbsTestBase extends BrowserTestBase {

  use EntityReferenceFieldCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'block',
    'field',
    'node',
    'path_alias',
    'taxonomy',
    'views',
    'islandora_breadcrumbs',
  ];

  /**
   * Model terms keyed by name.
   *
   * @var \Drupal\taxonomy\TermInterface[]
   */
  protected array $models = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    Vocabulary::create(['vid' => 'islandora_models', 'name' => 'Models'])
      ->save();
    foreach (['Collection', 'Image', 'Paged Content'] as $name) {
      $this->models[$name] = Term::create([
        'vid' => 'islandora_models',
        'name' => $name,
      ]);
      $this->models[$name]->save();
    }

    NodeType::create(['type' => 'islandora_object', 'name' => 'Repository item'])
      ->save();
    NodeType::create(['type' => 'page', 'name' => 'Basic page'])->save();
    $this->createEntityReferenceField('node', 'islandora_object',
      'field_member_of', 'Member of', 'node', 'default', [],
      FieldStorageDefinitionInterface::CARDINALITY_UNLIMITED);
    $this->createEntityReferenceField('node', 'islandora_object',
      'field_model', 'Model', 'taxonomy_term', 'default',
      ['target_bundles' => ['islandora_models' => 'islandora_models']]);

    $this->drupalPlaceBlock('system_breadcrumb_block', ['id' => 'breadcrumbs']);
  }

  /**
   * Creates a repository item.
   *
   * @param string $title
   *   The title.
   * @param \Drupal\node\NodeInterface[] $parents
   *   The items it is a member of.
   * @param string|null $model
   *   The model term name, or NULL for no model.
   * @param bool $published
   *   Whether the item is published.
   *
   * @return \Drupal\node\NodeInterface
   *   The saved item.
   */
  protected function createItem(string $title, array $parents = [], ?string $model = 'Image', bool $published = TRUE): NodeInterface {
    $node = Node::create([
      'type' => 'islandora_object',
      'title' => $title,
      'status' => $published,
      'field_member_of' => array_map(fn($parent) => [
        'target_id' => is_object($parent) ? $parent->id() : $parent,
      ], $parents),
      'field_model' => $model ? $this->models[$model]->id() : NULL,
    ]);
    $node->save();
    return $node;
  }

  /**
   * Sets the items an item is a member of.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The item.
   * @param array $parents
   *   Nodes or node IDs.
   */
  protected function setParents(NodeInterface $node, array $parents): void {
    $node->set('field_member_of', array_map(fn($parent) => [
      'target_id' => is_object($parent) ? $parent->id() : $parent,
    ], $parents));
    $node->save();
  }

  /**
   * Returns the breadcrumb on the current page, one string per item.
   *
   * An item holding several links (several parents) is returned as
   * "A | B", as the template prints it.
   *
   * @return string[]
   *   The trimmed text of each breadcrumb item.
   */
  protected function getCrumbs(): array {
    $crumbs = [];
    $items = $this->getSession()->getPage()
      ->findAll('css', 'ol.breadcrumb__list > li');
    foreach ($items as $item) {
      $crumbs[] = trim(preg_replace('/\s+/', ' ', $item->getText()));
    }
    return $crumbs;
  }

  /**
   * Asserts the breadcrumb of the current page.
   *
   * @param string[] $expected
   *   The expected items, see getCrumbs().
   */
  protected function assertCrumbs(array $expected): void {
    $actual = $this->getCrumbs();
    $this->assertSame($expected, $actual,
      'Breadcrumb shown: ' . implode(' > ', $actual));
  }

  /**
   * Asserts that the breadcrumb links to a node.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node.
   */
  protected function assertCrumbLinksTo(NodeInterface $node): void {
    $href = $node->toUrl()->toString();
    $this->assertSession()->elementExists('css',
      'ol.breadcrumb__list a.breadcrumb__link[href="' . $href . '"]');
  }

}
