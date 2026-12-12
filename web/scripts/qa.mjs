// QA matrix (spec 13): 5 key pages × 4 widths × 4 states. Screenshots go to docs/qa/screens,
// axe-core results to docs/qa/results.json. Needs a running server (BASE_URL, default
// http://localhost:3000; use `npm run build && npm start`) and Playwright with Chromium.
import { createRequire } from "node:module";
import fs from "node:fs";
import path from "node:path";

const require = createRequire(import.meta.url);
const { chromium } = require("playwright");
const root = path.resolve(path.dirname(new URL(import.meta.url).pathname), "..");
const BASE = process.env.BASE_URL ?? "http://localhost:3000";
const axeSrc = fs.readFileSync(path.join(root, "node_modules/axe-core/axe.min.js"), "utf8");
const OUT = path.join(root, "../docs/qa/screens");
fs.mkdirSync(OUT, { recursive: true });

const pages = [
  ["dashboard", "/"],
  ["contacts", "/contacts"],
  ["contact-detail", "/contacts/c1"],
  ["pipeline", "/pipeline"],
  ["finance", "/finance"],
];
const widths = [1440, 1024, 768, 390];
const states = ["populated", "loading", "empty", "error"];
const tags = ["wcag2a", "wcag2aa", "wcag21a", "wcag21aa", "wcag22aa"];

const browser = await chromium.launch();
const results = [];
let failures = 0;
for (const [name, route] of pages)
  for (const width of widths)
    for (const state of states) {
      const ctx = await browser.newContext({ viewport: { width, height: 900 }, deviceScaleFactor: 1 });
      const page = await ctx.newPage();
      const errors = [];
      page.on("console", (m) => m.type() === "error" && errors.push(m.text()));
      page.on("pageerror", (e) => errors.push(`pageerror: ${e.message}`));
      const url = `${BASE}${route}${state === "populated" ? "" : `?state=${state}`}`;
      await page.goto(url, { waitUntil: state === "loading" ? "domcontentloaded" : "networkidle", timeout: 60000 });
      await page.waitForTimeout(state === "loading" ? 700 : 1200);
      await page.screenshot({ path: path.join(OUT, `${name}-${width}-${state}.png`) });
      const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
      let axe = [];
      if (state !== "loading") {
        await page.addScriptTag({ content: axeSrc });
        axe = await page.evaluate(async (values) => {
          const r = await window.axe.run(document, { runOnly: { type: "tag", values } });
          return r.violations.map((v) => ({ id: v.id, impact: v.impact, nodes: v.nodes.length, sample: v.nodes[0]?.target?.join(" ") }));
        }, tags);
      }
      // ?state=error deliberately logs the simulated API failure to the console (spec 9).
      const unexpected = state === "error" ? errors.filter((e) => !e.includes("Simulated network failure")) : errors;
      const bad = axe.length > 0 || overflow > 0 || unexpected.length > 0;
      if (bad) failures++;
      results.push({ page: name, width, state, overflow, consoleErrors: unexpected.map((e) => e.slice(0, 200)), axe });
      console.log(`${bad ? "FAIL" : "ok  "} ${name} ${width} ${state}${axe.length ? ` axe=${axe.map((v) => `${v.id}:${v.impact}`).join(",")}` : ""}${overflow ? ` overflow=${overflow}` : ""}${unexpected.length ? ` console=${unexpected.length}` : ""}`);
      await ctx.close();
    }
fs.writeFileSync(path.join(root, "../docs/qa/results.json"), JSON.stringify(results, null, 2));
await browser.close();
console.log(`\n${results.length - failures}/${results.length} passed`);
process.exit(failures ? 1 : 0);
