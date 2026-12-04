<?php

use Civi\Api4\Participant;
use Civi\Test\EventTestTrait;
use Civi\Test\FormTrait;
use Civi\Test\HeadlessInterface;
use Civi\Test\TransactionalInterface;

/**
 * Communication preferences on the event registration thank-you page.
 *
 * @group headless
 */
class CRM_Gdpr_EventThankYouTest extends \PHPUnit\Framework\TestCase implements HeadlessInterface, TransactionalInterface {

  use EventTestTrait;
  use FormTrait;

  public function setUpHeadless(): \Civi\Test\CiviEnvBuilder {
    return \Civi\Test::headless()->installMe(__DIR__)->apply();
  }

  public function testThankYouPageUsesRegisteredContact(): void {
    // No confirmation email: on 6.19 core's event tokens warn on this
    // extension's custom field (fixed in 6.20, civicrm-core e2c412db65).
    $event = $this->eventCreateUnpaid(['is_email_confirm' => FALSE]);

    $this->getTestForm('CRM_Event_Form_Registration_Register', [
      'first_name' => 'Participant',
      'last_name' => 'Example',
      'email-Primary' => 'participant@example.org',
    ], ['id' => $event['id']])
      ->addSubsequentForm('CRM_Event_Form_Registration_Confirm')
      ->addSubsequentForm('CRM_Event_Form_Registration_ThankYou')
      ->processForm();

    $contactID = Participant::get(FALSE)
      ->addSelect('contact_id')
      ->addWhere('event_id', '=', $event['id'])
      ->execute()
      ->single()['contact_id'];
    $this->assertSame($contactID, $this->getTemplateVariable('contactId'));
    $this->assertTrue(CRM_Contact_BAO_Contact_Utils::validChecksum($contactID, $this->getTemplateVariable('contact_cs')));
  }

}
