<?php

namespace Drupal\kin_civi\Form;

use Civi\Api4\Activity;
use Civi\Api4\Contact;
use Civi\Api4\CustomField;
use Civi\Api4\Relationship;
use Drupal\Component\Utility\Html;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Symfony\Component\HttpFoundation\Request;

/**
 * Lets a group admin approve or reject a request to join or leave a group.
 *
 * URL: /members/admin/relapprove?cid=MEMBER_ID&cid2=GROUP_ID
 *
 * Only a contact with an active "Household Admin of" relationship to the
 * group (household) can open the form. Everything is read-only except the
 * status, which can only be changed while the request is pending.
 */
class GroupApplicationForm extends FormBase {

  // IDs from Kin's CiviCRM set-up.
  const MEMBER_RELATIONSHIP_TYPE = 8;   // Household Member of
  const ADMIN_RELATIONSHIP_TYPE = 11;   // Household Admin of
  const STATUS_FIELD_ID = 40;           // Relationship status (custom_40)
  const REASON_FIELD_ID = 41;           // Why do you want to join? (custom_41)
  const ACTIVITY_TYPE_ID = 64;          // Member Application Status Updated

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'kin_civi_group_application_form';
  }

  /**
   * Route access: only an active admin of the group in the URL.
   */
  public function access(AccountInterface $account, Request $request) {
    $allowed = FALSE;
    $memberId = (int) $request->query->get('cid');
    $groupId = (int) $request->query->get('cid2');
    if ($account->isAuthenticated() && $memberId > 0 && $groupId > 0) {
      \Drupal::service('civicrm')->initialize();
      $adminId = (int) \CRM_Core_BAO_UFMatch::getContactId($account->id());
      $allowed = $adminId && $this->isGroupAdmin($adminId, $groupId);
    }
    return AccessResult::allowedIf($allowed)->setCacheMaxAge(0);
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    \Drupal::service('civicrm')->initialize();
    $memberId = (int) $this->getRequest()->query->get('cid');
    $groupId = (int) $this->getRequest()->query->get('cid2');

    $statusField = $this->customFieldName(self::STATUS_FIELD_ID);
    $reasonField = $this->customFieldName(self::REASON_FIELD_ID);

    // The member's most recent "Household Member of" relationship to the group.
    $relationship = Relationship::get(FALSE)
      ->addSelect('id', $statusField, $reasonField)
      ->addWhere('contact_id_a', '=', $memberId)
      ->addWhere('contact_id_b', '=', $groupId)
      ->addWhere('relationship_type_id', '=', self::MEMBER_RELATIONSHIP_TYPE)
      ->addOrderBy('id', 'DESC')
      ->setLimit(1)
      ->execute()
      ->first();

    if (!$relationship) {
      $form['message'] = [
        '#markup' => '<p>' . $this->t('There is no request from this member for this group.') . '</p>',
      ];
      return $form;
    }

    $contacts = Contact::get(FALSE)
      ->addSelect('display_name', 'first_name', 'email_primary.email')
      ->addWhere('id', 'IN', [$memberId, $groupId])
      ->execute()
      ->indexBy('id');
    $member = $contacts[$memberId] ?? [];
    $group = $contacts[$groupId] ?? [];

    // Joining or leaving? Decided by the current status, then only the
    // matching options are offered (Application ... or Withdrawal ...).
    $allOptions = $this->statusOptions($statusField);
    $current = (string) ($relationship[$statusField] ?? '');
    $currentLabel = (string) ($allOptions[$current] ?? '');
    $leaving = str_starts_with(strtolower($currentLabel), 'withdrawal');
    $prefix = $leaving ? 'withdrawal' : 'application';
    $options = array_filter($allOptions, fn($label) => str_starts_with(strtolower((string) $label), $prefix));
    $pending = str_contains(strtolower($currentLabel), 'pending');

    $form['#title'] = $leaving ? $this->t('Request to leave group') : $this->t('Request to join group');

    $form['group'] = [
      '#type' => 'item',
      '#title' => $this->t('Group'),
      '#markup' => $this->displayValue($group['display_name'] ?? ''),
    ];
    $form['member'] = [
      '#type' => 'item',
      '#title' => $this->t('Member'),
      '#markup' => $this->displayValue($member['display_name'] ?? ''),
    ];
    $form['reason'] = [
      '#type' => 'item',
      '#title' => $this->t('Why I want to join'),
      '#markup' => $this->displayValue((string) ($relationship[$reasonField] ?? ''), TRUE),
    ];

    if ($pending) {
      $form['status'] = [
        '#type' => 'radios',
        '#title' => $this->t('Status'),
        '#options' => $options,
        '#default_value' => $current,
        '#required' => TRUE,
        '#attributes' => array('class' => array('radios--wrapper')),
      ];
      $form['actions'] = [
        '#type' => 'actions',
        'submit' => [
          '#type' => 'submit',
          '#value' => $this->t('Update status'),
        ],
      ];
    }
    else {
      $form['status'] = [
        '#type' => 'item',
        '#title' => $this->t('Status'),
        '#markup' => $this->displayValue($currentLabel ?: (string) $this->t('Not set')),
        '#description' => $this->t('There is no pending request to update.'),
      ];
    }

    // Kept server-side, so none of it can be changed by the browser.
    $form_state->set('kin', [
      'relationship_id' => $relationship['id'],
      'status_field' => $statusField,
      'current' => $current,
      'options' => $options,
      'leaving' => $leaving,
      'member_id' => $memberId,
      'group_id' => $groupId,
      'member' => $member,
      'group' => $group,
    ]);

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    $kin = $form_state->get('kin');
    if ($form_state->getValue('status') === $kin['current']) {
      $form_state->setErrorByName('status', $this->t('Please choose a new status.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $kin = $form_state->get('kin');
    $newStatus = $form_state->getValue('status');
    $newLabel = (string) $kin['options'][$newStatus];

    // Access was checked on the route, so skip CiviCRM's own permission
    // checks (group admins don't have CiviCRM edit rights).
    Relationship::update(FALSE)
      ->addWhere('id', '=', $kin['relationship_id'])
      ->addValue($kin['status_field'], $newStatus)
      ->execute();

    $this->recordActivity($kin, $newLabel);
    $this->emailMember($kin, $newLabel);

    $this->messenger()->addStatus($this->t('The status for @name has been updated to @status.', [
      '@name' => $kin['member']['display_name'] ?? '',
      '@status' => $newLabel,
    ]));
    $form_state->setRedirectUrl(Url::fromUserInput('/member/group/' . $kin['group_id']));
  }

  /**
   * Wrap a read-only value in a span for styling, escaping it first.
   *
   * Set $multiline to keep the line breaks in longer text.
   */
  protected function displayValue(string $text, bool $multiline = FALSE): string {
    $escaped = Html::escape($text);
    return '<span class="kin-display-value">' . ($multiline ? nl2br($escaped) : $escaped) . '</span>';
  }

  /**
   * Is this contact an active admin of the group?
   */
  protected function isGroupAdmin(int $contactId, int $groupId): bool {
    return (bool) Relationship::get(FALSE)
      ->selectRowCount()
      ->addWhere('contact_id_a', '=', $contactId)
      ->addWhere('contact_id_b', '=', $groupId)
      ->addWhere('relationship_type_id', '=', self::ADMIN_RELATIONSHIP_TYPE)
      ->addWhere('is_active', '=', TRUE)
      ->execute()
      ->count();
  }

  /**
   * APIv4 name of a custom field, e.g. "Group_Application.Status".
   */
  protected function customFieldName(int $fieldId): string {
    $field = CustomField::get(FALSE)
      ->addSelect('name', 'custom_group_id.name')
      ->addWhere('id', '=', $fieldId)
      ->execute()
      ->single();
    return $field['custom_group_id.name'] . '.' . $field['name'];
  }

  /**
   * The status field's options from CiviCRM, as value => label.
   */
  protected function statusOptions(string $statusField): array {
    $field = Relationship::getFields(FALSE)
      ->setLoadOptions(TRUE)
      ->addWhere('name', '=', $statusField)
      ->execute()
      ->first();
    return $field['options'] ?? [];
  }

  /**
   * Record the change as an activity, as the webform did.
   */
  protected function recordActivity(array $kin, string $newLabel): void {
    $adminId = (int) \CRM_Core_BAO_UFMatch::getContactId($this->currentUser()->id());
    Activity::create(FALSE)
      ->addValue('activity_type_id', self::ACTIVITY_TYPE_ID)
      ->addValue('subject', 'Member Application Status Updated')
      ->addValue('details', $newLabel)
      ->addValue('status_id:name', 'Completed')
      ->addValue('source_contact_id', $adminId)
      ->addValue('target_contact_id', [$kin['member_id'], $kin['group_id']])
      ->execute();
  }

  /**
   * Tell the member their request has been updated, as the webform did.
   */
  protected function emailMember(array $kin, string $newLabel): void {
    $toEmail = $kin['member']['email_primary.email'] ?? '';
    if (!$toEmail) {
      return;
    }
    [, $fromEmail] = \CRM_Core_BAO_Domain::getNameAndEmail(TRUE);
    $groupName = Html::escape($kin['group']['display_name'] ?? '');
    if(strrpos($newLabel, 'Approved') !== false) {
      $status = 'approved';
    } else {
      $status = 'declined';
    }
    $intro = $kin['leaving']
      ? "Your request to leave the group $groupName has been $status."
      : "Your application to join the group $groupName has been $status.";

    $last = '';
    
    if(!$kin['leaving'] && $status === 'approved') {
      $last = '<a href="/user/login">Log in</a> now to visit your new group page.';
    }


    /*
      \CRM_Utils_Mail::send([
        'from' => '"Kin Cooperative" <' . $fromEmail . '>',
        'toName' => $kin['member']['display_name'] ?? '',
        'toEmail' => $toEmail,
        'subject' => $kin['leaving'] ? 'Kin Group Withdrawal' : 'Kin Group Application',
        'html' => '<p>Hi ' . Html::escape($kin['member']['first_name'] ?? '') . ',</p>'
          . '<p>' . $intro . '<br><br><strong>' . Html::escape($newLabel) . '</strong></p>'
          . '<p><a href="https://kin.coop">Log in now</a> to visit your group page.</p>'
          . '<p>The Kin Cooperative Team</p>',
      ]);
    */

    $member_id = $kin['member']['id'];

    try {
      $params = [
        'id' => 172, // Message Template ID
        'contact_id' => $member_id, // Recipient’s contact ID
        'from' => '"Kin Cooperative" <members@kin.coop>',
        // Optional: specify email override if you want to force a specific address
        'to_email' => $toEmail,
        'tplParams' => [
          'group' => $groupName,
          'status' => $status,
          'type' => $kin['leaving'] ? 'leave' : 'join',
          'last' => $last,
        ],
      ];

      civicrm_api3('MessageTemplate', 'send', $params);
      \Civi::log()->info('kin_civi: Sent group ' . $status . ' email to ' . $toEmail . ' (id: ' . $member_id . ')');

    } catch (Exception $e) {
      \Civi::log()->error('Failed to send to contact ' . $member_id . ': ' . $e->getMessage());
    }
  }

}
