<?php

use Civi\Api4\Activity;
use Civi\Api4\Contact;
use Civi\Test\HeadlessInterface;
use Civi\Test\TransactionalInterface;
use CRM_Gdpr_ExtensionUtil as E;

/**
 * @group headless
 */
class CRM_Gdpr_Page_AJAXTest extends \PHPUnit\Framework\TestCase implements HeadlessInterface, TransactionalInterface {

  private array $originalPost;

  public function setUpHeadless(): \Civi\Test\CiviEnvBuilder {
    return \Civi\Test::headless()->installMe(__DIR__)->apply();
  }

  protected function setUp(): void {
    parent::setUp();
    $this->originalPost = $_POST;
  }

  protected function tearDown(): void {
    $_POST = $this->originalPost;
    parent::tearDown();
  }

  public function testInvalidChecksumReturnsFixedMessage(): void {
    $contactID = $this->createContact();
    $_POST = [
      'contactId' => (string) $contactID,
      'contact_cs' => '<b id="marker">unescaped</b>',
      'preference' => [],
    ];

    $exit = $this->runCommPreferenceSubmission();

    $this->assertSame('', $exit['output']);
    $response = $exit['response'];
    $this->assertSame(403, $response->getStatusCode());
    $this->assertSame('text/plain; charset=utf-8', $response->getHeaderLine('Content-Type'));
    $this->assertSame(E::ts('Failed to update communication preferences.'), (string) $response->getBody());
  }

  public function testMissingContactReturnsFixedMessage(): void {
    $_POST = ['contact_cs' => '<b id="marker">unescaped</b>'];

    $response = $this->runCommPreferenceSubmission()['response'];

    $this->assertSame(403, $response->getStatusCode());
    $this->assertSame(E::ts('Failed to update communication preferences.'), (string) $response->getBody());
  }

  public function testValidChecksumUpdatesPreferences(): void {
    $contactID = $this->createContact();
    $_POST = [
      'contactId' => (string) $contactID,
      'contact_cs' => CRM_Contact_BAO_Contact_Utils::generateChecksum($contactID),
      'preference' => [],
    ];

    $exit = $this->runCommPreferenceSubmission();

    $this->assertNull($exit['response']);
    $this->assertSame('Thank you for updating your Communication Preferences..', $exit['output']);
    $activityCount = Activity::get(FALSE)
      ->addWhere('activity_type_id:name', '=', 'Update_Communication_Preferences')
      ->addWhere('target_contact_id', 'CONTAINS', $contactID)
      ->execute()
      ->count();
    $this->assertSame(1, $activityCount);
  }

  private function createContact(): int {
    return Contact::create(FALSE)
      ->addValue('contact_type', 'Individual')
      ->addValue('first_name', 'Test')
      ->execute()
      ->first()['id'];
  }

  /**
   * Run the AJAX callback until civiExit().
   *
   * @return array
   *   'output': what it echoed; 'response': the PSR-7 response it sent, if any.
   */
  private function runCommPreferenceSubmission(): array {
    ob_start();
    try {
      CRM_Gdpr_Page_AJAX::commPreferenceSubmission();
    }
    catch (CRM_Core_Exception_PrematureExitException $e) {
      return [
        'output' => ob_get_clean(),
        'response' => $e->errorData['response'] ?? NULL,
      ];
    }
    ob_end_clean();
    $this->fail('Expected civiExit()');
  }

}
