<?php

namespace Drupal\Tests\islandora_breadcrumbs\Functional;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that the breadcrumb only names items the visitor may view.
 *
 * @group islandora_breadcrumbs
 */
#[RunTestsInSeparateProcesses]
class BreadcrumbAccessTest extends IslandoraBreadcrumbsTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'dynamic_page_cache',
    'page_cache',
    'islandora_breadcrumbs_test',
  ];

  /**
   * An unpublished parent's title is not shown to anonymous visitors.
   */
  public function testUnpublishedParent(): void {
    $secret = $this->createItem('Secret collection', [], 'Collection', FALSE);
    $public = $this->createItem('Public collection', [], 'Collection');
    $item = $this->createItem('Published item', [$secret, $public]);
    $only = $this->createItem('Only in secret', [$secret]);

    $this->drupalGet($item->toUrl());
    $this->assertSession()->statusCodeEquals(200);
    $this->assertCrumbs(['Home', 'Public collection']);
    $this->assertSession()->pageTextNotContains('Secret collection');
    $this->assertSession()->responseNotContains(
      $secret->toUrl()->toString() . '"');

    $this->drupalGet($only->toUrl());
    $this->assertSession()->statusCodeEquals(200);
    $this->assertCrumbs(['Home']);
    $this->assertSession()->pageTextNotContains('Secret collection');
    // No empty breadcrumb item is left behind.
    $this->assertSession()->elementsCount('css', 'ol.breadcrumb__list > li',
      1);

    // Someone who may view unpublished content sees it.
    $this->drupalLogin($this->drupalCreateUser(['bypass node access']));
    $this->drupalGet($item->toUrl());
    $this->assertCrumbs(['Home', 'Secret collection | Public collection']);
    $this->drupalGet($only->toUrl());
    $this->assertCrumbs(['Home', 'Secret collection']);
  }

  /**
   * An unpublished grandparent does not produce the ellipsis.
   */
  public function testUnpublishedGrandparent(): void {
    $secret = $this->createItem('Hidden top', [], 'Collection', FALSE);
    $parent = $this->createItem('Visible parent', [$secret], 'Collection');
    $item = $this->createItem('Grandchild', [$parent]);

    $this->drupalGet($item->toUrl());
    $this->assertCrumbs(['Home', 'Visible parent']);

    $this->drupalLogin($this->drupalCreateUser(['bypass node access']));
    $this->drupalGet($item->toUrl());
    $this->assertCrumbs(['Home', '...', 'Visible parent']);
  }

  /**
   * Unpublishing a parent hides it from cached pages too.
   */
  public function testUnpublishingParentUpdatesCachedPages(): void {
    $parent = $this->createItem('Soon hidden', [], 'Collection');
    $item = $this->createItem('Watched item', [$parent]);
    $this->drupalGet($item->toUrl());
    $this->assertCrumbs(['Home', 'Soon hidden']);

    $parent->setUnpublished()->save();
    $this->drupalGet($item->toUrl());
    $this->assertCrumbs(['Home']);
    $this->assertSession()->pageTextNotContains('Soon hidden');
  }

  /**
   * View pages under an item the visitor can't view don't name the item.
   */
  public function testViewPageOfUnpublishedItem(): void {
    $parent = $this->createItem('Open parent', [], 'Collection');
    $secret = $this->createItem('Closed item', [$parent], 'Collection',
      FALSE);
    $this->drupalGet('node/' . $secret->id() . '/members');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextNotContains('Closed item');

    $this->drupalLogin($this->drupalCreateUser(['bypass node access']));
    $this->drupalGet('node/' . $secret->id() . '/members');
    $this->assertCrumbs(['Home', 'Open parent', 'Closed item']);
  }

}
