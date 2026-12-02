<?php

namespace Drupal\Tests\islandora_breadcrumbs\Functional;

use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests installing the module with only node and taxonomy and loading pages.
 *
 * The breadcrumb builder needs the node and taxonomy term storages (the
 * module doesn't declare them as dependencies); without taxonomy the
 * breadcrumb block is silently left out of every page.
 *
 * @group islandora_breadcrumbs
 */
#[RunTestsInSeparateProcesses]
class InstallTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'block',
    'node',
    'taxonomy',
    'islandora_breadcrumbs',
  ];

  /**
   * The default settings are installed and pages with a breadcrumb load.
   */
  public function testInstall(): void {
    $config = $this->config('islandora_breadcrumbs.breadcrumbs');
    $this->assertFalse($config->get('includeSelf'));
    $this->assertSame(['field_member_of', 'field_part_of'],
      $config->get('referenceFields'));

    $this->drupalPlaceBlock('system_breadcrumb_block');
    $this->drupalGet('<front>');
    $this->assertSession()->statusCodeEquals(200);
    $this->drupalGet('user/login');
    $this->assertSession()->statusCodeEquals(200);
    $this->drupalCreateContentType(['type' => 'article']);
    $node = $this->drupalCreateNode(['type' => 'article']);
    $this->drupalGet($node->toUrl());
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementTextEquals('css', 'ol.breadcrumb__list',
      'Home');
    $this->drupalLogin($this->drupalCreateUser([
      'administer site configuration',
    ]));
    $this->drupalGet('admin/config/islandora/breadcrumbs');
    $this->assertSession()->statusCodeEquals(200);
  }

}
