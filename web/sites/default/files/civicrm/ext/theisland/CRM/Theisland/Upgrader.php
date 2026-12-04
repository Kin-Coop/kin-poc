<?php

use CRM_Theisland_ExtensionUtil as E;

/**
 * Collection of upgrade steps.
 */
class CRM_Theisland_Upgrader extends CRM_Extension_Upgrader_Base {

  /**
   * Called on extension install.
   */
  public function install() {
    $this->setTheIslandAsBackendTheme();
  }

  /**
   * Sets theisland as the backend theme only
   */
  public function setTheIslandAsBackendTheme() {
    Civi::settings()->set('theme_backend', 'theisland_stream');
    // TheIsland looks better with a white menu
    // Admins can change the setting later (this was previously hardcoded in the CSS)
    Civi::settings()->set('menubar_color', '#ffffff');
  }

  /**
   * On WordPress, keep the previous default behaviour of hiding the menubar.
   *
   * @return TRUE on success
   * @throws Exception
   */
  public function upgrade_1001() {
    if (CIVICRM_UF == 'WordPress') {
      Civi::settings()->set('theisland_hide_wp_menubar', TRUE);
    }
    return TRUE;
  }

  /**
   * Keep the default behaviour prior to MR!14 which removed island-specific CSS
   * on the CiviCRM menu colour.
   *
   * @return TRUE on success
   * @throws Exception
   */
  public function upgrade_1002() {
    Civi::settings()->set('menubar_color', '#ffffff');
    return TRUE;
  }

  /**
   * Enable River
   *
   * @return TRUE on success
   * @throws Exception
   */
  public function upgrade_1003() {
    civicrm_api3('Extension', 'enable', [
      'keys' => "riverlea",
    ]);
    return TRUE;
  }

  /**
   * Change the backend theme to River+Island
   *
   * @return TRUE on success
   * @throws Exception
   */
  public function upgrade_1004() {
    if (Civi::settings()->get('theme_backend') == 'theisland') {
      Civi::settings()->set('theme_backend', 'theisland_stream');
    }
    return TRUE;
  }

  /**
   * Flush the cache - helps fix issues when River is not detected
   *
   * @return TRUE on success
   * @throws Exception
   */
  public function upgrade_1005() {
    Civi::rebuild(['system' => TRUE])->execute();
    return TRUE;
  }

}
