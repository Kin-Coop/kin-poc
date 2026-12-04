<?php
/*
 +--------------------------------------------------------------------+
 | Copyright CiviCRM LLC. All rights reserved.                        |
 |                                                                    |
 | This work is published under the GNU AGPLv3 license with some      |
 | permitted exceptions and without any warranty. For full license    |
 | and copyright information, see https://civicrm.org/licensing       |
 +--------------------------------------------------------------------+
 */

use Civi\Api4\StripePaymentintent;

require_once 'TestBase.php';

/**
 * @group headless
 */
class CRM_Stripe_PaymentintentFlagsTest extends CRM_Stripe_TestBase {

  public function tearDown(): void {
    StripePaymentintent::delete(FALSE)->addWhere('id', '>', 0)->execute();
    parent::tearDown();
  }

  private function writeFlags(array $flags): void {
    CRM_Stripe_BAO_StripePaymentintent::writeRecord([
      'stripe_intent_id' => 'pi_flags',
      'payment_processor_id' => $this->paymentProcessorID,
      'flags' => $flags,
    ]);
  }

  private function getFlags(): array {
    $flags = StripePaymentintent::get(FALSE)
      ->addWhere('stripe_intent_id', '=', 'pi_flags')
      ->execute()
      ->single()['flags'];
    return unserialize($flags);
  }

  public function testWriteRecordStoresTheFlagPassed() {
    $this->writeFlags(['XX']);
    $this->assertEquals(['XX'], $this->getFlags());
  }

  public function testWriteRecordMergesFlagsOnUpdate() {
    $this->writeFlags(['NC']);
    $this->writeFlags(['XX', 'NC']);
    $this->assertEquals(['NC', 'XX'], $this->getFlags());
  }

}
