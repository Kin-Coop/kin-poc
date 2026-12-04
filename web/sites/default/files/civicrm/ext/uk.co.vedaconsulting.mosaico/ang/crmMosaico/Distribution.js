(function(angular, $) {
  // Example usage: <crm-mosaico-subject-list crm-mailing="myMailing" />
  angular.module('crmMosaico').directive('crmMosaicoDistribution', function(crmUiHelp) {
    return {
      scope: {
        crmMailing: '@'
      },
      templateUrl: '~/crmMosaico/Distribution.html',
      link: function (scope, elm, attr) {
        scope.$parent.$watch(attr.crmMailing, (newValue) => {
          scope.mailing = newValue;
          if (!scope.mailing) {
            return;
          }
          if (!scope.mailing.template_options || typeof scope.mailing.template_options !== 'object' || Array.isArray(scope.mailing.template_options)) {
            scope.mailing.template_options = {nonce: 1};
          }
          if (!scope.mailing.template_options.variantsPct) {
            scope.mailing.template_options.variantsPct = CRM.crmMosaico.variantsPct;
          }
        });
        scope.ts = CRM.ts(null);
        scope.hs = crmUiHelp({file: 'CRM/Mailing/MailingUI'});
      }
    };

  });
})(angular, CRM.$);
