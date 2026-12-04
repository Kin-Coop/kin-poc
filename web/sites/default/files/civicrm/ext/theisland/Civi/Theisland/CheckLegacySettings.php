<?php

namespace Civi\Theisland;

use Civi\Core\Service\AutoSubscriber;
use CRM_Theisland_ExtensionUtil as E;

class CheckLegacySettings extends AutoSubscriber {

  /**
   * @inheritDoc
   */
  public static function getSubscribedEvents(): array {
    return [
      '&hook_civicrm_check' => 'doCheckLegacySettings',
    ];
  }

  /**
   * Implements hook_civicrm_check().
   *
   * @throws \CRM_Core_Exception
   */
  public function doCheckLegacySettings(&$messages): void {
    $types = [
      'frontend' => E::ts('TheIsland - Legacy backend theme'),
      'backend' => E::ts('TheIsland - Legacy frontend theme'),
    ];
    foreach ($types as $type => $message) {
      $key = 'theme_' . $type;
      if (\Civi::settings()->get($key) == 'theisland') {
        $message = new \CRM_Utils_Check_Message(
          'theisland_old_' . $key,
          E::ts('You are using the legacy version of TheIsland (%1). Please switch your theme to TheIsland + River (or another River-based theme) under Administer > Customize Data and Screens > Display Preferences.', [1 => $type]),
          $message,
          \Psr\Log\LogLevel::WARNING,
          'fa-flag'
        );
        $messages[] = $message;
      }
    }
  }

}

