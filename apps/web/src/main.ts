import "./app.css";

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
