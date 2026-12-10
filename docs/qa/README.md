# NEXORA: UI build and QA report

Built from scratch against the NEXORA UI/UX Refinement Specification. The repository was empty, so there was no audit phase: every screen was built to the spec. There is no backend yet, so a mock API in the browser (`lib/api.ts` + `lib/mock/seed.ts`) stands in for it.

## 1. Summary

- **Stack:** Next.js 15 (App Router), TypeScript, Tailwind 3, Radix primitives (the shadcn/ui pattern), lucide-react, Recharts, @dnd-kit, @tanstack/react-table, date-fns, sonner, cmdk. No second UI kit, CSS framework or icon set.
- **Tokens:** every colour, spacing step, radius, shadow, z-index and duration in spec 4 is a CSS variable in `app/globals.css`. Tailwind's default palette and spacing are *replaced*, not extended, so an off-token class doesn't compile. `lib/tokens.ts` mirrors the colours for Recharts only.
- **Formatting:** all formatting goes through `lib/format.ts`: lakh/crore grouping, compact ₹ L / ₹ Cr (never K/M/B), true minus sign, IST dates, relative times with an exact-time tooltip, +91 phone format, "—" for missing values. It has 11 unit tests.
- **Screens:** Dashboard, Contacts list, Contact detail, Sales pipeline (Kanban + list) and Finance (invoices, invoice drawer, payments, expenses). Also Companies and Tasks, and empty-state pages for Inbox, Reports, Settings and Help so no nav link is broken. There is a `/dev/components` showcase.
- **States:** every data view has populated, loading (skeleton after 200 ms), empty, filtered-empty, error and no-permission states. You can force them with `?state=loading|empty|error|forbidden`; `?fail=1` makes mutations fail.

## 2. Changes by module

| Module | Route | Main files |
| --- | --- | --- |
| Shell | all | `components/shell/*` (sidebar 240/72, topbar 64, ⌘K palette, Create menu, notifications, user menu, mobile tab bar + FAB) |
| Dashboard | `/` | `components/dashboard/dashboard-view.tsx` |
| Contacts | `/contacts` | `components/contacts/contacts-view.tsx`, `import-modal.tsx` |
| Contact detail | `/contacts/[id]` | `contact-detail-view.tsx`, `inline-field.tsx`, `composer.tsx` |
| Sales pipeline | `/pipeline` | `components/pipeline/pipeline-view.tsx`, `deal-card.tsx` |
| Finance | `/finance`, `/finance/payments`, `/finance/expenses` | `components/finance/*` (incl. invoice drawer, PDF download) |
| Companies / Tasks | `/companies`, `/tasks` | `components/companies/*`, `components/tasks/*` |
| Shared UI | — | `components/ui/*`, `components/forms/*`, `components/charts/*` |
| Data layer | — | `lib/api.ts`, `lib/mock/seed.ts`, `lib/types.ts`, `lib/hooks.ts`, `lib/form.ts` |

The commits are small and named `ui(<module>): <change>`.

## 3. Screenshots

`docs/qa/screens/` contains 80 screenshots: {dashboard, contacts, contact-detail, pipeline, finance} × {1440, 1024, 768, 390} × {populated, loading, empty, error}. File names are `<page>-<width>-<state>.png`. They are 1× viewport captures (900 px tall).

## 4. QA results

| Check | Result |
| --- | --- |
| `npm run typecheck` | 0 errors |
| `npm run lint` (ESLint, `--max-warnings=0`) | 0 errors, 0 warnings |
| `npm test` (Vitest) | 11/11 passed |
| `next build` | passes; all routes static except `/contacts/[id]` |
| axe-core (WCAG 2.0/2.1/2.2 A + AA) on the 60 non-loading runs of the matrix | **0 violations of any impact** |
| axe-core on Companies, Tasks, Payments, Expenses, Inbox, Reports, Settings, Help, 404, `/dev/components`, invoice drawer, New contact modal, command palette (1440 and 390) | 0 violations |
| Horizontal overflow (all 80 runs) | none |
| Console errors | none, except the intentional log of the simulated failure under `?state=error` (spec 9: details go to the console) |
| Lighthouse desktop (Perf / A11y / Best practices / SEO) | `/` 99/100/100/100 · `/contacts` 100/100/100/100 · `/contacts/c1` 98/100/100/100 · `/pipeline` 99/100/100/100 · `/finance` 96/100/100/100 |
| Lighthouse mobile (simulated 4× CPU, slow 4G) | Accessibility, Best practices and SEO 100. **Performance 57–81, below the ≥95 target**; see open question 1. |

