<?php

namespace Drupal\Tests\islandora_breadcrumbs\Functional;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the breadcrumb of repository items built from field_member_of.
 *
 * @group islandora_breadcrumbs
 */
#[RunTestsInSeparateProcesses]
class BreadcrumbTrailTest extends IslandoraBreadcrumbsTestBase {

  /**
   * An item with no parent shows only Home.
   */
  public function testNoParent(): void {
    $item = $this->createItem('Lonely item');
    $this->drupalGet($item->toUrl());
    $this->assertSession()->statusCodeEquals(200);
    $this->assertCrumbs(['Home']);
  }

  /**
   * An item in a top-level collection shows Home and the collection.
   */
  public function testSingleParent(): void {
    $collection = $this->createItem('Top collection', [], 'Collection');
    $item = $this->createItem('Child item', [$collection]);
    $this->drupalGet($item->toUrl());
    $this->assertCrumbs(['Home', 'Top collection']);
    $this->assertCrumbLinksTo($collection);
    $this->assertSession()->elementExists('css',
      'ol.breadcrumb__list a.breadcrumb__link[href="' . base_path() . '"]');
    // The item itself is not in the trail by default.
    $this->assertSession()->elementNotExists('css',
      'ol.breadcrumb__list a[href="' . $item->toUrl()->toString() . '"]');
  }

  /**
   * Deeper ancestors are shown as one "..." item before the parent.
   */
  public function testChainOfSeveralLevels(): void {
    $top = $this->createItem('Level one', [], 'Collection');
    $middle = $this->createItem('Level two', [$top], 'Collection');
    $lower = $this->createItem('Level three', [$middle], 'Collection');
    $leaf = $this->createItem('Level four', [$lower]);

    $this->drupalGet($leaf->toUrl());
    $this->assertCrumbs(['Home', '...', 'Level three']);
    $this->assertCrumbLinksTo($lower);
    $this->assertSession()->pageTextNotContains('Level one');
    // The ellipsis is text, not a link.
    $this->assertSession()->elementNotExists('xpath',
      '//ol[contains(@class, "breadcrumb__list")]//a[text()="..."]');

    $this->drupalGet($middle->toUrl());
    $this->assertCrumbs(['Home', 'Level one']);
  }

  /**
   * An item in several collections lists all of them in one item.
   */
  public function testMultipleParents(): void {
    $first = $this->createItem('First collection', [], 'Collection');
    $second = $this->createItem('Second collection', [], 'Collection');
    $item = $this->createItem('Shared item', [$first, $second]);
    $this->drupalGet($item->toUrl());
    $this->assertCrumbs(['Home', 'First collection | Second collection']);
    $this->assertCrumbLinksTo($first);
    $this->assertCrumbLinksTo($second);

    // One parent with its own parent is enough for the ellipsis.
    $top = $this->createItem('Top', [], 'Collection');
    $this->setParents($second, [$top]);
    $this->drupalGet($item->toUrl());
    $this->assertCrumbs([
      'Home',
      '...',
      'First collection | Second collection',
    ]);
  }

  /**
   * Membership cycles end: A in B and B in A, and an item in itself.
   */
  public function testCycles(): void {
    $a = $this->createItem('Item A', [], 'Collection');
    $b = $this->createItem('Item B', [$a], 'Collection');
    $this->setParents($a, [$b]);

    $this->drupalGet($a->toUrl());
    $this->assertSession()->statusCodeEquals(200);
    $this->assertCrumbs(['Home', '...', 'Item B']);
    $this->drupalGet($b->toUrl());
    $this->assertSession()->statusCodeEquals(200);
    $this->assertCrumbs(['Home', '...', 'Item A']);

    $self = $this->createItem('Self member', [], 'Collection');
    $this->setParents($self, [$self]);
    $this->drupalGet($self->toUrl());
    $this->assertSession()->statusCodeEquals(200);
    $this->assertCrumbs(['Home', '...', 'Self member']);
  }

  /**
   * A deleted parent is skipped, the other parents are still shown.
   */
  public function testDeletedParent(): void {
    $gone = $this->createItem('Deleted collection', [], 'Collection');
    $kept = $this->createItem('Kept collection', [], 'Collection');
    $item = $this->createItem('Orphaned item', [$gone, $kept]);
    $only = $this->createItem('Only orphaned', [$gone]);
    $gone->delete();

    $this->drupalGet($item->toUrl());
    $this->assertSession()->statusCodeEquals(200);
    $this->assertCrumbs(['Home', 'Kept collection']);

    $this->drupalGet($only->toUrl());
    $this->assertSession()->statusCodeEquals(200);
    $this->assertCrumbs(['Home']);
  }

