(function(angular, $) {

  angular.module('crmMosaico').controller('CrmMosaicoCreateFromBaseTemplate', function($scope, crmStatus, dialogService, crmMosaicoTemplates) {
    var ts = $scope.ts = CRM.ts('mosaico');
    var ctrl = $scope.$ctrl = this;

    this.model = {};

    crmMosaicoTemplates.whenLoaded().then(function() {
      ctrl.bases = crmMosaicoTemplates.getBases().sort((a, b) => (a.type > b.type) - (a.type < b.type));
      ctrl.model.base = ctrl.bases[0].baseDetails.name;
    });

    this.create = function() {
      crmStatus({},
        crmMosaicoTemplates.create(ctrl.model)
      )
      .then(function(tpl) {
        crmMosaicoTemplates.edit(tpl);
        dialogService.close('crmMosaicoCreatePopup');
      });
    };
  });

})(angular, CRM.$);
