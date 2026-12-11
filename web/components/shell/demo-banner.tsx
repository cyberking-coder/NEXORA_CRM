import { DATA_MODE } from "@/lib/api";

/** Shown on every page when the app runs on sample data (demo site, D-030). */
export function DemoBanner() {
  if (DATA_MODE === "live") return null;
  return (
    <p role="note" className="bg-info-bg px-4 py-1 text-center text-caption font-medium text-info-fg">
      Demo data. Changes reset when you reload.
    </p>
  );
}
