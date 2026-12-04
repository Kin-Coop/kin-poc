<?php
/**
 * Copyright (C) 2021  Jaap Jansma (jaap.jansma@civicoop.org)
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

namespace Civi\ConfigItems\Entity\SimpleEntity;

class MembershipType extends Definition {

  /**
   * @var bool
   */
  protected $isMembershipComponentEnabled;

  /**
   * @param array $afterEntities
   * @param array $beforeEntities
   */
  public function __construct($afterEntities=[], $beforeEntities=[]) {
    parent::__construct('MembershipType', 'MembershipType', $afterEntities, $beforeEntities);
    $this->titleAttribute = 'name';
  }

  /**
   * @return bool
   */
  public function isAvailable() {
    if ($this->isMembershipComponentEnabled === null) {
      try {
        $enabledComponents = civicrm_api3('Setting', 'getvalue', [
          'return' => "enable_components",
          'name' => "enable_components",
        ]);
        $this->isMembershipComponentEnabled = in_array('CiviMember', $enabledComponents);
      } catch (\CRM_Core_Exception $ex) {
        $this->isMembershipComponentEnabled = false;
      }
    }
    return $this->isMembershipComponentEnabled;
  }

}