To rerun: `npm run build && npm start`, then `npm run qa`. The script needs Playwright with Chromium. It writes the screenshots and `docs/qa/results.json`, and exits non-zero on any axe violation, overflow or unexpected console error.

### Manual checklist (spot-checked with Playwright)

- [x] Kanban: Space picks a card up, ←/→ change stage, ↑/↓ reorder, Space drops, Esc cancels. Moves are announced in an aria-live region, and focus stays on the moved card.
- [x] Kanban: pointer drag between columns; dropping on Won opens "Mark deal as won" and the move is saved with a toast.
- [x] Invoice drawer opens from a row and from `?invoice=`, Esc closes it and clears the URL; Download PDF produces a valid one-page PDF.
- [x] Filter drawer is 360 px on desktop; the mobile FAB sits above the tab bar.
- [x] Destructive confirms focus Cancel first; deletes, cancellations, bulk edits and task completion offer Undo.
- [x] Reduced motion: animations fall back to fades (`[data-animate]` rules in `globals.css`).

## 5. Decisions where the spec was silent

1. **Mock API.** Every call is async, has 220–480 ms of latency, and returns copies of in-memory data. Mutations notify subscribers so views refetch silently. QA overrides come from the URL (`?state=`, `?fail=1`).
2. **Navigation mapping.** Invoices → `/finance`, Payments → `/finance/payments`, Expenses → `/finance/expenses`.
3. **One primary button per view.** The topbar "Create" is secondary, so each page keeps its own primary. The contact composer's Save is secondary too, because the page already has one.
4. **No workspace switcher.** There is a single demo workspace, so the switcher is omitted rather than shown with one entry.
5. **Contacts at 1440.** With the sidebar expanded, the table scrolls horizontally inside its card with a sticky Name column, rather than dropping columns.
6. **Chart colour contrast.** Spec 4.5 sets the inactive revenue bars to indigo 200 (#C7D2FE), which is below 3:1 against white. It's kept as specified. Every chart has a "View data" table, and the current month uses the full series colour.
7. **Kanban keyboard handling** is custom rather than dnd-kit's KeyboardSensor. This gives stage-aware ←/→ moves, live announcements and focus restoration.
8. **Spacing vs sizes.** Padding, margin, gap and inset use only the 4-pt tokens. Widths and heights use a separate size scale plus named layout tokens (`kanban-col`, `filter-drawer`, `fab`, `tabbar`).
9. **Overdue** starts the day after the due date (IST), not on the due date. Receivables ageing has a "Not yet due" bucket, so the buckets add up to Outstanding.
10. **Finance date range** applies to the KPIs and payments. The invoice list shows all invoices, filtered by status tab and search, so `?tab=overdue` always lists every overdue invoice.
11. **Invoice PDF** is generated in the browser with Helvetica, so "₹" prints as "Rs.". A server-side renderer with a Unicode font should replace it.
12. **Inbox, Reports, Settings and Help** are honest empty states with a route back, not placeholders or lorem ipsum.
13. **Charts, create forms and the command palette load on demand.** This cuts `/finance` first-load JS from 363 kB to 253 kB.

## 6. Open questions

1. **Mobile performance.** Lighthouse mobile performance is 57–81. The cost is structural: each page renders its shell, then fetches data client-side after hydration, and the demo database (1,240 contacts, ~340 invoices) is generated in the browser. Once a real API exists, fetching page data on the server (React Server Components) should remove both costs. Should that move into scope now, against the mock?
2. **Backend contract.** `lib/api.ts` defines the shapes the UI expects (`ContactRow`, `DealCard`, `InvoiceRow`, `FinanceData`, …). Do they match the planned API, or should they be adapted to it?
3. **Inactive-bar contrast** (decision 6): keep indigo 200, or darken the token?
4. **Settings, Inbox and Reports** are outside this spec. Are they planned for a later phase?
