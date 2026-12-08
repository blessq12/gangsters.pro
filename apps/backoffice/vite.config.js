import tailwindcss from "@tailwindcss/vite";
import vue from "@vitejs/plugin-vue";
import laravel from "laravel-vite-plugin";
import { defineConfig } from "vite";
import path from "node:path";
import { fileURLToPath } from "node:url";

const appRoot = path.dirname(fileURLToPath(import.meta.url));
const repoRoot = path.resolve(appRoot, "../..");

/**
 * Vendor-only manualChunks.
 * Do not force-merge role screens into one role-* chunk (breaks route-level import()).
 * Screens stay as separate chunks from () => import(...).
 */
function manualChunks(id) {
    if (!id.includes("node_modules")) {
        return undefined;
    }
    if (
        id.includes("node_modules/@tiptap/") ||
        id.includes("node_modules/prosemirror") ||
        id.includes("node_modules/orderedmap") ||
        id.includes("node_modules/w3c-keyname") ||
        id.includes("node_modules/rope-sequence")
    ) {
        return "vendor-tiptap";
    }
    if (id.includes("node_modules/vue-router")) {
        return "vendor-vue-router";
    }
    if (id.includes("node_modules/pinia")) {
        return "vendor-pinia";
    }
    if (id.includes("node_modules/vue/") || id.includes("node_modules/@vue/")) {
        return "vendor-vue";
    }
    if (id.includes("node_modules/vue-toastification")) {
        return "vendor-toast";
    }
    if (id.includes("node_modules/laravel-echo") || id.includes("node_modules/pusher-js")) {
        return "vendor-echo";
    }
    if (id.includes("node_modules/@vuepic/vue-datepicker")) {
        return "vendor-datepicker";
    }
    if (id.includes("node_modules/vuedraggable") || id.includes("node_modules/sortablejs")) {
        return "vendor-dnd";
    }
    if (id.includes("node_modules/maska")) {
        return "vendor-maska";
    }
    if (id.includes("node_modules/axios")) {
        return "vendor-axios";
    }
    return "vendor-misc";
}

export default defineConfig({
    plugins: [
        tailwindcss(),
        laravel({
            input: ["apps/backoffice/app.js"],
            buildDirectory: "build/backoffice",
            hotFile: path.join(repoRoot, "public/hot-backoffice"),
            refresh: ["apps/backoffice/**", "resources/views/**"],
        }),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
    ],
    server: {
        host: "127.0.0.1",
        port: 5174,
        strictPort: true,
        hmr: {
            host: "127.0.0.1",
        },
    },
    resolve: {
        alias: {
            vue: "vue/dist/vue.esm-bundler.js",
            "@backoffice": appRoot,
        },
    },
    optimizeDeps: {
        include: ["vuedraggable", "sortablejs"],
    },
    build: {
        emptyOutDir: true,
        chunkSizeWarningLimit: 600,
        rollupOptions: {
            output: {
                manualChunks,
            },
        },
    },
});
