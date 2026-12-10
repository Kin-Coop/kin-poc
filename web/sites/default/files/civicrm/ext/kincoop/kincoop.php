<?php

require_once 'kincoop.civix.php';

use CRM_Kincoop_ExtensionUtil as E;
use Civi\Api4\Relationship;
use Civi\Api4\Contribution;
use Civi\Api4\Contact;

const GIFT_FT_NAME = 'Gift';

const REVERSIBLE_AMOUNT_KEYS = array(
  'line_total' => TRUE,
  'line_total_inclusive' => TRUE,
  'net_amount' => TRUE,
  'total_amount' => TRUE,
  'unit_price' => TRUE,
);

function kincoop_civicrm_custom($op, $groupID, $entityID, &$params) {
  // IDs of the Kin_Contributions and Unique_Contribution_ID custom groups
  if (!in_array($op, ['create', 'edit']) || !in_array($groupID, [9, 24])) {
    return;
  }
  $c = \Civi\Api4\Contribution::get(FALSE)
    ->addSelect('contact_id', 'contribution_page_id',
      'Kin_Contributions.Household', 'Unique_Contribution_ID.Unique_Contribution_Reference')
    ->addWhere('id', '=', $entityID)
    ->execute()->first();
  if (!$c || $c['contribution_page_id'] != 11
    || empty($c['Kin_Contributions.Household'])
    || !empty($c['Unique_Contribution_ID.Unique_Contribution_Reference'])
    ) {
    return;
  }
  $values = [
    'entityID' => $entityID,
    'custom_61' => $c['contact_id'] . '-' . $c['Kin_Contributions.Household'] . 'E',
  ];
  CRM_Core_BAO_CustomValueTable::setValues($values);
  CRM_Core_Session::singleton()->set('bank_reference', $values['custom_61'], 'kincoop');
}

/**
 * Implements hook_civicrm_pre
 *
 * @link http://wiki.civicrm.org/confluence/display/CRMDOC/hook_civicrm_pre
 */
function kincoop_civicrm_pre($op, $objectName, $id, &$params)
{
  if (isset($params['financial_type_id'])) {
    if (isNewContribution($objectName, $op) && isAssociatedWithGift($params)) {
      reverseSignsOnAmounts($params);
    }
  }

  // Send email to delegated contributor when contribution is set to completed
  // No need to send one to the contributor as they will recieve the normal one via civirules anyway
  if ($objectName === 'Contribution' && $op === 'edit') {

    // Has it been set to completed?
    if ($params['contribution_status_id'] == 1) {
      $contribution = \Civi\Api4\Contribution::get(FALSE)
        ->addSelect('*', 'custom.*')
        ->addWhere('id', '=', $id)
        ->execute()
        ->first();

      // Has it been delegated and was it originally pending and is it a donation?
      if (
        $contribution["Kin_Contributions.Delegated_Contributor"]
        && $contribution["contribution_status_id"] != 1
        && $contribution["financial_type_id"] == 1
      ) {

        $delegate_id = $contribution["Kin_Contributions.Delegated_Contributor"];
        $contribution_id = $params['id'];

        $group = \Civi\Api4\Contact::get()
          ->addSelect('custom.*', '*', 'email_primary.email')
          ->addWhere('id', '=', $contribution["Kin_Contributions.Household"])
          ->execute()
          ->first();

        $onBehalfOf = \Civi\Api4\Contact::get()
          ->addSelect('custom.*', '*', 'email_primary.email')
          ->addWhere('id', '=', $contribution["contact_id"])
          ->execute()
          ->first();

        $delegate = \Civi\Api4\Contact::get()
          ->addSelect('custom.*', '*', 'email_primary.email')
          ->addWhere('id', '=', $delegate_id)
          ->execute()
          ->first();

        // Send email to delegate confirming contribution
        $delivery = \CRM_Core_BAO_MessageTemplate::sendTemplate([
          'workflow' => 'onbehalfof_delegate_completed',
          'tokenContext' => [
            'contactId' => $delegate_id,
            'contributionId' => $contribution_id,
          ],
          'tplParams' => [
            'group' => $group['display_name'],
            'onBehalfOf' => $onBehalfOf,
          ],
          'toEmail' => $delegate['email_primary.email'],
          'from' => '"Kin" <members@kin.coop>',
        ]);
      }
    }
  }

  if ($objectName === 'Contribution' && $op === 'create') {
    Civi::log()->debug(print_r($params, TRUE));
    // Check if custom override email field was submitted

    //Civi::log()->debug('New email: ' . $_POST['email-5']);
    // This is code for on behalf of to submit a contribution on behalf of someone else
    // It uses the contribution page/form 8
    if (!empty($params['contribution_page_id']) && $params['contribution_page_id'] == 8) {
      if (!empty($_POST['email-5'])) {
        $overrideEmail = trim($_POST['email-5']);

        // Get contact id from email
        try {
          $contacts = \Civi\Api4\Contact::get(FALSE)
            ->addSelect('id')
            ->addWhere('email_primary.email', '=', $overrideEmail)
            ->setLimit(1)
            ->execute();

          if (!empty($contacts[0]['id'])) {
            $new_contact_id = $contacts[0]['id'];
            if ($params['contact_id'] != $new_contact_id) {
              $params['contact_id'] = $new_contact_id;
              \Civi::log()->info("Contact ID overridden based on email: $overrideEmail", [
                'new_contact_id' => $params['contact_id'],
              ]);
            }
          } else {
            \Civi::log()->warning("No contact found for override email: $overrideEmail");
          }
        } catch (CiviCRM_API4_Exception $e) {
          \Civi::log()->error("API error during email lookup: " . $e->getMessage());
        }
      }
    }

    /*
    // Check that this is not a duplicate contribution where the user has clicked more than once on the submit button
    $contactId = $params['contact_id'] ?? NULL;
    $amount    = $params['total_amount'] ?? NULL;
    if (!$contactId || !$amount) {
      return;
    }

    // Look for an identical contribution in the last 20 seconds.
    $window = date('Y-m-d H:i:s', time() - 20);
    $existing = \Civi\Api4\Contribution::get(FALSE)
      ->addWhere('contact_id', '=', $contactId)
      ->addWhere('total_amount', '=', $amount)
      ->addWhere('receive_date', '>=', $window)
      ->selectRowCount()
      ->execute()
      ->countMatched();

    if ($existing > 0) {
      throw new \CRM_Core_Exception('Duplicate contribution blocked (kincoop): identical contribution created moments ago.');
    }
    */
  }

  if($objectName === 'ContributionRecur' && $op === 'create') {
    // Check that this is not a duplicate contribution where the user has clicked more than once on the submit button
    $contactId = $params['contact_id'] ?? NULL;
    $amount    = $params['total_amount'] ?? NULL;
    if (!$contactId || !$amount) {
      return;
    }

    // Look for an identical contribution in the last 20 seconds.
    $window = date('Y-m-d H:i:s', time() - 20);
    $existing = \Civi\Api4\ContributionRecur::get(FALSE)
      ->addWhere('contact_id', '=', $contactId)
      ->addWhere('amount', '=', $amount)
      ->addWhere('create_date', '>=', $window)
      ->selectRowCount()
      ->execute()
      ->countMatched();

    if ($existing > 0) {
      throw new \CRM_Core_Exception('Duplicate contribution blocked (kincoop): identical contribution created moments ago.');
    }
  }
}

