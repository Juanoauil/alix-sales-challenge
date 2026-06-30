import "./app.css";

// AG Grid v33+ uses the Theming API (JavaScript theme objects passed via the `:theme` prop)
// — the old CSS files (ag-grid.css, ag-theme-quartz.css) were removed in v33. See ClientsView.vue / ProductsView.vue / ServicesView.vue for theme import + usage.

// Explicit font weight imports (see design.md §13.3 for rationale — fontsource, per-weight bundling)
// Bundles exactly the woff2 files used — not all 9 weights × 2 styles.
import "@fontsource/inter/400.css";
import "@fontsource/inter/500.css";
import "@fontsource/inter/600.css";
import "@fontsource/inter/700.css";
import "@fontsource/jetbrains-mono/500.css";

import { createApp } from "vue";
import { createPinia } from "pinia";
import router from "@/router";
import App from "./App.vue";

// AG Charts (Dashboard) — v10+ requires explicit module registration before
// AgCharts.create() fires. `AllCommunityModule` in ag-charts-community is an
// ARRAY of 21 modules (bar/line/area/pie + cartesian/polar + axes + legend).
// NOTE: `AgChartsCommunityModule` is the AgCharts namespace (VERSION/create),
// NOT a module — registering it is a no-op.
import {
  AllCommunityModule as AgChartsAllCommunity,
  ModuleRegistry as AgChartsModuleRegistry,
} from "ag-charts-community";
AgChartsModuleRegistry.registerModules(AgChartsAllCommunity);

// AG Grid (entity tables — Clients/Products/Services/Sales) — v33+ moved to
// opt-in modules too. `AllCommunityModule` in ag-grid-community is a single
// object module (not an array), so it wraps in [AllCommunityModule]. Skipping
// this registration throws AG Grid error #200 (Pagination + every other module
// the grids use). Same package-naming trap as ag-charts: both libs export
// `ModuleRegistry` and `AllCommunityModule` — aliased here to avoid collision.
import {
  AllCommunityModule as AgGridAllCommunity,
  ModuleRegistry as AgGridModuleRegistry,
} from "ag-grid-community";
AgGridModuleRegistry.registerModules([AgGridAllCommunity]);

createApp(App).use(createPinia()).use(router).mount("#app");
