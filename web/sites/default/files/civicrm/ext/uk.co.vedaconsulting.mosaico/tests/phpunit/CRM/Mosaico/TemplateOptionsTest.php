<?php

use Civi\Api4\Mailing;
use Civi\Test\ContactTestTrait;
use Civi\Test\HeadlessInterface;
use Civi\Test\TransactionalInterface;

require_once __DIR__ . '/TestCase.php';

/**
 * Ensures Mosaico mailings always persist non-empty JSON objects in
 * `civicrm_mailing.template_options`, avoiding PHP's empty-array `[]`
 * serialization when read back by the Angular editor.
 *
 * @group headless
 */
class CRM_Mosaico_TemplateOptionsTest extends CRM_Mosaico_TestCase implements HeadlessInterface, TransactionalInterface {

  use ContactTestTrait;

  protected $ids = [];

  public function setUpHeadless() {
    return \Civi\Test::headless()
      ->install(['org.civicrm.flexmailer', 'uk.co.vedaconsulting.mosaico'])
      ->apply();
  }

  protected function setUp(): void {
    parent::setUp();
    $this->createLoggedInUser();
  }

  public function testCreateMosaicoMailingDefaultsTemplateOptions(): void {
    $created = Mailing::create(FALSE)
      ->addValue('name', '')
      ->addValue('template_type', 'mosaico')
      ->execute()
      ->first();

    $raw = CRM_Core_DAO::singleValueQuery(
      'SELECT template_options FROM civicrm_mailing WHERE id = %1',
      [1 => [$created['id'], 'Integer']]
    );
    $this->assertSame('{"nonce":1}', $raw);

    $fetched = Mailing::get(FALSE)
      ->addSelect('*', 'custom.*')
      ->addWhere('id', '=', $created['id'])
      ->execute()
      ->first();
    $this->assertSame(['nonce' => 1], $fetched['template_options']);
    $this->assertSame('{"nonce":1}', json_encode($fetched['template_options']));
  }

  public function testSaveEmptyArrayTemplateOptionsNormalizesToObject(): void {
    $created = Mailing::create(FALSE)
      ->addValue('name', 'Draft Mosaico')
      ->addValue('template_type', 'mosaico')
      ->execute()
      ->first();

    Mailing::save(FALSE)
      ->addRecord([
        'id' => $created['id'],
        'template_type' => 'mosaico',
        'template_options' => [],
      ])
      ->execute();

    $raw = CRM_Core_DAO::singleValueQuery(
      'SELECT template_options FROM civicrm_mailing WHERE id = %1',
      [1 => [$created['id'], 'Integer']]
    );
    $this->assertSame('{"nonce":1}', $raw);
  }

  public function testExistingTemplateOptionsPreservedOnCreateAndPartialUpdate(): void {
    $options = [
      'mosaicoTemplate' => 'versafix-1',
      'mosaicoMetadata' => '{"template":"versafix-1"}',
      'mosaicoContent' => '{"main":{}}',
    ];
    $created = Mailing::create(FALSE)
      ->addValue('name', 'Populated Mosaico')
      ->addValue('template_type', 'mosaico')
      ->addValue('template_options', $options)
      ->execute()
      ->first();

    Mailing::update(FALSE)
      ->addWhere('id', '=', $created['id'])
      ->addValue('subject', 'Updated Subject')
      ->execute();

    $fetched = Mailing::get(FALSE)
      ->addSelect('subject', 'template_options')
      ->addWhere('id', '=', $created['id'])
      ->execute()
      ->first();
    $this->assertSame('Updated Subject', $fetched['subject']);
    $this->assertSame($options, $fetched['template_options']);
  }

}