function kincoop_civicrm_post(string $op, string $objectName, int $objectId, &$objectRef)
{
  // Debugging
  /*
  if ($objectName === 'Contribution' && $op === 'edit') {
    \Civi::log()->debug('Contribution edit hook fired', [
      'id' => $objectId,
      'request' => \CRM_Utils_Request::id() ?? uniqid('req_', true),
      'backtrace' => (new \Exception())->getTraceAsString(),
    ]);
  }
  */

  // Update the recurring contribution custom fields with the reference and group
  if($objectName === 'ContributionRecur' && $op === 'create') {
    if(isset($_POST['custom_61']) && isset($_POST['custom_25'])) {
      try {
        $results = \Civi\Api4\ContributionRecur::update(FALSE)
          ->addValue('Recurring_Contributions_Fields.Unique_Reference', $_POST["custom_61"])
          ->addValue('Recurring_Contributions_Fields.Group', $_POST["custom_25"])
          ->addWhere('id', '=', $objectId)
          ->execute();

      } catch (CiviCRM_API3_Exception $e) {
        \Civi::log()->error('Failed to update custom fields for new contribution recur record ' . $objectId . ': ' . $e->getMessage());
      }
    }
  }

  if ($objectName == 'Relationship' && $op == 'edit') {
    try {
      // Fetch relationship with custom fields
      $rel = Relationship::get(FALSE)
        ->addSelect('id', 'Household.Relationship_Status', 'is_active')
        ->addWhere('id', '=', $objectId)
        ->addWhere('is_active', '=', TRUE)
        ->addWhere('Household.Relationship_Status', '=', 'withdrawal approved')
        ->execute()
        ->first();

      // If status is set to "withdrawal approved", disable the relationship
      if ($rel && $rel['Household.Relationship_Status'] === 'withdrawal approved') {
        Relationship::update(FALSE)
          ->addWhere('id', '=', $objectId)
          ->addValue('is_active', 0)
          ->execute();

        \Civi::log()->info("Relationship {$objectId} disabled (withdrawal approved).");
      }
    } catch (\Exception $e) {
      \Civi::log()->error("Error in kincoop_civicrm_post for Relationship $objectId: " . $e->getMessage());
    }
  }

  if ($objectName === 'Individual' && $op === 'create') {
    //add hidden relationship to household
    //this is the sign up form with invitation to a particular group

    $household = \Civi\Api4\Contact::get(FALSE)
      ->addSelect('Chosen_Group.Why_Join_Group', 'Chosen_Group.Group')
      ->addWhere('id', '=', $objectId)
      ->setLimit(1)
      ->execute()
      ->first();

    if (!empty($household['Chosen_Group.Group'] && is_int($household['Chosen_Group.Group']))) {
      try {
        // Create the relationship (Individual is a member of Household).
        $results = \Civi\Api4\Relationship::create(FALSE)
          ->addValue('contact_id_a', $objectId)
          ->addValue('contact_id_b', $household['Chosen_Group.Group'])
          ->addValue('relationship_type_id', 8)
          ->addValue('Household.Why_Do_You_Want_to_Join_', $household['Chosen_Group.Why_Join_Group'])
          ->addValue('is_active', TRUE)
          ->addValue('Household.Relationship_Status', 'application pending')
          ->addValue('start_date', date('Y-m-d'))
          ->execute();
      } catch (CiviCRM_API3_Exception $e) {
        \Civi::log()->error('kincoop: Failed to create relationship: ' . $e->getMessage());
      }
    }
  }

  // Add Ben and Rob as activity assignees to the Talk to Us activity when users
  // fill out the Talk to Us webform - It doesn't seem to be possible to add them in the form itself
  if ($objectName === 'Activity' && $op === 'create') {

    if ($objectRef->subject == 'Talk to Kin phone call') {
      // Define your additional assignee contact IDs.
      $assignee_ids = [2, 3]; // Ben and Rob

      foreach ($assignee_ids as $cid) {
        try {
          \Civi\Api4\ActivityContact::create(FALSE)
            ->addValue('contact_id', $cid)
            ->addValue('activity_id', $objectId)
            ->addValue('record_type_id', 1)
            ->execute();
        } catch (CiviCRM_API3_Exception $e) {
          Civi::log()->error('Failed to add assignee to activity', [
            'activity_id' => $objectId,
            'contact_id' => $cid,
            'error' => $e->getMessage(),
          ]);
        }
      }
    }
  }

  // Add the contributor name to a custom field on the contribution. This means that their name can be used as a token in message templates
  if ($objectName === 'Contribution' && $op === 'create') {
    $contactId = $objectRef->contact_id;

    $contact = \Civi\Api4\Contact::get( FALSE )
                                 ->addSelect( 'display_name' )
                                 ->addWhere( 'id', '=', $contactId )
                                 ->execute()
                                 ->first();

    if ( $contact ) {
      try {
        \Civi\Api4\Contribution::update( FALSE )
                               ->addValue( 'Kin_Contributions.Contributor', $contact['display_name'] ) // replace XX
                               ->addWhere( 'id', '=', $objectId )
                               ->execute();
      } catch (CiviCRM_API3_Exception $e) {
        \Civi::log()->error('kincoop: Failed to update contribution: ' . $e->getMessage());
      }
    }

    /*
    if ($objectRef->contribution_page_id == 11) {
      $c = \Civi\Api4\Contribution::get(FALSE)
        //->addSelect('contact_id', 'Kin_Contributions.Household', 'Unique_Contribution_ID.Unique_Contribution_Reference')
        ->addSelect('custom.*')
        ->addWhere('id', '=', $objectId)
        ->execute()->first();
      if ($c['Kin_Contributions.Household'] && $c['Unique_Contribution_ID.Unique_Contribution_Reference']) {
        \Civi\Api4\Contribution::update(FALSE)
          ->addWhere('id', '=', $objectId)
          ->addValue('Unique_Contribution_ID.Unique_Contribution_Reference', $c['contact_id'] . '-' . $c['Kin_Contributions.Household'])
          ->execute();
      }
    }
    */
  }
}

