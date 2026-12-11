// Proves that a live build (NEXT_PUBLIC_DATA_MODE=live) ships no sample data or QA overrides.
// Run after `NEXT_PUBLIC_DATA_MODE=live npm run build`. Exits non-zero if any marker is found.
import fs from "node:fs";
import path from "node:path";

const root = path.resolve(path.dirname(new URL(import.meta.url).pathname), "..");
const dirs = [".next/static", ".next/server"].map((d) => path.join(root, d));
// Strings that exist only in lib/mock (seed data and the sample backend's QA overrides).
const markers = ["Simulated network failure", "Simulated failure (QA", "Simulated permission error", "priya@nexora.in", "Deshpande", "Kulkarni"];

const hits = [];
function walk(dir) {
  if (!fs.existsSync(dir)) return;
  for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
    const p = path.join(dir, entry.name);
    if (entry.isDirectory()) walk(p);
    else if (/\.(js|html|json|rsc|body)$/.test(entry.name)) {
      const text = fs.readFileSync(p, "utf8");
      for (const m of markers) if (text.includes(m)) hits.push(`${path.relative(root, p)}: "${m}"`);
    }
  }
}
if (!fs.existsSync(path.join(root, ".next"))) {
  console.error("No .next build found. Run NEXT_PUBLIC_DATA_MODE=live npm run build first.");
  process.exit(2);
}
dirs.forEach(walk);
if (hits.length) {
  console.error(`Sample data found in the live build:\n  ${hits.join("\n  ")}`);
  process.exit(1);
}
console.log(`Live bundle clean: none of ${markers.length} sample-data markers found.`);
