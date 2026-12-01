<?php

namespace Drupal\Tests\islandora_breadcrumbs\Functional;

use Drupal\taxonomy\Entity\Term;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests which pages get this module's breadcrumb, and what it holds.
 *
 * @group islandora_breadcrumbs
 */
#[RunTestsInSeparateProcesses]
class BreadcrumbRoutesTest extends IslandoraBreadcrumbsTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['islandora_breadcrumbs_test'];

  /**
   * Pages that aren't nodes, terms or views keep core's breadcrumb.
   */
  public function testOtherPagesKeepDefaultBreadcrumb(): void {
    // The front page has no breadcrumb from this module.
    $this->drupalGet('<front>');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementNotExists('css', 'ol.breadcrumb__list');

    $this->drupalLogin($this->drupalCreateUser([
      'access administration pages',
      'administer site configuration',
    ]));
    $this->drupalGet('admin/config');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementNotExists('css', 'ol.breadcrumb__list');
    $this->assertSession()->elementTextContains('css',
      'nav[aria-labelledby="system-breadcrumb"] ol', 'Administration');
  }

  /**
   * A node of a type without reference fields shows only Home.
   */
  public function testNonRepositoryNode(): void {
    $page = $this->drupalCreateNode(['type' => 'page', 'title' => 'About']);
    $this->drupalGet($page->toUrl());
    $this->assertSession()->statusCodeEquals(200);
    $this->assertCrumbs(['Home']);
  }

  /**
   * A term page shows Home and the term name, as text.
   */
  public function testTermPage(): void {
    $term = $this->models['Collection'];
    $this->drupalGet($term->toUrl());
    $this->assertSession()->statusCodeEquals(200);
    $this->assertCrumbs(['Home', 'Collection']);

    $odd = Term::create([
      'vid' => 'islandora_models',
      'name' => 'Odd <em>term</em>',
    ]);
    $odd->save();
    $this->drupalGet($odd->toUrl());
    $this->assertCrumbs(['Home', 'Odd <em>term</em>']);
    $this->assertSession()->elementNotExists('css', 'ol.breadcrumb__list em');
  }

  /**
   * A view page shows Home and the view title.
   */
  public function testViewPage(): void {
    $this->drupalGet('test-listing');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertCrumbs(['Home', 'Members listing']);
  }

  /**
   * A view page under an item shows the item's trail and the item.
   */
  public function testViewPageUnderItem(): void {
    $top = $this->createItem('View top', [], 'Collection');
    $parent = $this->createItem('View parent', [$top], 'Collection');
    $item = $this->createItem('View item', [$parent], 'Collection');
    $this->drupalGet('node/' . $item->id() . '/members');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertCrumbs(['Home', '...', 'View parent', 'View item']);
    $this->assertCrumbLinksTo($item);
  }

  /**
   * A view page under a node that isn't a repository item works.
   */
  public function testViewPageUnderOtherNode(): void {
    $page = $this->drupalCreateNode(['type' => 'page', 'title' => 'Plain']);
    $this->drupalGet('node/' . $page->id() . '/members');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertCrumbs(['Home', 'Members listing']);

    // A number that is no node at all.
    $this->drupalGet('node/987654/members');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertCrumbs(['Home', 'Members listing']);
  }

}
