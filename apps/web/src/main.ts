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

createApp(App).use(createPinia()).use(router).mount("#app");
