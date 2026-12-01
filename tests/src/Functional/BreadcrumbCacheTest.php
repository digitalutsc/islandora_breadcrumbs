<?php

namespace Drupal\Tests\islandora_breadcrumbs\Functional;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that cached breadcrumbs follow changes to the items and settings.
 *
 * Page cache and dynamic page cache are on, as on the sites.
 *
 * @group islandora_breadcrumbs
 */
#[RunTestsInSeparateProcesses]
class BreadcrumbCacheTest extends IslandoraBreadcrumbsTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['dynamic_page_cache', 'page_cache'];

  /**
   * Renaming a parent or grandparent shows up on the child's page.
   */
  public function testParentChanges(): void {
    $top = $this->createItem('Top', [], 'Collection');
    $parent = $this->createItem('Old title', [], 'Collection');
    $item = $this->createItem('Cached child', [$parent]);

    $this->drupalGet($item->toUrl());
    $this->assertCrumbs(['Home', 'Old title']);
    $this->drupalGet($item->toUrl());
    $this->assertSession()->responseHeaderEquals('X-Drupal-Cache', 'HIT');
    $this->assertCrumbs(['Home', 'Old title']);

    $parent->setTitle('New title')->save();
    $this->drupalGet($item->toUrl());
    $this->assertCrumbs(['Home', 'New title']);

    // The parent joins a collection: the ellipsis appears.
    $this->setParents($parent, [$top]);
    $this->drupalGet($item->toUrl());
    $this->assertCrumbs(['Home', '...', 'New title']);

    // The parent is deleted.
    $parent->delete();
    $this->drupalGet($item->toUrl());
    $this->assertCrumbs(['Home']);
  }

  /**
   * Changing the item's own parents shows up on its page.
   */
  public function testItemChanges(): void {
    $first = $this->createItem('First home', [], 'Collection');
    $second = $this->createItem('Second home', [], 'Collection');
    $item = $this->createItem('Moving item', [$first]);
    $this->drupalGet($item->toUrl());
    $this->assertCrumbs(['Home', 'First home']);

    $this->setParents($item, [$second]);
    $this->drupalGet($item->toUrl());
    $this->assertCrumbs(['Home', 'Second home']);
  }

  /**
   * Saving the settings applies to pages already cached.
   */
  public function testSettingsChanges(): void {
    $parent = $this->createItem('Settings parent', [], 'Collection');
    $item = $this->createItem('Settings child', [$parent]);
    $this->drupalGet($item->toUrl());
    $this->assertCrumbs(['Home', 'Settings parent']);

    $this->config('islandora_breadcrumbs.breadcrumbs')
      ->set('includeSelf', TRUE)
      ->save();
    $this->drupalGet($item->toUrl());
    $this->assertCrumbs(['Home', 'Settings parent', 'Settings child']);

    $this->config('islandora_breadcrumbs.breadcrumbs')
      ->set('referenceFields', [])
      ->save();
    $this->drupalGet($item->toUrl());
    $this->assertCrumbs(['Home', 'Settings child']);
  }

}
