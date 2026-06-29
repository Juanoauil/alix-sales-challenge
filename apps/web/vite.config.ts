import { defineConfig } from "vite";
import vue from "@vitejs/plugin-vue";
import tailwindcss from "@tailwindcss/vite";
import { fileURLToPath, URL } from "node:url";

// https://vite.dev/config/
export default defineConfig({
  plugins: [vue(), tailwindcss()],
  resolve: {
    alias: {
      "@": fileURLToPath(new URL("./src", import.meta.url)),
    },
  },
  server: {
    host: "0.0.0.0",
    strictPort: true,
    watch: { usePolling: true, interval: 300 },
    hmr: { host: "localhost", clientPort: 5173 },
    proxy: {
      "/api": { target: "http://api:8000", changeOrigin: true },
      "/sanctum": { target: "http://api:8000", changeOrigin: true },
    },
  },
});
