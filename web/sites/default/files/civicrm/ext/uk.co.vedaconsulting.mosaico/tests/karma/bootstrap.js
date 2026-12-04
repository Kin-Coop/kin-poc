/* globals angular */
// Stand-ins for the globals CiviCRM defines on a real page. The files under
// test close over CRM.$ when they load, so this must load first.
window.CRM = window.CRM || {};
CRM.$ = window.jQuery;
CRM.url = function() {
  return 'about:blank';
};
CRM.crmMosaico = {};

angular.module('crmMosaico', []);
