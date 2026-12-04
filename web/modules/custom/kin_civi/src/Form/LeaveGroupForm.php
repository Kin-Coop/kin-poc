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
 * Lets a group member ask to leave their group.
 *
 * URL: /members/leave-group?cid2=GROUP_ID
 *
 * Only someone with an active "Household Member of" relationship to the
 * group can open it. On submit the relationship status becomes
 * "Withdrawal pending" and the reason is saved, ready for a group admin
 * to approve on the GroupApplicationForm.
 */
class LeaveGroupForm extends FormBase {

  // IDs from Kin's CiviCRM set-up.
  const MEMBER_RELATIONSHIP_TYPE = 8;   // Household Member of
  const STATUS_FIELD_ID = 40;           // Relationship status (custom_40)
  const LEAVING_REASON_FIELD_ID = 42;   // Why are you leaving? (custom_42)
  const ACTIVITY_TYPE_ID = 65;          // Request to leave group
  const NOTIFY_EMAIL = 'members@kin.coop';
  const ADMIN_RELATIONSHIP_TYPE = 11;   // Household Admin of
  // The "sign in here" link in the email to group admins.
  const SIGN_IN_URL = 'https://kin.coop/user/login';

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'kin_civi_leave_group_form';
  }

  /**
   * Route access: only an active member of the group in the URL.
   */
  public function access(AccountInterface $account, Request $request) {
    $allowed = FALSE;
    $groupId = (int) $request->query->get('cid2');
    if ($account->isAuthenticated() && $groupId > 0) {
      \Drupal::service('civicrm')->initialize();
      $memberId = (int) \CRM_Core_BAO_UFMatch::getContactId($account->id());
      $allowed = $memberId && $this->getMembership($memberId, $groupId, ['id']);
    }
    return AccessResult::allowedIf((bool) $allowed)->setCacheMaxAge(0);
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    \Drupal::service('civicrm')->initialize();
    $groupId = (int) $this->getRequest()->query->get('cid2');
    $memberId = (int) \CRM_Core_BAO_UFMatch::getContactId($this->currentUser()->id());

    $statusField = $this->customFieldName(self::STATUS_FIELD_ID);
    $reasonField = $this->customFieldName(self::LEAVING_REASON_FIELD_ID);
    $relationship = $this->getMembership($memberId, $groupId, ['id', $statusField]);

    $contacts = Contact::get(FALSE)
      ->addSelect('display_name')
      ->addWhere('id', 'IN', [$memberId, $groupId])
      ->execute()
      ->indexBy('id');
    $groupName = $contacts[$groupId]['display_name'] ?? '';

    $form['#title'] = $this->t('Leave @group', ['@group' => $groupName]);

    // Already asked to leave? Don't let them ask again.
    $options = $this->statusOptions($statusField);
    $currentLabel = (string) ($options[$relationship[$statusField] ?? ''] ?? '');
    if (str_starts_with(strtolower($currentLabel), 'withdrawal')) {
      $form['message'] = [
        '#markup' => '<p>' . $this->t('You have already asked to leave this group. Its status is: @status.', ['@status' => $currentLabel]) . '</p>',
      ];
      return $form;
    }

    // The "Withdrawal pending" option, looked up by its label in CiviCRM.
    $pendingValue = NULL;
    foreach ($options as $value => $label) {
      $label = strtolower((string) $label);
      if (str_starts_with($label, 'withdrawal') && str_contains($label, 'pending')) {
        $pendingValue = $value;
      }
    }

    $form['is_everything_okay'] = [
      '#type' => 'details',
      '#title' => $this->t('Is everything okay?'),
      'text' => [
        '#markup' => '<h3>Is the feeling mutual?</h3>'
          . '<p>If everyone\'s happy for you to leave, the admins will approve your request and say goodbye!</p>'
          . '<p>If you have broken your group\'s rules or expectations, for example receiving more in gifts than you contributed, then your group admins might reject your request.</p>'
          . '<p>If you are leaving the group because of behaviour that you think goes against the policies and code of conduct of Kin Cooperative, please report it <a href="https://kin.coop/form/report-behaviour-issue">here</a>.</p>',
      ],
    ];
    $form['group'] = [
      '#type' => 'item',
      '#title' => $this->t('Group name'),
      '#markup' => $this->displayValue($groupName),
    ];
    $form['reason'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Why are you leaving?'),
      '#rows' => 4,
      '#required' => TRUE,
    ];
    $form['actions'] = [
      '#type' => 'actions',
      'submit' => [
        '#type' => 'submit',
        '#value' => $this->t('Leave group'),
      ],
    ];

    // Kept server-side, so none of it can be changed by the browser.
    $form_state->set('kin', [
      'relationship_id' => $relationship['id'],
      'status_field' => $statusField,
      'reason_field' => $reasonField,
      'pending_value' => $pendingValue,
      'member_id' => $memberId,
      'member_name' => $contacts[$memberId]['display_name'] ?? '',
      'group_id' => $groupId,
      'group_name' => $groupName,
    ]);

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    if ($form_state->get('kin')['pending_value'] === NULL) {
      $form_state->setErrorByName('reason', $this->t('Sorry, leaving requests are not set up properly. Please contact Kin.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $kin = $form_state->get('kin');
    $reason = trim($form_state->getValue('reason'));

    // Access was checked on the route, so skip CiviCRM's own permission
    // checks (members don't have CiviCRM edit rights).
    Relationship::update(FALSE)
      ->addWhere('id', '=', $kin['relationship_id'])
      ->addValue($kin['status_field'], $kin['pending_value'])
      ->addValue($kin['reason_field'], $reason)
      ->execute();

    $this->recordActivity($kin);
    $this->notifyKin($kin, $reason);
    $this->notifyAdmins($kin);

    $this->messenger()->addStatus($this->t('Your request to leave the group has been sent. We will let you know as soon as it has been processed.'));
    $form_state->setRedirectUrl(Url::fromUserInput('/member/group/' . $kin['group_id']));
  }

  /**
   * The member's active "Household Member of" relationship to the group.
   */
  protected function getMembership(int $memberId, int $groupId, array $select): ?array {
    return Relationship::get(FALSE)
      ->setSelect($select)
      ->addWhere('contact_id_a', '=', $memberId)
      ->addWhere('contact_id_b', '=', $groupId)
      ->addWhere('relationship_type_id', '=', self::MEMBER_RELATIONSHIP_TYPE)
      ->addWhere('is_active', '=', TRUE)
      ->addOrderBy('id', 'DESC')
      ->setLimit(1)
      ->execute()
      ->first();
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
   * Wrap a read-only value in a span for styling, escaping it first.
   */
  protected function displayValue(string $text): string {
    return '<span class="kin-display-value">' . Html::escape($text) . '</span>';
  }

  /**
   * Record the request as an activity, as the webform did.
   */
  protected function recordActivity(array $kin): void {
    $groupName = Html::escape($kin['group_name']);
    Activity::create(FALSE)
      ->addValue('activity_type_id', self::ACTIVITY_TYPE_ID)
      ->addValue('subject', 'Request to Leave Group ' . $kin['group_name'] . ' (ID: ' . $kin['group_id'] . ')')
      ->addValue('details', 'Request to Leave Group <a href="/civicrm/contact/view?reset=1&cid=' . $kin['group_id'] . '">' . $groupName . '</a>')
      ->addValue('status_id:name', 'Completed')
      ->addValue('priority_id:name', 'Normal')
      ->addValue('source_contact_id', $kin['member_id'])
      ->addValue('target_contact_id', [$kin['member_id']])
      ->execute();
  }

  /**
   * Email Kin's members inbox, as the webform did.
   */
  protected function notifyKin(array $kin, string $reason): void {
    [$fromName, $fromEmail] = \CRM_Core_BAO_Domain::getNameAndEmail(TRUE);
    if (!$fromEmail) {
      return;
    }
    $member = Html::escape($kin['member_name']);
    $group = Html::escape($kin['group_name']);

    // CiviCRM's send() needs a variable, not an array written inline.
    $params = [
      'from' => '"' . $fromName . '" <' . $fromEmail . '>',
      'toName' => 'Kin Members',
      'toEmail' => self::NOTIFY_EMAIL,
      'subject' => 'Request to Leave Group ' . $kin['group_name'],
      'html' => '<p>Submitted on ' . date('j F Y, H:i') . '</p>'
        . '<p><strong>' . $member . '</strong> has requested to leave <strong>' . $group . '</strong>.</p>'
        . '<p>Why are you leaving?<br>' . nl2br(Html::escape($reason)) . '</p>'
        . '<p>The group admin(s) have been informed.</p>',
    ];
    \CRM_Utils_Mail::send($params);
  }

  /**
   * Email each active admin of the group so they can approve the request.
   */
  protected function notifyAdmins(array $kin): void {
    [$fromName, $fromEmail] = \CRM_Core_BAO_Domain::getNameAndEmail(TRUE);
    $admins = Relationship::get(FALSE)
      ->addSelect('contact_id_a', 'contact_id_a.first_name', 'contact_id_a.display_name', 'contact_id_a.email_primary.email')
      ->addWhere('contact_id_b', '=', $kin['group_id'])
      ->addWhere('relationship_type_id', '=', self::ADMIN_RELATIONSHIP_TYPE)
      ->addWhere('is_active', '=', TRUE)
      ->execute();

    foreach ($admins as $admin) {
      $toEmail = $admin['contact_id_a.email_primary.email'] ?? '';
      if (!$toEmail) {
        continue;
      }
      $adminName = $admin['contact_id_a.first_name'] ?: $admin['contact_id_a.display_name'];
      $memberName = $kin['member_name'];

      $params = [
        'from' => '"' . $fromName . '" <' . $fromEmail . '>',
        'toName' => $admin['contact_id_a.display_name'],
        'toEmail' => $toEmail,
        'subject' => $adminName . ', ' . $memberName . ' wants to leave your group',
        'html' => '<p>Hi ' . Html::escape($adminName) . ',</p>'
          . '<p>' . Html::escape($memberName) . ' of your group has requested to leave. As admin, you need to approve or deny the request.</p>'
          . '<p>Please sign in <a href="' . Html::escape(self::SIGN_IN_URL) . '">here</a> and take action.</p>'
          . '<p>The Kin Cooperative Team</p>',
        'text' => "Hi $adminName,\n\n"
          . "$memberName of your group has requested to leave. As admin, you need to approve or deny the request.\n\n"
          . 'Please sign in here and take action: ' . self::SIGN_IN_URL . "\n\n"
          . 'The Kin Cooperative Team',
      ];

      // One failed email shouldn't stop the others or break the form.
      try {
        \CRM_Utils_Mail::send($params);
      }
      catch (\Exception $e) {
        \Civi::log()->error('kin_civi: failed to email group admin ' . $admin['contact_id_a'] . ': ' . $e->getMessage());
      }
    }
  }

}