/**
 * Implements hook_civicrm_post().
 */
// Send out the receipt email manually for recurring payments (form id 7) because by default receipt emails
// don't get sent for pending transactions using a payment processor. We are only using a payment processor
// for recurring transactions. The alternative would be to update the payment processor class that just extends the real one
// and then implements the function isSendReceiptForPending and returns TRUE instead of FALSE
// (see https://github.com/civicrm/civicrm-core/blob/6bdf4c122348e57b708ff31d76fc45dad21ae1f8/CRM/Core/Payment.php#L1955 and
// https://chat.civicrm.org/civicrm/pl/yj64iwrh6fyrzgcdw8wziabm4a)
function kincoop_civicrm_postCommit($op, $objectName, $objectId, &$objectRef) {

  if($objectName === 'ContributionRecur' && $op === 'create') {

    // We are using this method of sending emails as the contribution recur template
    // is not properly picking up the total amount or reference
    $period = $objectRef->frequency_unit;
    $amount = $objectRef->amount;
    $contactId = $objectRef->contact_id;

    $contributionRecurs = \Civi\Api4\ContributionRecur::get(FALSE)
      ->addSelect('Recurring_Contributions_Fields.Group', 'Recurring_Contributions_Fields.Unique_Reference')
      ->addWhere('id', '=', $objectId)
      ->execute()
      ->first();

    $contacts = \Civi\Api4\Contact::get(FALSE)
      ->addSelect('email_primary.email')
      ->addWhere('id', '=', $contactId)
      ->execute()
      ->first();

    $ref = $contributionRecurs['Recurring_Contributions_Fields.Unique_Reference'];
    $email = $contacts['email_primary.email'];
    $group_id = $contributionRecurs['Recurring_Contributions_Fields.Group'];
    // Is this for Kin membership or a group?
    $template_id = $group_id == 425 ? 140 : 141;

    $group = \Civi\Api4\Contact::get(FALSE)
      ->addSelect('display_name', 'email_primary.email')
      ->addWhere('id', '=', $group_id)
      ->execute()
      ->first();

    $params = [
      'id' => $template_id, // The ID of your message template
      'contact_id' => $contactId, // Recipient’s contact ID
      'from' => '"Kin Cooperative" <members@kin.coop>',
      'to_email' => $email,
      'tokenContext' => [
        'contactId' => $contactId,
        'contributionRecurId' => $objectId,
      ],
      'tplParams' => [
        'period' => $period,
        'amount' => $amount,
        'ref' => $ref,
        'group' => $group['display_name'],
        //'contribution_id' => $contribution_id,
      ]
    ];

    $result = civicrm_api3('MessageTemplate', 'send', $params);

    // Next up: update contribution start date and recurring next scheduled date based on the date
    // the user entered in the start date field on the recurring contribution form
    $submitted = CRM_Utils_Request::retrieve('kincoop_start_date', 'String');

    if ($submitted) {
      $start = new DateTime($submitted);
      $frequencyUnit = $objectRef->frequency_unit;      // day/week/month/year
      $frequencyInterval = (int) $objectRef->frequency_interval;
      $next = clone $start;
      $next->modify("+{$frequencyInterval} {$frequencyUnit}");

      // Stash the start date in the session so we can retrieve it on the contribution thank you form page (see buildForm below).
      CRM_Core_Session::singleton()->set('kincoop_start_date', $start->format('Y-m-d'), 'kincoop');

      \Civi\Api4\ContributionRecur::update(FALSE)
        ->addWhere('id', '=', $objectId)
        ->addValue('start_date', $start->format('Y-m-d H:i:s'))
        ->addValue('next_sched_contribution_date', $next->format('Y-m-d H:i:s'))
        ->execute();

      $first = \Civi\Api4\Contribution::get(FALSE)
        ->addSelect('id')
        ->addWhere('contribution_recur_id', '=', $objectId)
        ->addOrderBy('id', 'ASC')
        ->setLimit(1)
        ->execute()
        ->first();

      if ($first) {
        \Civi\Api4\Contribution::update(FALSE)
          ->addWhere('id', '=', $first['id'])
          ->addValue('receive_date', $start->format('Y-m-d H:i:s'))
          ->execute();
      }
    }
  }
}

// Re-direct all emails to me on dev sites
function kincoop_civicrm_alterMailParams(&$params, $context)
{
  if (str_contains($_SERVER['HTTP_HOST'], 'dev.kin')) {
    $params['toEmail'] = 'members@kin.coop';
    $params['cc'] = 'members@kin.coop';
    $params['bcc'] = 'members@kin.coop';
  }
}

/**
 * Implements hook_civicrm_config().
 *
 * @link https://docs.civicrm.org/dev/en/latest/hooks/hook_civicrm_config/
 */
function kincoop_civicrm_config(&$config): void
{
  _kincoop_civix_civicrm_config($config);
}

/**
 * Implements hook_civicrm_install().
 *
 * @link https://docs.civicrm.org/dev/en/latest/hooks/hook_civicrm_install
 */
function kincoop_civicrm_install(): void
{
  _kincoop_civix_civicrm_install();
}

/**
 * Implements hook_civicrm_enable().
 *
 * @link https://docs.civicrm.org/dev/en/latest/hooks/hook_civicrm_enable
 */
function kincoop_civicrm_enable(): void
{
  _kincoop_civix_civicrm_enable();
}

/**
 * Implements hook_civicrm_xmlMenu().
 *
 * Register menu items for custom forms.
 */

