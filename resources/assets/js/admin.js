import "./bootstrap";

import iView from "iview";
import zhLocale from "iview/src/locale/lang/zh-CN";
import enLocale from "iview/src/locale/lang/en-US";

import elementUI from "element-ui";
import "element-ui/lib/theme-chalk/index.css";

import "xe-utils";
import vxeTable from "vxe-table";
import "vxe-table/lib/index.css";

import vueForm from "vue-form";
import vCharts from "v-charts";
import vueResource from "vue-resource";
import vueInternalization from "vue-i18n";
import Locales from "./vue-i18n-locales.generated.js";

window.bootbox = require("bootbox/bootbox.min.js");

Vue.component(
  "warehouse-entry-detail",
  require("./components/WarehouseEntryDetailModal.vue")
);
Vue.component("admin-login-form", require("./components/AdminLoginForm.vue"));
Vue.component("admin-role-form", require("./components/AdminRoleForm.vue"));
Vue.component(
  "warehouse-entry-box-item-put-away",
  require("./components/WarehouseBoxItemPutAway.vue")
);
Vue.component("outbound-order", require("./components/OutboundOrder.vue"));
Vue.component("scan-order-page", require("./components/ScanOrderPage.vue"));
Vue.component(
  "return-plan-scan-page",
  require("./components/ReturnPlanScanPage.vue")
);
Vue.component(
  "return-plan-items-check",
  require("./components/ReturnPlanItemsCheck.vue")
);
Vue.component(
  "user-statement-form",
  require("./components/UserStatementForm.vue")
);
Vue.component(
  "order-item-put-away",
  require("./components/orders/ItemsPutAway.vue")
);
Vue.component(
  "inventory-check-page",
  require("./components/inventory-checks/InventoryCheckPage.vue")
);
Vue.component("sub-box", require("./components/bulk/SubBox.vue"));
Vue.component(
  "warehouse-entry-scan-page",
  require("./components/WarehouseEntryScanPage.vue")
);
Vue.component(
  "order-claim-page",
  require("./components/return-orders/OrderClaimPage.vue")
);
Vue.component(
  "user-statement-table",
  require("./components/UserStatementTable.vue")
);
Vue.component(
  "sales-performance-page",
  require("./components/statistics/SalesPerformancePage.vue")
);
Vue.component(
  "profit-statement-page",
  require("./components/statistics/ProfitStatementPage.vue")
);

Vue.component('import-task-creator', require("./components/ImportTaskCreator.vue"));

Vue.use(iView);
Vue.use(elementUI);
Vue.use(vxeTable);
Vue.use(vueForm);
Vue.use(vCharts);
Vue.use(vueResource);
Vue.use(vueInternalization);
Vue.config.fallbackLang = "zh_CN";

Vue.directive("drag", {
  // 当被绑定的元素插入到 DOM 中时……
  inserted: function(el) {
    el.onmousedown = function(e) {
      var disx = e.clientX - el.offsetLeft;
      var disy = e.clientY - el.offsetTop;
      document.onmousemove = function(e) {
        el.style.left = e.clientX - disx + "px";
        el.style.top = e.clientY - disy + "px";
      };
      document.onmouseup = function() {
        document.onmousemove = document.onmouseup = null;
      };
    };
  }
});

window.Locales = {
  en: _.merge(Locales.en, enLocale),
  zh_CN: _.merge(Locales.zh_CN, zhLocale)
};

window.updateQueryStringParameter = function(uri, key, value) {
  var re = new RegExp("([?&])" + key + "=.*?(&|$)", "i");
  var separator = uri.indexOf("?") !== -1 ? "&" : "?";
  if (uri.match(re)) {
    return uri.replace(re, "$1" + key + "=" + value + "$2");
  } else {
    return uri + separator + key + "=" + value;
  }
};
