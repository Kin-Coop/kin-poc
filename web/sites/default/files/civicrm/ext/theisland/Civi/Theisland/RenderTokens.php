<?php

namespace Civi\Theisland;

class RenderTokens {

  /**
   * Render the contact header tokens
   */
  public static function render(int $contactId) {
    $header_extras = \Civi::settings()->get('theisland_contact_header_extras');
    if (!$header_extras) {
      return;
    }

    $tokenProcessor = new \Civi\Token\TokenProcessor(\Civi::dispatcher(), [
      'controller' => __CLASS__,
      'smarty' => FALSE,
      'schema' => ['contactId'],
    ]);

    $tokenProcessor->addMessage('my_message', $header_extras, 'text/html');
    $tokenProcessor->addRow(['contactId' => $contactId]);
    $tokenProcessor->evaluate();

    // There is only one row
    foreach ($tokenProcessor->getRows() as $row) {
      $text = $row->render('my_message');
    }

    if ($text) {
      \CRM_Core_Region::instance('contact-page-contactname')->add([
        'markup' => '<div class="crm-theisland-header-extra">' . htmlspecialchars($text) . '</div>',
      ]);
    }
  }

}
