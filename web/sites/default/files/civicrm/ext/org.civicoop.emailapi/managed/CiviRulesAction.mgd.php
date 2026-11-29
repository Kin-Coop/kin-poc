<?php

use CRM_Emailapi_ExtensionUtil as E;

// The actions are an optional CiviRules integration; the entity only exists while CiviRules is installed.
if (CRM_Extension_System::singleton()->getManager()->getStatus('org.civicoop.civirules') !== CRM_Extension_Manager::STATUS_INSTALLED) {
  return [];
}

$actions = [
  'emailapi_send' => [E::ts('Send Email'), 'CRM_Emailapi_CivirulesAction_Send'],
  'emailapi_send_relationship' => [E::ts('Send Email to a related contact'), 'CRM_Emailapi_CivirulesAction_SendToRelatedContact'],
  'emailapi_send_rolesoncase' => [E::ts('Send Email to contacts on a case'), 'CRM_Emailapi_CivirulesAction_SendToRolesOnCase'],
  'emailapi_send_contactreference' => [E::ts('Send E-mail to a contact reference'), 'CRM_Emailapi_CivirulesAction_SendToContactReference'],
  'emailapi_send_customfieldvalue' => [E::ts('Send Email to a custom field value'), 'CRM_Emailapi_CivirulesAction_SendToCustomFieldValue'],
  'emailapi_send_casecontactsoncase' => [E::ts('Send Email to case contacts on a case'), 'CRM_Emailapi_CivirulesAction_SendToCaseContactsOnCase'],
];

$entities = [];
foreach ($actions as $name => [$label, $className]) {
  $entities[] = [
    'name' => 'CiviRulesAction_' . $name,
    'entity' => 'CiviRulesAction',
    // Not 'unused': core counts references outside its error handling, so reconciling throws once CiviRules is gone.
    'cleanup' => 'always',
    'update' => 'always',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => $name,
        'label' => $label,
        'class_name' => $className,
        'is_active' => TRUE,
      ],
      // Adopt the rows that earlier versions inserted directly.
      'match' => ['name'],
    ],
  ];
}
return $entities;
