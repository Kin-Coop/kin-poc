<?php

namespace Drupal\kin_payment_requests\Plugin\WebformHandler;

use Drupal\webform\Plugin\WebformHandlerBase;
use Drupal\webform\WebformSubmissionInterface;

/**
 * Creates a Pending contribution for each new non-member payment request.
 *
 * Must run AFTER the CiviCRM handler on the same webform: it reads the contact
 * IDs that Webform CiviCRM saved for the submission. Give this handler a higher
 * weight than "CiviCRM" on the webform's Settings → Emails / Handlers tab.
 *
 * @WebformHandler(
 *   id = "kin_payment_request",
 *   label = @Translation("Kin: create pending contribution"),
 *   category = @Translation("CRM"),
 *   description = @Translation("Creates a Pending Gift (Group use) contribution from a non-member payment request."),
 *   cardinality = \Drupal\webform\Plugin\WebformHandlerInterface::CARDINALITY_SINGLE,
 *   results = \Drupal\webform\Plugin\WebformHandlerInterface::RESULTS_PROCESSED,
 *   submission = \Drupal\webform\Plugin\WebformHandlerInterface::SUBMISSION_OPTIONAL,
 * )
 */
class KinPaymentRequestHandler extends WebformHandlerBase {

  /**
   * Webform element keys (from the form's YAML).
   */
  const PAYEE_TYPE = 'civicrm_1_activity_1_cg45_custom_202';
  const AMOUNT = 'civicrm_1_activity_1_cg45_custom_206';
  const INVOICE_NUMBER = 'civicrm_1_activity_1_cg45_custom_205';
  const NOTE = 'civicrm_1_activity_1_cg45_custom_220';
  const GROUP_AGREED = 'civicrm_1_activity_1_cg45_custom_215';

  /**
   * Payee type option value => webform contact number.
   *
   * 1 = non-member individual (contact 4), 2 = non-member organisation
   * (contact 3), 3 = another Kin group (contact 5).
   */
  const PAYEE_CONTACT = ['1' => 4, '2' => 3, '3' => 5];

  /**
   * The webform contact number of the group member making the request.
   */
  const MEMBER_CONTACT = 1;

  /**
   * The webform contact number of the group making the request.
   */
  const GROUP_CONTACT = 2;

  /**
   * Fixed contribution values, matched by name or label in CiviCRM.
   */
  const FINANCIAL_TYPE = 'Non-member payment';
  const STATUS = 'Pending';
  const PAYMENT_METHOD = 'BACS Transfer';
  const REQUEST_TYPE = 'Non-member payment';

  /**
   * Custom fields, found by their set title and field label.
   */
  const FIELD_GROUP = ['Kin Contributions', 'Group'];
  const FIELD_NOTE = ['Kin Contributions', 'Note'];
  const FIELD_REFERENCE = ['Unique Contribution ID', 'Unique Contribution Reference'];
  const FIELD_REQUEST_TYPE = ['Gifts', 'Request Type'];
  const FIELD_ALL_AGREED = ['Gifts', 'All members agreed'];
  // Contact reference field (custom field 69) for the member who made the request.
  const FIELD_DELEGATED = ['Kin Contributions', 'Delegated Contributor'];

  /**
   * {@inheritdoc}
   */
  public function postSave(WebformSubmissionInterface $webform_submission, $update = TRUE) {
    // Only brand-new, completed submissions. Edits and drafts are skipped.
    if ($update || $webform_submission->isDraft()) {
      return;
    }

    $sid = (int) $webform_submission->id();

    // Never create two contributions for one submission.
    $done = \Drupal::keyValue('kin_payment_requests');
    if ($done->get($sid)) {
      return;
    }

    // Any failure is logged for staff; the member's submission still succeeds.
    try {
      $contribution_id = $this->createContribution($webform_submission);
      if ($contribution_id) {
        $done->set($sid, $contribution_id);
        $this->log()->notice('Pending contribution @cid created for payment request submission @sid.', [
          '@cid' => $contribution_id,
          '@sid' => $sid,
        ]);
      }
    }
    catch (\Throwable $e) {
      $this->log()->error('Could not create the pending contribution for payment request submission @sid. Please create it by hand. Error: @message', [
        '@sid' => $sid,
        '@message' => $e->getMessage(),
      ]);
    }
  }