  /**
   * Parents without a model, or with a deleted model, still get a link.
   */
  public function testParentWithoutModel(): void {
    $no_model = $this->createItem('Parent without model', [], NULL);
    $item = $this->createItem('Child of model-less', [$no_model]);
    $this->drupalGet($item->toUrl());
    $this->assertSession()->statusCodeEquals(200);
    $this->assertCrumbs(['Home', 'Parent without model']);
    $this->assertCrumbLinksTo($no_model);

    $this->models['Collection']->delete();
    $old_model = $this->createItem('Parent with deleted model', [], NULL);
    $old_model->set('field_model', 999)->save();
    $item = $this->createItem('Child of deleted model', [$old_model]);
    $this->drupalGet($item->toUrl());
    $this->assertSession()->statusCodeEquals(200);
    $this->assertCrumbs(['Home', 'Parent with deleted model']);
  }

  /**
   * A parent of a type without field_model (a basic page) gets a link.
   */
  public function testParentOfOtherType(): void {
    $page = $this->drupalCreateNode(['type' => 'page', 'title' => 'A page']);
    $item = $this->createItem('Child of a page', [$page]);
    $this->drupalGet($item->toUrl());
    $this->assertSession()->statusCodeEquals(200);
    $this->assertCrumbs(['Home', 'A page']);
    $this->assertCrumbLinksTo($page);
  }

  /**
   * Paged content parents link to the node page like other parents.
   */
  public function testPagedContentParent(): void {
    $book = $this->createItem('A book', [], 'Paged Content');
    $page = $this->createItem('Page 1', [$book]);
    $this->drupalGet($page->toUrl());
    $this->assertCrumbs(['Home', 'A book']);
    $this->assertCrumbLinksTo($book);
  }

  /**
   * Parent titles are printed as text, never as markup.
   */
  public function testTitlesAreEscaped(): void {
    $title = 'Fish & <em>Chips</em> <script>alert("x")</script>';
    $parent = $this->createItem($title, [], 'Collection');
    $item = $this->createItem('Escaped child', [$parent]);
    $this->drupalGet($item->toUrl());
    $this->assertCrumbs(['Home', $title]);
    $this->assertSession()->elementNotExists('css', 'ol.breadcrumb__list em');
    $this->assertSession()->elementNotExists('css',
      'ol.breadcrumb__list script');
    $this->assertSession()->responseContains(
      'Fish &amp; &lt;em&gt;Chips&lt;/em&gt;');
  }

  /**
   * With includeSelf, the item's own title ends the trail, as text.
   */
  public function testIncludeSelf(): void {
    $this->config('islandora_breadcrumbs.breadcrumbs')
      ->set('includeSelf', TRUE)
      ->save();
    $parent = $this->createItem('Self parent', [], 'Collection');
    $item = $this->createItem('Me & <b>myself</b>', [$parent]);
    $this->drupalGet($item->toUrl());
    $this->assertCrumbs(['Home', 'Self parent', 'Me & <b>myself</b>']);
    $this->assertSession()->elementNotExists('css', 'ol.breadcrumb__list b');

    // Admin routes (the edit form) don't get the title.
    $this->drupalLogin($this->drupalCreateUser([
      'bypass node access',
      'access content overview',
      'view the administration theme',
    ]));
    $this->drupalGet($item->toUrl('edit-form'));
    $this->assertSession()->statusCodeEquals(200);
    $this->assertCrumbs(['Home', 'Self parent']);
  }

  /**
   * Only the configured reference fields are followed, in config order.
   */
  public function testReferenceFieldsSetting(): void {
    $this->createEntityReferenceField('node', 'islandora_object',
      'field_part_of', 'Part of', 'node', 'default', []);
    $collection = $this->createItem('Member collection', [], 'Collection');
    $whole = $this->createItem('The whole', [], 'Collection');
    $item = $this->createItem('Part item', [$collection]);
    $item->set('field_part_of', $whole->id())->save();

    // Default config: field_member_of, then field_part_of.
    $this->drupalGet($item->toUrl());
    $this->assertCrumbs(['Home', 'Member collection | The whole']);

    $this->config('islandora_breadcrumbs.breadcrumbs')
      ->set('referenceFields', ['field_part_of'])
      ->save();
    $this->drupalGet($item->toUrl());
    $this->assertCrumbs(['Home', 'The whole']);
  }

}
