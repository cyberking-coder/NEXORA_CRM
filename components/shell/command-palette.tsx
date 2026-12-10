"use client";

import * as DialogPrimitive from "@radix-ui/react-dialog";
import { Command } from "cmdk";
import { Clock, KanbanSquare, LayoutDashboard, Receipt, Search, SquareCheck, UserPlus, Users, Wallet } from "lucide-react";
import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { search, type SearchResults } from "@/lib/api";
import { formatIdentifier, formatINR, formatINRCompact } from "@/lib/format";
import { useDebounced } from "@/lib/hooks";
import { SEARCH_DEBOUNCE_MS } from "@/lib/tokens";
import { Avatar } from "@/components/ui/avatar";
import { InvoiceStatusBadge } from "@/components/ui/badge";
import { Spinner } from "@/components/ui/spinner";
import { useCreate } from "@/components/forms/create-provider";

const RECENT_KEY = "nexora.recent";
export interface RecentItem {
  href: string;
  label: string;
  kind: "contact" | "deal" | "invoice";
}
export function pushRecent(item: RecentItem) {
  try {
    const list: RecentItem[] = JSON.parse(localStorage.getItem(RECENT_KEY) ?? "[]");
    const next = [item, ...list.filter((i) => i.href !== item.href)].slice(0, 5);
    localStorage.setItem(RECENT_KEY, JSON.stringify(next));
  } catch {
    /* storage unavailable */
  }
}

const groupHeading = "[&_[cmdk-group-heading]]:px-3 [&_[cmdk-group-heading]]:pb-1 [&_[cmdk-group-heading]]:pt-3 [&_[cmdk-group-heading]]:text-caption [&_[cmdk-group-heading]]:font-medium [&_[cmdk-group-heading]]:text-text-secondary";
const itemCls = "flex min-h-10 cursor-pointer items-center gap-3 rounded-md px-3 text-body text-text-primary data-[selected=true]:bg-subtle coarse:min-h-11 [&_svg]:size-4 [&_svg]:text-text-secondary";