  /**
   * Builds and saves the contribution. Returns its ID, or NULL if skipped.
   */
  protected function createContribution(WebformSubmissionInterface $submission): ?int {
    $sid = (int) $submission->id();
    $data = $submission->getData();
    \Drupal::service('civicrm')->initialize();

    // 1. Contact IDs saved by Webform CiviCRM for this submission.
    $contacts = $this->getCivicrmContactIds($sid);
    if ($contacts === NULL) {
      $this->log()->error('Payment request submission @sid: no CiviCRM record found. Make sure the "Kin: create pending contribution" handler is listed below the CiviCRM handler.', ['@sid' => $sid]);
      return NULL;
    }

    // 2. The payee, chosen by payee type, and the group making the request.
    $payee_type = (string) ($data[self::PAYEE_TYPE] ?? '');
    $payee_number = self::PAYEE_CONTACT[$payee_type] ?? NULL;
    $payee_id = $payee_number ? ($contacts[$payee_number] ?? 0) : 0;
    $group_id = $contacts[self::GROUP_CONTACT] ?? 0;
    $member_id = $contacts[self::MEMBER_CONTACT] ?? 0;

    // 3. The amount, as a positive number.
    $amount = $this->parseAmount($data[self::AMOUNT] ?? '');

    // Stop if anything essential is missing.
    $missing = [];
    if (!$payee_id) {
      $missing[] = 'payee contact (payee type "' . $payee_type . '")';
    }
    if (!$group_id) {
      $missing[] = 'group (contact 2)';
    }
    if ($amount === NULL) {
      $missing[] = 'a valid amount';
    }
    if ($missing) {
      $this->log()->error('Payment request submission @sid: no contribution created, missing @missing.', [
        '@sid' => $sid,
        '@missing' => implode(', ', $missing),
      ]);
      return NULL;
    }

    // 4. Look up the fixed values and custom fields in CiviCRM.
    $financial_type_id = $this->getFinancialTypeId(self::FINANCIAL_TYPE);
    $payment_method = $this->getPaymentMethodValue(self::PAYMENT_METHOD);
    $group_field = $this->getCustomField(...self::FIELD_GROUP);
    $note_field = $this->getCustomField(...self::FIELD_NOTE);
    $reference_field = $this->getCustomField(...self::FIELD_REFERENCE);
    $request_field = $this->getCustomField(...self::FIELD_REQUEST_TYPE);
    $agreed_field = $this->getCustomField(...self::FIELD_ALL_AGREED);
    $delegated_field = $this->getCustomField(...self::FIELD_DELEGATED);

    $reference = trim((string) ($data[self::INVOICE_NUMBER] ?? ''));
    //$group_id = $this->getCustomField(...self::FIELD_GROUP);
    $reference = $payee_id . '-' . $group_id . 'N-' . $reference;
    $note = trim((string) ($data[self::NOTE] ?? ''));

    // 5. The contribution itself. Money leaving the group is recorded as a
    // negative amount: a £500 invoice becomes -500.
    $values = [
      'contact_id' => $payee_id,
      'financial_type_id' => $financial_type_id,
      'total_amount' => -$amount,
      'currency' => 'GBP',
      'contribution_status_id:name' => self::STATUS,
      'receive_date' => date('Y-m-d H:i:s'),
      'payment_instrument_id' => $payment_method,
      'Kin_Contributions.Approved' => 'yes',
      $group_field['key'] => $this->fieldValue($group_field, $group_id),
      $request_field['key'] => $this->fieldValue($request_field, $this->getOptionValue($request_field, self::REQUEST_TYPE)),
    ];
    if ($note !== '') {
      $values[$note_field['key']] = $note;
    }
    if ($reference !== '') {
      $values[$reference_field['key']] = $reference;
    }
    if ($this->isTicked($data[self::GROUP_AGREED] ?? NULL)) {
      $values[$agreed_field['key']] = $this->agreedValue($agreed_field);
    }
    // Record the group member who made the request as the Delegated Contributor.
    if ($member_id) {
      $values[$delegated_field['key']] = $this->fieldValue($delegated_field, $member_id);
    }
    else {
      $this->log()->warning('Payment request submission @sid: no member (contact 1) found, so Delegated Contributor was left empty.', ['@sid' => $sid]);
    }

    // 6. Warn staff if this reference is already used by another contribution.
    if ($reference !== '') {
      $existing = \Civi\Api4\Contribution::get(FALSE)
        ->addSelect('id')
        ->addWhere($reference_field['key'], '=', $reference)
        ->execute()
        ->column('id');
    }

    // 7. Save, without permission checks: members can't create contributions.
    $contribution = \Civi\Api4\Contribution::create(FALSE)
      ->setValues($values)
      ->execute()
      ->first();
    $contribution_id = (int) $contribution['id'];

    if (!empty($existing)) {
      $this->log()->warning('Duplicate reference "@ref": new contribution @new has the same Unique Contribution Reference as contribution(s) @old. Check before paying.', [
        '@ref' => $reference,
        '@new' => $contribution_id,
        '@old' => implode(', ', $existing),
      ]);
    }

    return $contribution_id;
  }

