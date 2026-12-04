<?php

use CRM_Theisland_ExtensionUtil as E;

$settings = [];

$settings['theisland_contact_header_extras'] = [
  'name' => 'theisland_contact_header_extras',
  'type' => 'Text',
  'default' => '',
  'html_type' => 'textarea',
  'add' => 1.0,
  'title' => E::ts('Contact Header Extras'),
  'is_domain' => 1,
  'is_contact' => 0,
  'description' => E::ts('When viewing a contact record, display key contact information under the contact display name.') . ' ' . E::ts('Example: {contact.address_primary.city}{, }{contact.address_primary.state_province_id:abbr}') . ' ' . E::ts('It can be any valid contact token. It is also possible to generate custom tokens using the SearchKit Tokens extension (this may impact performance).'),
  'settings_pages' => ['theisland' => ['weight' => 10]],
];

if (CIVICRM_UF == 'WordPress') {
  $settings['theisland_hide_wp_menubar'] = [
    'name' => 'theisland_hide_wp_menubar',
    'type' => 'Boolean',
    'default' => TRUE,
    'html_type' => 'checkbox',
    'add' => 1.0,
    'title' => E::ts('Hide the WordPress menubar when in CiviCRM'),
    'is_domain' => 1,
    'is_contact' => 0,
    'description' => E::ts('When logged-in as an editor or administrator, the WordPress menubar can be a bit of a distraction. It can still be displayed again by clicking on the CiviCRM logo in the top menu, then clicking on "Hide the menu".'),
    'settings_pages' => ['theisland' => ['weight' => 90]],
  ];
}

return $settings;
