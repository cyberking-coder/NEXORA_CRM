import { defineConfig } from "vitest/config";
import path from "node:path";

const root = import.meta.dirname;

export default defineConfig({
  resolve: {
    alias: [
      // Unit tests run against the sample-data backend; the live client has its own tests.
      { find: /^@nexora\/backend$/, replacement: path.resolve(root, "lib/mock/api.ts") },
      { find: /^@\//, replacement: `${root}/` },
    ],
  },
  test: { include: ["**/*.test.ts"], exclude: ["node_modules/**", ".next/**"], environment: "node" },
});
