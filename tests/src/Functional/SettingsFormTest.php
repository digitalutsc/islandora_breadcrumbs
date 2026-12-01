<?php

namespace Drupal\Tests\islandora_breadcrumbs\Functional;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the settings form at /admin/config/islandora/breadcrumbs.
 *
 * @group islandora_breadcrumbs
 */
#[RunTestsInSeparateProcesses]
class SettingsFormTest extends IslandoraBreadcrumbsTestBase {

  /**
   * Only site administrators can open the form.
   */
  public function testAccess(): void {
    $this->drupalGet('admin/config/islandora/breadcrumbs');
    $this->assertSession()->statusCodeEquals(403);
    $this->drupalLogin($this->drupalCreateUser(['access content']));
    $this->drupalGet('admin/config/islandora/breadcrumbs');
    $this->assertSession()->statusCodeEquals(403);
  }

  /**
   * The form shows the settings, validates field names and saves.
   */
  public function testSave(): void {
    $this->drupalLogin($this->drupalCreateUser([
      'administer site configuration',
    ]));
    $this->drupalGet('admin/config/islandora/breadcrumbs');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->checkboxNotChecked('includeSelf');
    $this->assertSession()->fieldValueEquals('referenceFields',
      "field_member_of\nfield_part_of");
    $this->assertSession()->pageTextContains('field_member_of');

    $this->submitForm(['referenceFields' => "field_member_of\nnot_a_field"],
      'Save configuration');
    $this->assertSession()->pageTextContains(
      '"not_a_field" is not a valid entity reference field!');
    $this->assertSame(['field_member_of', 'field_part_of'],
      $this->config('islandora_breadcrumbs.breadcrumbs')
        ->get('referenceFields'));

    $this->submitForm([
      'includeSelf' => TRUE,
      'referenceFields' => "  field_model \n\nfield_member_of\n",
    ], 'Save configuration');
    $this->assertSession()->pageTextContains(
      'The configuration options have been saved.');
    $config = $this->config('islandora_breadcrumbs.breadcrumbs');
    $this->assertSame(['field_model', 'field_member_of'],
      array_values($config->get('referenceFields')));
    $this->assertTrue($config->get('includeSelf'));
    $this->assertSession()->checkboxChecked('includeSelf');
    $this->assertSession()->fieldValueEquals('referenceFields',
      "field_model\nfield_member_of");

    $this->submitForm(['includeSelf' => FALSE], 'Save configuration');
    $this->assertFalse($this->config('islandora_breadcrumbs.breadcrumbs')
      ->get('includeSelf'));
  }

}