/** Command palette (spec 6.2): recent items, quick actions, results grouped by type. ⌘K / Ctrl K. */
export function CommandPalette({ open, onOpenChange }: { open: boolean; onOpenChange: (o: boolean) => void }) {
  const router = useRouter();
  const openCreate = useCreate();
  const [term, setTerm] = useState("");
  const debounced = useDebounced(term, SEARCH_DEBOUNCE_MS);
  const [results, setResults] = useState<SearchResults | null>(null);
  const [loading, setLoading] = useState(false);
  const [recent, setRecent] = useState<RecentItem[]>([]);

  useEffect(() => {
    if (!open) {
      setTerm("");
      setResults(null);
      return;
    }
    try {
      setRecent(JSON.parse(localStorage.getItem(RECENT_KEY) ?? "[]"));
    } catch {
      setRecent([]);
    }
  }, [open]);

  useEffect(() => {
    let cancelled = false;
    if (!debounced.trim()) {
      setResults(null);
      return;
    }
    setLoading(true);
    search(debounced)
      .then((r) => !cancelled && setResults(r))
      .catch((e) => console.error(e))
      .finally(() => !cancelled && setLoading(false));
    return () => {
      cancelled = true;
    };
  }, [debounced]);

  const go = (href: string) => {
    onOpenChange(false);
    router.push(href);
  };
  const create = (kind: "contact" | "deal" | "invoice" | "task") => {
    onOpenChange(false);
    openCreate(kind);
  };
  const hasResults = results && (results.contacts.length || results.deals.length || results.invoices.length);

  return (
    <DialogPrimitive.Root open={open} onOpenChange={onOpenChange}>
      <DialogPrimitive.Portal>
        <DialogPrimitive.Overlay data-animate className="fixed inset-0 z-modal bg-overlay animate-[fade-in_var(--motion-medium)_ease-out]" />
        <DialogPrimitive.Content
          data-animate
          aria-describedby={undefined}
          className="fixed inset-x-0 top-0 z-modal mx-auto flex max-h-[100dvh] w-full max-w-modal-lg flex-col overflow-hidden bg-surface shadow-modal animate-[pop-in_var(--motion-medium)_ease-out] focus:outline-none sm:top-16 sm:max-h-[70dvh] sm:rounded-lg"
        >
          <DialogPrimitive.Title className="sr-only">Search and quick actions</DialogPrimitive.Title>
          <Command shouldFilter={!term.trim()} label="Search and quick actions" loop className="flex min-h-0 flex-col">
            <div className="flex items-center gap-3 border-b border-divider px-4">
              <Search className="size-5 shrink-0 text-text-secondary" strokeWidth={1.5} aria-hidden="true" />
              <Command.Input
                value={term}
                onValueChange={setTerm}
                placeholder="Search contacts, deals, invoices…"
                className="h-14 flex-1 bg-transparent text-body text-text-primary outline-none placeholder:text-text-placeholder"
              />
              {loading && <Spinner label="Searching" />}
              <kbd className="hidden rounded-sm border border-border px-1.5 text-caption text-text-secondary sm:inline">Esc</kbd>
            </div>
            <Command.List className="min-h-0 overflow-y-auto p-2 scrollbar-thin" aria-live="polite">
              {term.trim() && !loading && results && !hasResults && <Command.Empty className="px-3 py-8 text-center text-body-sm text-text-secondary">No results for ‘{term.trim()}’</Command.Empty>}
              {!term.trim() && (
                <>
                  {recent.length > 0 && (
                    <Command.Group heading="Recent" className={groupHeading}>
                      {recent.map((r) => (
                        <Command.Item key={r.href} value={`recent ${r.label}`} onSelect={() => go(r.href)} className={itemCls}>
                          <Clock aria-hidden />
                          {r.label}
                        </Command.Item>
                      ))}
                    </Command.Group>
                  )}
                  <Command.Group heading="Quick actions" className={groupHeading}>
                    <Command.Item value="new contact" onSelect={() => create("contact")} className={itemCls}>
                      <UserPlus aria-hidden />
                      New contact
                    </Command.Item>
                    <Command.Item value="new deal" onSelect={() => create("deal")} className={itemCls}>
                      <KanbanSquare aria-hidden />
                      New deal
                    </Command.Item>
                    <Command.Item value="new invoice" onSelect={() => create("invoice")} className={itemCls}>
                      <Receipt aria-hidden />
                      New invoice
                    </Command.Item>
                    <Command.Item value="add task" onSelect={() => create("task")} className={itemCls}>
                      <SquareCheck aria-hidden />
                      Add task
                    </Command.Item>
                  </Command.Group>
                  <Command.Group heading="Go to" className={groupHeading}>
                    {[
                      { href: "/", label: "Dashboard", icon: LayoutDashboard },
                      { href: "/contacts", label: "Contacts", icon: Users },
                      { href: "/pipeline", label: "Sales pipeline", icon: KanbanSquare },
                      { href: "/finance", label: "Finance", icon: Wallet },
                    ].map((l) => (
                      <Command.Item key={l.href} value={`go ${l.label}`} onSelect={() => go(l.href)} className={itemCls}>
                        <l.icon aria-hidden />
                        {l.label}
                      </Command.Item>
                    ))}
                  </Command.Group>
                </>
              )}
              {results && results.contacts.length > 0 && (
                <Command.Group heading="Contacts" className={groupHeading}>
                  {results.contacts.map((c) => (
                    <Command.Item key={c.id} value={`contact ${c.id}`} onSelect={() => go(`/contacts/${c.id}`)} className={itemCls}>
                      <Avatar name={c.name} size={24} decorative />
                      <span className="min-w-0 flex-1 truncate">{c.name}</span>
                      <span className="truncate text-body-sm text-text-secondary">{c.companyName ?? c.email}</span>
                    </Command.Item>
                  ))}
                </Command.Group>
              )}
              {results && results.deals.length > 0 && (
                <Command.Group heading="Deals" className={groupHeading}>
                  {results.deals.map((d) => (
                    <Command.Item key={d.id} value={`deal ${d.id}`} onSelect={() => go(`/pipeline?deal=${d.id}`)} className={itemCls}>
                      <KanbanSquare aria-hidden />
                      <span className="min-w-0 flex-1 truncate">{d.name}</span>
                      <span className="text-body-sm text-text-secondary tabular">{formatINRCompact(d.value)}</span>
                    </Command.Item>
                  ))}
                </Command.Group>
              )}
              {results && results.invoices.length > 0 && (
                <Command.Group heading="Invoices" className={groupHeading}>
                  {results.invoices.map((i) => (
                    <Command.Item key={i.id} value={`invoice ${i.id}`} onSelect={() => go(`/finance?invoice=${i.id}`)} className={itemCls}>
                      <Receipt aria-hidden />
                      <span className="whitespace-nowrap">{formatIdentifier(i.number)}</span>
                      <span className="min-w-0 flex-1 truncate text-body-sm text-text-secondary">{i.customerName}</span>
                      <span className="text-body-sm tabular">{formatINR(i.total)}</span>
                      <InvoiceStatusBadge status={i.displayStatus} />
                    </Command.Item>
                  ))}
                </Command.Group>
              )}
            </Command.List>
          </Command>
        </DialogPrimitive.Content>
      </DialogPrimitive.Portal>
    </DialogPrimitive.Root>
  );
}