/*
function kincoop_civicrm_xmlMenu(&$files) {
  _kincoop_civix_civicrm_xmlMenu($files);
}
*/
/**
 * Implements hook_civicrm_alterMenu().
 */


function kincoop_civicrm_alterMenu(&$items)
{
  $items['civicrm/civirule/form/action/contribution/oneoffreceipt'] = [
    'page_callback' => 'CRM_CivirulesActions_Contribution_Form_OneOffContributionReceipt',
    'title' => 'Configure One-Off Contribution Receipt',
    'access_arguments' => [['administer CiviCRM'], 'and'],
  ];
  $items['civicrm/civirule/form/action/contribution/sendemailhouseholdadmins'] = [
    'page_callback' => 'CRM_CivirulesActions_Contribution_Form_SendEmailHouseholdAdmins',
    'title' => 'Configure Send Email to Household Admins',
    'access_arguments' => [['administer CiviCRM'], 'and'],
  ];
}


function isNewContribution($objectName, $op): bool
{
  return $objectName == 'Contribution' && $op == 'create';
}

function isAssociatedWithGift($contributionData): bool
{
  $financialTypeId = getFromObjectOrArray($contributionData, 'financial_type_id');
  if (!isset($financialTypeId)) {
    return FALSE;
  }
  $ftName = CRM_Core_DAO::singleValueQuery('SELECT name FROM civicrm_financial_type WHERE id = %1',
    array(1 => array($financialTypeId, 'Integer')));
  return $ftName == GIFT_FT_NAME;
}

function reverseSignsOnAmounts(&$params): void
{
  array_walk_recursive($params, 'reverseSignIfAppropriate');
}

function reverseSignIfAppropriate(&$item, $key): void
{
  if (!isReversibleAmount($key)) {
    return;
  }
  if (is_numeric($item)) {
    $item = -$item;
  } elseif (is_string($item)) {
    $item = '-' . $item;
  }
}

function isReversibleAmount($key): bool
{
  return array_key_exists($key, REVERSIBLE_AMOUNT_KEYS);
}

function getHouseholdContactId($contributionData): ?int
{
  $contributionId = getFromObjectOrArray($contributionData, 'id');
  if (!isset($contributionId)) {
    Civi::log()->debug('$contributionId not present');
    return null;
  }
  //Civi::log()->debug('[' . __FUNCTION__ . '] $contributionId: ' . $contributionId);

  $contributionCustomGroupTableName = CRM_Core_DAO::singleValueQuery(
    'SELECT table_name FROM civicrm_custom_group WHERE extends = \'Contribution\'');

  $householdCustomFieldId = CRM_Core_DAO::singleValueQuery(
    'SELECT id FROM civicrm_custom_field WHERE name = \'Household\'');
  $householdContactIdColumnName = 'household_' . $householdCustomFieldId;

  return CRM_Core_DAO::singleValueQuery(
    'SELECT ' . $householdContactIdColumnName .
    ' FROM ' . $contributionCustomGroupTableName .
    ' WHERE entity_id = %1',
    array(1 => array($contributionId, 'Integer')));
}

function getFromObjectOrArray($objectOrArray, $key)
{
  $array = (array)$objectOrArray;
  return $array[$key] ?? null;
}

/*
function kincoop_civicrm_pageRun($page): void {
  $pageName = $page->getVar('_name');
  if ($pageName == 'CRM_Admin_Page_Tag') {

  }
}
*/

/**
 * Implements hook_civicrm_buildForm().
 *
 * Set a default value for an event price set field.
 *
 * @param string $formName
 * @param CRM_Core_Form $form
 */
