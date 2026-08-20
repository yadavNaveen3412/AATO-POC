import { defineConfig } from "vite";
import react from "@vitejs/plugin-react";
import path from "path";

export default defineConfig({
  plugins: [react()],
  resolve: {
    alias: {
      "@": path.resolve(__dirname, "./src"),
    },
  },
  server: {
    port: 5174,
    // Fail rather than silently moving to 5175: the port is registered in
    // config/cors.php and in FRONTEND_URL, so a drifting one breaks API calls
    // with a CORS error that looks like a backend fault.
    strictPort: true,
    proxy: {
      // Only used when VITE_API_URL is unset — see frontend/.env. The direct
      // cross-origin route is the default, so this is the fallback.
      "/api": {
        target: "http://localhost:8001",
        changeOrigin: true,
      },
    },
  },
});
