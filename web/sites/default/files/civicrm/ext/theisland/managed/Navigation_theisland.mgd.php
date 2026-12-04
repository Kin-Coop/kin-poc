<?php

use CRM_Theisland_ExtensionUtil as E;

return [
  [
    'name' => 'admin_theisland',
    'entity' => 'Navigation',
    'cleanup' => 'unused',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'label' => E::ts('The Island'),
        'name' => 'admin_theisland',
        'url' => 'civicrm/admin/setting/theisland',
        'permission' => [
          'administer CiviCRM system',
        ],
        'permission_operator' => 'OR',
        'parent_id.name' => 'Customize Data and Screens',
        'has_separator' => 0,
      ],
    ],
  ],
];