  /**
   * Contact IDs for a submission, keyed by webform contact number (1, 2, ...).
   *
   * Webform CiviCRM writes these to its webform_civicrm_submissions table at
   * the end of its own post-save step. Returns NULL if there is no record yet.
   */
  protected function getCivicrmContactIds(int $sid): ?array {
    $row = \Drupal::database()->select('webform_civicrm_submissions', 'wcs')
      ->fields('wcs', ['contact_id', 'civicrm_data'])
      ->condition('sid', $sid)
      ->execute()
      ->fetchAssoc();
    if (!$row) {
      return NULL;
    }

    $ids = [];
    // Preferred: the entity data, keyed by contact number.
    $entities = @unserialize((string) $row['civicrm_data'], ['allowed_classes' => FALSE]);
    if (is_array($entities) && !empty($entities['contact']) && is_array($entities['contact'])) {
      foreach ($entities['contact'] as $number => $contact) {
        $ids[(int) $number] = (int) ($contact['id'] ?? 0);
      }
    }
    // Fallback: the "-12-425-889--" string, in contact order.
    if (!$ids && !empty($row['contact_id'])) {
      foreach (explode('-', trim($row['contact_id'], '-')) as $i => $cid) {
        $ids[$i + 1] = (int) $cid;
      }
    }
    return $ids;
  }

  /**
   * Turns "£1,234.50" into 1234.5. Returns NULL unless above zero.
   */
  protected function parseAmount($raw): ?float {
    $clean = preg_replace('/[^0-9.]/', '', (string) $raw);
    if ($clean === '' || !is_numeric($clean) || (float) $clean <= 0) {
      return NULL;
    }
    return round((float) $clean, 2);
  }

  /**
   * Whether a single "I confirm" checkbox was ticked.
   */
  protected function isTicked($value): bool {
    if (is_array($value)) {
      return (bool) array_filter($value);
    }
    return !empty($value);
  }

  /**
   * The ID of a financial type, by name.
   */
  protected function getFinancialTypeId(string $name): int {
    $id = \Civi\Api4\FinancialType::get(FALSE)
      ->addSelect('id')
      ->addWhere('name', '=', $name)
      ->execute()
      ->first()['id'] ?? NULL;
    if (!$id) {
      throw new \RuntimeException("Financial type \"$name\" not found.");
    }
    return (int) $id;
  }

  /**
   * The value of a payment method, by label or name.
   */
  protected function getPaymentMethodValue(string $label): string {
    $value = \Civi\Api4\OptionValue::get(FALSE)
      ->addSelect('value')
      ->addWhere('option_group_id:name', '=', 'payment_instrument')
      ->addWhere('is_active', '=', TRUE)
      ->addClause('OR', ['label', '=', $label], ['name', '=', $label])
      ->execute()
      ->first()['value'] ?? NULL;
    if ($value === NULL) {
      throw new \RuntimeException("Payment method \"$label\" not found in Payment Methods.");
    }
    return (string) $value;
  }

  /**
   * A custom field, found by its set's title and its own label.
   *
   * Returns its API key ("Set_name.field_name") and what's needed to format
   * a value for it.
   */
  protected function getCustomField(string $set_title, string $label): array {
    $field = \Civi\Api4\CustomField::get(FALSE)
      ->addSelect('name', 'custom_group_id.name', 'data_type', 'option_group_id', 'serialize')
      ->addWhere('custom_group_id.title', '=', $set_title)
      ->addWhere('label', '=', $label)
      ->execute()
      ->first();
    if (!$field) {
      throw new \RuntimeException("Custom field \"$label\" in set \"$set_title\" not found.");
    }
    $field['key'] = $field['custom_group_id.name'] . '.' . $field['name'];
    return $field;
  }

  /**
   * The stored value of a custom field's option, matched by label.
   */
  protected function getOptionValue(array $field, string $label): string {
    foreach ($this->getOptions($field) as $option) {
      if (mb_strtolower(trim($option['label'])) === mb_strtolower($label)) {
        return (string) $option['value'];
      }
    }
    throw new \RuntimeException("Option \"$label\" not found for field {$field['key']}.");
  }

  /**
   * The value meaning "yes, all members agreed".
   *
   * Works whether the field is Yes/No or a single-option checkbox.
   */
  protected function agreedValue(array $field) {
    if ($field['data_type'] === 'Boolean') {
      return TRUE;
    }
    $options = $this->getOptions($field);
    if (!$options) {
      throw new \RuntimeException("Field {$field['key']} has no options to tick.");
    }
    // Prefer an option labelled like "Yes" or "I confirm"; else the first one.
    $chosen = $options[0];
    foreach ($options as $option) {
      if (preg_match('/\b(yes|confirm|agree)/i', $option['label'])) {
        $chosen = $option;
        break;
      }
    }
    return $this->fieldValue($field, (string) $chosen['value']);
  }

  /**
   * Active options for a custom field.
   */
  protected function getOptions(array $field): array {
    if (empty($field['option_group_id'])) {
      return [];
    }
    $result = \Civi\Api4\OptionValue::get(FALSE)
      ->addSelect('value', 'label')
      ->addWhere('option_group_id', '=', $field['option_group_id'])
      ->addWhere('is_active', '=', TRUE)
      ->addOrderBy('weight')
      ->execute();
    return array_values($result->getArrayCopy());
  }

  /**
   * Wraps a value in a list when the field allows several values.
   */
  protected function fieldValue(array $field, $value) {
    return !empty($field['serialize']) ? [$value] : $value;
  }

  /**
   * This module's log channel (Reports → Recent log messages).
   */
  protected function log() {
    return \Drupal::logger('kin_payment_requests');
  }

}
