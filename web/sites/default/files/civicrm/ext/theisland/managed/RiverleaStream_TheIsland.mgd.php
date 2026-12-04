<?php

use CRM_Theisland_ExtensionUtil as E;

return [
  [
    'name' => 'RiverleaStream_TheIsland',
    'entity' => 'RiverleaStream',
    'update' => 'always',
    'cleanup' => 'always',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'theisland_stream',
        'description' => E::ts('TheIsland for River'),
        'label' => E::ts('TheIsland + River'),
        'extension' => E::SHORT_NAME,
        'file_prefix' => 'stream/',
        'css_file' => 'river-light.css',
        'css_file_dark' => 'river-dark.css',
      ],
      'match' => ['name'],
    ],
  ],
];