function kincoop_civicrm_buildForm($formName, $form)
{
  //Civi::log()->debug('Contents of $formName: ' . print_r($formName, TRUE));
  //Civi::log()->debug('Contents of $formName: ' . print_r($form, TRUE));
  $groupid = CRM_Utils_Request::retrieve('groupid', 'Positive');

  $targets = [
    'CRM_Contribute_Form_Contribution_Main',
    'CRM_Contribute_Form_Contribution_Confirm',
  ];
  if (in_array($formName, $targets)) {
    CRM_Core_Resources::singleton()->addScript('
      CRM.$(function($) {
        $("form.CRM_Contribute_Form_Contribution_Main, form.CRM_Contribute_Form_Contribution_Confirm")
          .on("submit", function() {
            var $btns = $(this).find("button[type=submit], input[type=submit]");
            if ($btns.data("kincoop-submitted")) { return false; }
            $btns.data("kincoop-submitted", true).prop("disabled", true);
            // Re-enable if client validation blocks submission.
            setTimeout(function() {
              if ($(".crm-error, .error").length) {
                $btns.prop("disabled", false).removeData("kincoop-submitted");
              }
            }, 100);
          });
      });
    ');
  }

  if ($formName == 'CRM_Contribute_Form_Contribution_ThankYou') {
    $groupid = null;

    // Try to get from CiviCRM session first
    $session = CRM_Core_Session::singleton();
    $groupid = $session->get('contribution_groupid');

    // Fallback to PHP session
    if (!$groupid && isset($_SESSION['civicrm_groupid'])) {
      $groupid = $_SESSION['civicrm_groupid'];
    }

    if ($groupid) {
      $backUrl = "/member/group/{$groupid}";
      $page = "Return to Group Page";
      if ($form->_id == 8 || $form->_id == 4 || $form->_id == 9) {
        $backUrl = "/";
        $page = "Return to Home Page";
      }

      $investment ="";

      if($form->_id == 8 || $form->_id == 7){
        $session = CRM_Core_Session::singleton();
        $startDate = $session->get('kincoop_start_date', 'kincoop');
        if ($startDate) {
          $display = (new DateTime($startDate))->format('jS F Y'); // 3rd September 2026
          $form->assign('kincoopStartDate', $display);

          CRM_Core_Region::instance('page-body')->add([
            'markup' => '<div class="crm-section kincoop-thankyou-startdate">'
              . '<label>' . ts('Start date:') . '</label> '
              . '<strong>' . htmlspecialchars($display) . '</strong>'
              . '</div>',
          ]);

          Civi::resources()->addScript('
          CRM.$(function($) {
            // move the whole section to just before the amount/recurring area
            var $field = $(".kincoop-thankyou-startdate");
            // pick a stable anchor already on the page:
            var $anchor = $("#editrow-custom_61").first();
            if ($field.length && $anchor.length) {
              $field.insertAfter($anchor);
            }
          });
        ');

          $session->set('kincoop_start_date', NULL, 'kincoop'); // clear after use
        }
      } elseif($form->_id == 9) {
        $investment = "var contribution = $('.crm-group.amount_display-group .header-dark');
          if (contribution.length) {
            contribution.text($('.crm-group.amount_display-group .header-dark').text().replace('Contribution', 'Investment'));
          }";
      } elseif ($form->_id == 11) {
        Civi::resources()->addStyle('.crm-profile-id-42 { display: none; }');
        $ref = CRM_Core_Session::singleton()->get('bank_reference', 'kincoop');
        if ($ref) {
          $js = <<<'JS'
          CRM.$(function($) {
            var row = $('<div class="crm-section editrow_bank_reference-section form-item" id="editrow-bank_reference">' +
              '<div class="label"><label>Unique Reference</label></div>' +
              '<div class="content"><span class="crm-frozen-field"></span></div>' +
              '<div class="clear"></div></div>');
            row.find('.crm-frozen-field').text(%s);
            $('#editrow-custom_25').after(row);
          });
          JS;
          Civi::resources()->addScript(sprintf($js, json_encode($ref)));
        }
      }

      CRM_Core_Resources::singleton()->addScript("
        CRM.$(function($) {
          // Remove any existing back buttons first
          $('.civicrm-back-button').remove();

          var backButton = '<div class=\"civicrm-back-button\" style=\"margin: 10px 0; text-align: left; padding: 15px 0;\">' +
                          '<a href=\"{$backUrl}\" class=\"btn btn-secondary\" style=\"display: inline-block; color: white; padding: 10px 20px; text-decoration: none;\">' +
                          '<i class=\"crm-i fa-arrow-left\" style=\"margin-right: 8px;\"></i> {$page}' +
                          '</a></div>';

          // Try multiple insertion points for different CiviCRM versions/themes
          var inserted = false;

          // For thank you page
          if ($('.crm-contribution-thankyou-form-block').length) {
            $('.crm-contribution-thankyou-form-block').append(backButton);
            inserted = true;
          }
          // For confirmation page
          else if ($('.crm-contribution-confirm-form-block').length) {
            $('.crm-contribution-confirm-form-block').append(backButton);
            inserted = true;
          }
          // Generic fallbacks
          else if ($('.crm-container .crm-form-block').length) {
            $('.crm-container .crm-form-block').first().append(backButton);
            inserted = true;
          }
          else if ($('#crm-container').length) {
            $('#crm-container').append(backButton);
            inserted = true;
          }

          // Last resort
          if (!inserted) {
            $('body').append(backButton);
          }

          // Clean up session after thank you page
          if ('{$formName}' === 'CRM_Contribute_Form_Contribution_ThankYou') {
            // Make AJAX call to clean up session
            $.post('/civicrm/ajax/cleanup-groupid', {}, function() {
              // Session cleaned up
            });
          }

          // Target the section with the contribution details
          var section = $('.crm-section.amount_display-section');

          if (section.length) {
            // Remove the 'no-label' class
            section.removeClass('no-label');

            // Wrap 'Amount:' and 'Date:' in <label> tags
            var content = section.find('.content');
            content.html(function(_, html) {
              return html
                .replace(/Amount:/, '<label>Amount:</label>')
                .replace(/Date:/, '<label>Date:</label>');
            });
          }
          {$investment}
        });
      ");



      // Clean up session on thank you page
      if ($formName == 'CRM_Contribute_Form_Contribution_ThankYou') {
        $session->set('contribution_groupid', null);
        unset($_SESSION['civicrm_groupid']);
      }
    }
  }

  if ($formName === 'CRM_Contribute_Form_Contribution_Main') {

    // Get the contribution page ID
    $page_id = $form->getVar('_id');

    // Allow public access to page ID 2
    if ($page_id != 2 && $page_id != 11) {
      // Check if user is logged in to Drupal
      $user = \Drupal::currentUser();

      if ($user->isAnonymous()) {
        // Get current URL for redirect after login
        $current_url = \Drupal::request()->getRequestUri();

        // Add message
        \Drupal::messenger()->addWarning(t('You must be logged in to access this contribution form.'));

        // Redirect to login
        $login_url = \Drupal\Core\Url::fromRoute('user.login', [], [
          'query' => ['destination' => $current_url]
        ])->toString();

        CRM_Utils_System::redirect($login_url);
      }
    }

    $groupid = CRM_Utils_Request::retrieve('groupid', 'Positive');
    if ($groupid) {
      // Store in CiviCRM session
      $session = CRM_Core_Session::singleton();
      $session->set('contribution_groupid', $groupid);

      // Also store in PHP session as backup
      if (session_status() == PHP_SESSION_NONE) {
        session_start();
      }
      $_SESSION['civicrm_groupid'] = $groupid;

      $backUrl = "/member/group/{$groupid}";
      $page = "Return to Group Page";
      if ($form->_id == 8 || $form->_id == 4) {
        $backUrl = "/";
        $page = "Return to Home Page";
      }

      // Need to use a button variable as this button needs to be attached to a different element for the form ID = 4
      // (Individual membership contributions) as this form doesn't have a footer
      if($form->_id === 4 || $form->_id === 9){
        $button = "$('#crm-submit-buttons').after(backButton);";
      } else {
        $button = "$('#footer_text').after(backButton);";
      }

      // Form 11 is single contributions by external members, and so they don't need a back button
      if($form->_id != 11) {
        CRM_Core_Resources::singleton()->addScript("
        CRM.$(function($) {
          // Add back button to the confirmation page
          var backButton = '<div class=\"crm-section back-button-section\" style=\"margin: 20px 0;\">' +
                          '<a href=\"{$backUrl}\" class=\"btn btn-secondary\">' +
                          '<i class=\"crm-i fa-arrow-left\"></i> {$page}' +
                          '</a></div>';
           {$button}
        });
      ");
      }
    }

    // One off group contributions
    if ($form->_id === 1) {
      if ($form->getAction() == CRM_Core_Action::ADD) {
        if (isset($_GET['groupid']) && $_GET['me']) {
          $ref = $_GET['me'] . '-' . $_GET['groupid'];
          $groupid = $_GET['groupid'];
          $defaults['custom_25'] = $groupid;
          $defaults['custom_61'] = $ref;
          //Civi::log()->debug('Contents of $defaults: ' . print_r($form->_fields, TRUE));
        }

        $defaults['custom_66'] = 1;
        $form->setDefaults($defaults);

        if ($form->elementExists('custom_25')) {
          $element = $form->getElement('custom_25');
          $email = $form->getElement('email-5');

          // Make it read-only
          $element->freeze();
          $email->freeze();

          // Inject JavaScript to strip the link
          CRM_Core_Resources::singleton()->addScript("
              (function($) {
                $(document).ready(function() {
                  // Only target the display element of custom_25
                  var el = $('.crm-frozen-field a');

                  el.each(function() {
                    var text = $(this).text();
                    $(this).replaceWith(text); // replace link with plain text
                  });
                });
              })(CRM.$);
            ");
        }
      }
    }

    // Group money request
    elseif ($form->_id === 3) {
      if ($form->getAction() == CRM_Core_Action::ADD) {
        if (isset($_GET['groupid']) && $_GET['me']) {
          $ref = $_GET['me'] . '-' . $_GET['groupid'] . 'G';
          $defaults['custom_25'] = $_GET['groupid'];
          $defaults['custom_61'] = $ref;
          //$defaults['custom_62'] = 'Gift';
          $form->setDefaults($defaults);
        }

        // Hide "Non-member payment" from the Request type dropdown
        // This option is only needed when requesting an external payment
        // And should not be visible when requesting money from the group
        $fieldName = 'custom_83';           // replace 12 with the Request type field ID
        $hideValue = 'Non-member payment';  // the option's VALUE, not its label

        if ($form->elementExists($fieldName)) {
          $element = $form->getElement($fieldName);
          foreach ($element->_options as $key => $option) {
            if ((string) ($option['attr']['value'] ?? '') === $hideValue) {
              unset($element->_options[$key]);
            }
          }
          $element->_options = array_values($element->_options);
        }

        if ($form->elementExists('custom_25')) {
          $element = $form->getElement('custom_25');
          $email = $form->getElement('email-5');
          $refField = $form->getElement('custom_61');

          // Make it read-only
          $element->freeze();
          $email->freeze();
          $refField->freeze();

          // Inject JavaScript to strip the link
          CRM_Core_Resources::singleton()->addScript("
            (function($) {
              $(document).ready(function() {
                // Only target the display element of custom_25
                var el = $('.crm-frozen-field a');
                //alert('hi');
                el.each(function() {
                  var text = $(this).text();
                  $(this).replaceWith(text); // replace link with plain text
                });

              });
            })(CRM.$);
        ");
        }

        // adding group reward information popup box
        if ($form->elementExists('custom_83')) {
          //$typeHelp = $form->_fields["custom_83"]["help_post"];
          CRM_Core_Resources::singleton()->addScript("
          (function($) {
            $(document).ready(function() {
              // Add the help icon
              var helpText = '<sup data-bs-toggle=\"popover\" data-bs-trigger=\"focus\" tabindex=\"0\" class=\"question-mark\" data-bs-html=\"true\"' +
                'data-bs-content=\"Usually this will be Personal use, but sometimes if the money is being used for the group as a whole, eg to buy food for a food cooperative, it will be Group use. ' +
                 'If unsure, see the <a class=\'text-decoration-underline\' target=\'_blank\' href=\'https://kin.coop/faqs/personal-or-group-use\'>faq</a>.\"' +
                'data-bs-placement=\"top\" aria-label=\"Request Type\" title=\"Request Type\"> <em>' +
                '<i class=\"fs-3 fw-bold text-primary bg-white rounded-circle d-inline-block bi bi-question-circle-fill\"></i></em></sup>';

              $('#helprow-custom_83 .content').append(helpText);

              // Initialize Bootstrap popover
              var popoverTriggerEl = document.querySelector('[data-bs-toggle=\"popover\"]');
              if (popoverTriggerEl) {
                var popover = new bootstrap.Popover(popoverTriggerEl, {
                  trigger: 'focus',
                  placement: 'top',
                  html: false
                });
              }
            });
          })(CRM.$);
        ");
        }
      }
    }

    // One off membership fee (4)
    elseif ($form->_id === 4) {
      //Civi::log()->debug('Contents of $formName: ' . print_r($_GET, TRUE));
      if ($form->getAction() == CRM_Core_Action::ADD) {
        if (isset($_GET['groupid']) && $_GET['me']) {
          $cid = CRM_Core_Session::singleton()->getLoggedInContactID();
          $cid = $cid ? $cid : 'K';
          $ref = $cid . '-' . $_GET['groupid'];
          $defaults['custom_25'] = $_GET['groupid'];
          $defaults['custom_61'] = $ref;
          $form->setDefaults($defaults);

          // Set the open amount field to £1
          if ($form->elementExists('price_8')) {
            $element = $form->getElement('price_8');
            if (!$element->getValue()) {
              $element->setValue(1);
            }
          }

          if ($form->elementExists('custom_25')) {
            $element = $form->getElement('custom_25');
            $email = $form->getElement('email-5');

            // Make it read-only
            $element->freeze();
            $email->freeze();

            // Inject JavaScript to strip the link
            CRM_Core_Resources::singleton()->addScript("
            (function($) {
              $(document).ready(function() {
                // Only target the display element of custom_25
                var el = $('.crm-frozen-field a');

                el.each(function() {
                  var text = $(this).text();
                  $(this).replaceWith(text); // replace link with plain text
                });
              });
            })(CRM.$);
          ");
          }
          //if (isset($form['custom_25'])) {
          //  $form->addRule('custom_25', ts('This field is required.'), 'required');
          //}
          //Civi::log()->debug('Contents of $defaults: ' . print_r($form->_fields, TRUE));
        }
      }
    }

    // Recurring contributions to groups
    elseif ($form->_id === 7 || $form->_id === 8) {
      if ($form->getAction() != CRM_Core_Action::ADD) {
        return;
      }

      // Remove the pay later payment option, keep only BACS (ID = 2)
      if ($form->elementExists('payment_processor_id')) {
        $element = $form->getElement('payment_processor_id');
        if (!empty($element->_elements)) {
          foreach ($element->_elements as $index => $child) {
            $value = $child->getAttribute('value');
            if ((int) $value !== 2) {
              unset($element->_elements[$index]);
            }
          }
        }
      }

      if (!empty($form->_values['is_recur'])) {
        Civi::resources()->addStyleFile('civicrm', 'bower_components/font-awesome/css/all.min.css');
        Civi::resources()->addScript("
          CRM.\$(function(\$) {
            try {
              \$('.kincoop-date-wrap .crm-form-date').removeAttr('placeholder');

              var helpText = '<sup data-bs-toggle=\"popover\" data-bs-trigger=\"focus\" tabindex=\"0\" class=\"question-mark\" data-bs-html=\"true\"' +
                'data-bs-content=\"If you are setting up a standing order with your bank, the start date will depend on how long ' +
                'it takes them to set up the order. You can also change your regular payment on the homepage of Kin when you are logged in.\"' +
                'data-bs-placement=\"top\" aria-label=\"Request Type\"> <em>' +
                '<i class=\"fs-3 fw-bold text-primary bg-white rounded-circle d-inline-block bi bi-question-circle-fill\"></i></em></sup>';

              \$('.kincoop-date-wrap .crm-form-date-wrapper').append(helpText);

              // Initialize Bootstrap popover
              var popoverTriggerEl = document.querySelector('[data-bs-toggle=\"popover\"]');
              if (popoverTriggerEl) {
                var popover = new bootstrap.Popover(popoverTriggerEl, {
                  trigger: 'focus',
                  placement: 'top',
                  html: true
                });
              }
            } catch (e) {
              if (window.console) { console.warn('kincoop init:', e); }
            }
          });
        ");

        Civi::resources()->addStyle('
          /* icon on the wrapper, not the input */
          form ~ .kincoop_start_date-section {
            display: none;
          }
          .kincoop_start_date-section {
            margin: 1rem 0;
          }
          .kincoop-date-wrap {
            position: relative;
          }
          .kincoop-date-wrap::before {
            font-family: "Font Awesome 6 Free";
            font-weight: 900;
            content: "\f073";
            position: absolute;
            right: 52px;
            top: 50%;
            transform: translateY(-50%);
            color: #555;
            pointer-events: none;
          }
          /* make room for the icon and force normal font on the field */
          .kincoop-date-wrap .crm-form-date {
            padding-left: 26px;
            font-family: inherit !important;   /* undo the FA family on the input */
          }
          /* Hide description for default starting date */
          .is_recur-section {
            > div.label {
              display: none;
            }
            .content {
              .description {
                display: none;
              }
              label {
                display: inline;
              }
            }
          }
        ');

        $form->add('datepicker', 'kincoop_start_date', ts('Start Date'), [], FALSE, [
          'time' => FALSE,
          'minDate' => date('Y-m-d'),
        ]);

        // Render it into the page. Use a region so you don't need a full tpl override.
        CRM_Core_Region::instance('page-body')->add([
          'template' => 'CRM/Contribute/Form/Contribution/StartDate.tpl',
        ]);

        Civi::resources()->addScript('
          CRM.$(function($) {
            // move the whole section to just before the amount/recurring area
            var $field = $(".kincoop_start_date-section");
            // pick a stable anchor already on the page:
            var $anchor = $(".is_recur-section").first();
            if ($field.length && $anchor.length) {
              $field.insertAfter($anchor);
            }
          });
        ');
      }

      $defaults = [];

      if (!empty($_GET['groupid']) && !empty($_GET['me'])) {
        $ref = $_GET['me'] . '-' . $_GET['groupid'] . 'R';
        $defaults['custom_25'] = $_GET['groupid'];
        $defaults['custom_61'] = $ref;
        $defaults['frequency_unit'] = "month";
        $defaults['kincoop_start_date'] = date('Y-m-d');
      }

      $defaults['custom_66'] = 1;
      $form->setDefaults($defaults);

      $element = $form->getElement('custom_25');
      $email = $form->getElement('email-5');

      // Make read-only
      $element->freeze();
      $email->freeze();

      $form->addRule('custom_25', ts('This field is required.'), 'required');

      if ($form->_id === 7) {
        // Remove link from frozen field
        CRM_Core_Resources::singleton()->addScript("
          (function($) {
            $(document).ready(function() {
              $('.crm-frozen-field a').each(function() {
                var text = $(this).text();
                $(this).replaceWith(text);
              });
            });
          })(CRM.$);
        ");
      }
    }
    elseif ($form->_id === 9) {
      if ($form->getAction() == CRM_Core_Action::ADD) {
        if (isset($_GET['groupid']) && $_GET['me']) {
          $ref = $_GET['me'] . '-' . $_GET['groupid'] . 'S';
          $groupid = $_GET['groupid'];
          $defaults['custom_25'] = $groupid;
          $defaults['custom_61'] = $ref;
          //Civi::log()->debug('Contents of $defaults: ' . print_r($form->_fields, TRUE));
        }

        $defaults['custom_66'] = 1;
        $form->setDefaults($defaults);

        if ($form->elementExists('custom_25')) {
          $element = $form->getElement('custom_25');
          $email = $form->getElement('email-5');
          $reference = $form->getElement('custom_61');

          // Make it read-only
          $element->freeze();
          $email->freeze();
          $reference->freeze();

          // Inject JavaScript to strip the link
          CRM_Core_Resources::singleton()->addScript("
              (function($) {
                $(document).ready(function() {
                  // Only target the display element of custom_25
                  var el = $('.crm-frozen-field a');

                  el.each(function() {
                    var text = $(this).text();
                    $(this).replaceWith(text); // replace link with plain text
                  });
                });
              })(CRM.$);
            ");
        }
      }
    } elseif ($form->_id === 11) {
      // External individual group payment
      if (!$form->isSubmitted()) {
        $user = \Drupal::currentUser();
        $message = NULL;
        if ($user->isAuthenticated()) {
          $message = t('This form is for non-members. As a member, please contribute from your group page.');
        }
        elseif (!CRM_Utils_Request::retrieve('groupid', 'Positive')) {
          $message = t('No group has been specified for this donation. Please try again.');
        }
        if ($message) {
          \Drupal::messenger()->addWarning($message);
          CRM_Utils_System::redirect(kincoop_back_url('/'));
        }
      }

      if ($form->getAction() == CRM_Core_Action::ADD) {
        if (isset($_GET['groupid'])) {
          //$ref = $_GET['groupid'] . 'E';
          $groupid = $_GET['groupid'];
          $defaults['custom_25'] = $groupid;
          //$defaults['custom_61'] = $ref;
          //Civi::log()->debug('Contents of $defaults: ' . print_r($form->_fields, TRUE));
        }

        //$defaults['custom_66'] = 1;
        $form->setDefaults($defaults);

        if ($form->elementExists('custom_25')) {
          $element = $form->getElement('custom_25');
          //$email = $form->getElement('email-5');

          // Make it read-only
          $element->freeze();
          //$email->freeze();

          // Inject JavaScript to strip the link
          CRM_Core_Resources::singleton()->addScript("
              (function($) {
                $(document).ready(function() {
                  // Only target the display element of custom_25
                  var el = $('.crm-frozen-field a');

                  el.each(function() {
                    var text = $(this).text();
                    $(this).replaceWith(text); // replace link with plain text
                  });
                });
              })(CRM.$);
            ");
        }
      }
    }

  }
}
// Check group/household is filled in
function kincoop_civicrm_validateForm($formName, &$fields, &$files, &$form, &$errors)
{
  if ($formName === 'CRM_Contribute_Form_Contribution_Main') {
    if ($form->_id === 1 || $form->_id === 3 || $form->_id === 4) {
      //Civi::log()->debug('Contents of $defaults: ' . print_r($fields, TRUE));
      if (empty($fields['custom_25'])) {
        $errors['custom_25'] = ts('This field is required.');
      }
    } // on behalf of form
    elseif ($form->_id === 7 || $form->_id === 8) {
      if (!empty($fields['kincoop_start_date'])) {
        $start = new DateTime($fields['kincoop_start_date']);
        $today = new DateTime('today');
        if ($start < $today) {
          $errors['kincoop_start_date'] = ts('Start date cannot be in the past.');
        }
      }
      if ($form->_id === 8) {
        //check contact exists from email

        if (empty($fields['custom_25'])) {
          $errors['custom_25'] = ts('This field is required.');
        }

        if (!empty($fields['email-5'])) {
          $on_behalf_of = $fields['email-5'];

          // Check contact exists
          try {
            $contacts = \Civi\Api4\Contact::get(FALSE)
              ->addSelect('id')
              ->addWhere('email_primary.email', '=', $on_behalf_of)
              ->setLimit(1)
              ->execute();

            if (empty($contacts[0])) {
              $errors['email-5'] = ts('No member found with this email address. Please check and try again.');
            } else {
              $contact_id = $contacts[0]["id"];
            }
          } catch (CiviCRM_API4_Exception $e) {
            \Civi::log()->error("API error during email lookup: " . $e->getMessage());
          }

          //check that the member is in the group selected
          try {
            $relationships = \Civi\Api4\Relationship::get(FALSE)
              ->addSelect('*')
              ->addWhere('contact_id_a', '=', $contact_id)
              ->addWhere('contact_id_b', '=', $fields['custom_25'])
              ->setLimit(1)
              ->execute();

            if (empty($relationships[0])) {
              $errors['custom_25'] = ts('The email given does not match any members of this group. Please check and try again.');
            }
          } catch (CiviCRM_API4_Exception $e) {
            \Civi::log()->error("API error during email lookup: " . $e->getMessage());
          }
        }
      }
    }

  }
  return;
}

function kincoop_civicrm_tokens(&$tokens) {
  $tokens['contribution_contact'] = [
    'contribution_contact.first_name' => 'Contribution Contact First Name',
    'contribution_contact.display_name' => 'Contribution Contact Display Name',
  ];
}

function kincoop_civicrm_tokenValues(&$values, $contactIDs, $job, $tokens, $context) {

  if (empty($tokens['contribution_contact'])) {
    return;
  }

  // 🧠 THIS is the key: detect TokenProcessor context
  if (!($context instanceof \Civi\Token\TokenProcessor)) {
    return;
  }

  // 🚀 Get contribution entity data
  $contributions = $context->getEntityData('contribution');

  if (empty($contributions)) {
    return;
  }

  // 🧠 Collect contact IDs from contributions
  $contactIds = [];

  foreach ($contributions as $contribution) {
    if (!empty($contribution['contact_id'])) {
      $contactIds[] = $contribution['contact_id'];
    }
  }

  if (empty($contactIds)) {
    return;
  }

  // 🚀 Load contacts via APIv4
  $contacts = Contact::get(FALSE)
    ->addSelect('id', 'first_name', 'display_name')
    ->addWhere('id', 'IN', array_unique($contactIds))
    ->execute()
    ->indexBy('id');

  // 🎯 Map back to token values
  foreach ($contributions as $index => $contribution) {

    $cid = $contribution['contact_id'] ?? NULL;

    if (!$cid || !isset($contacts[$cid])) {
      continue;
    }

    // ⚠️ Important: match contribution → contact row
    foreach ($contactIDs as $contactID) {

      $values[$contactID]['contribution_contact.first_name'] =
        $contacts[$cid]['first_name'] ?? '';

      $values[$contactID]['contribution_contact.display_name'] =
        $contacts[$cid]['display_name'] ?? '';
    }
  }
}

function kincoop_civicrm_alterContent(&$content, $context, $tplName, &$object) {
  // Remove unwanted text from recurring contribution forms thank you pages
  if ($context === 'form' && $tplName === 'CRM/Contribute/Form/Contribution/ThankYou.tpl' &&
    !empty($object->_values['id']) && ($object->_values['id'] == 8 || $object->_values['id'] == 7)) {
    // Remove the BACS processor message
    $content = preg_replace('/Your contribution has been submitted to.*?successfully\./s', '', $content);
    $content = str_replace('<div class="header-dark">Group </div>','',$content);
    $content = str_replace('<div class="header-dark">Contribution Reference </div>','',$content);
  }
}

/**
 * Previous page on this site, or the fallback if there isn't a safe one.
 */
function kincoop_back_url($fallback) {
  $request = \Drupal::request();
  $referer = $request->headers->get('referer', '');
  $parts = parse_url($referer);
  if (!empty($parts['host']) && $parts['host'] === $request->getHost()
    && strpos($parts['path'] ?? '', 'civicrm/contribute/transact') === FALSE) {
    return $referer;
  }
  return $fallback;
}
