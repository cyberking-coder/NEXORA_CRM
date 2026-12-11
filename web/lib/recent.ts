/** Recently opened records for the command palette (localStorage, max 5). */
const RECENT_KEY = "nexora.recent";
export interface RecentItem {
  href: string;
  label: string;
  kind: "contact" | "deal" | "invoice";
}
export function readRecent(): RecentItem[] {
  try {
    return JSON.parse(localStorage.getItem(RECENT_KEY) ?? "[]");
  } catch {
    return [];
  }
}
export function pushRecent(item: RecentItem) {
  try {
    const next = [item, ...readRecent().filter((i) => i.href !== item.href)].slice(0, 5);
    localStorage.setItem(RECENT_KEY, JSON.stringify(next));
  } catch {
    /* storage unavailable */
  }
}
