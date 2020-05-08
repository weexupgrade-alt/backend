import "./bootstrap";

import iView from "iview";
import zhLocale from "iview/src/locale/lang/zh-CN";
import enLocale from "iview/src/locale/lang/en-US";

import elementUI from "element-ui";
import "element-ui/lib/theme-chalk/index.css";

import "xe-utils";
import vxeTable from "vxe-table";
import "vxe-table/lib/index.css";

import vueResource from "vue-resource";
import vueInternalization from "vue-i18n";
import Locales from "./vue-i18n-locales.generated.js";

window.bootbox = require("bootbox/bootbox.min.js");

Vue.component("red-star", require("./components/RedStar.vue"));
Vue.component(
  "return-plan-entry-form",
  require("./components/ReturnPlanEntryForm.vue")
);
Vue.component(
  "return-plan-entry-detail",
  require("./components/ReturnPlanEntryDetailModal.vue")
);
Vue.component(
  "warehouse-entry-form",
  require("./components/WarehouseEntryForm.vue")
);
Vue.component(
  "warehouse-entry-detail",
  require("./components/WarehouseEntryDetailModal.vue")
);
Vue.component(
  "outbound-order-form",
  require("./components/OutboundOrderForm.vue")
);
Vue.component(
  "return-order-form",
  require("./components/return-orders/ReturnOrderForm.vue")
);
Vue.component("batch-uploader", require("./components/BatchUploader.vue"));
Vue.component(
  "passport-personal-access-tokens",
  require("./components/passport/PersonalAccessTokens.vue")
);
Vue.component(
  "vc-outbound-order-form",
  require("./components/bulk/VcOutboundOrderForm.vue")
);
Vue.component(
  "wayfair-outbound-order-form",
  require("./components/bulk/WayfairOutboundOrderForm.vue")
);
Vue.component(
  "mws-vc-outbound-order-form",
  require("./components/bulk/MwsVcOutboundOrderForm.vue")
);

Vue.component('import-task-creator', require("./components/ImportTaskCreator.vue"));
Vue.component("message-box", require("./components/Messages/MessageBox.vue"));
Vue.component(
  "user-statement-table",
  require("./components/UserStatementTable.vue")
);

Vue.use(iView);
Vue.use(elementUI);
Vue.use(vxeTable);
Vue.use(vueResource);
Vue.use(vueInternalization);
Vue.config.fallbackLang = "zh_CN";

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
