"use client";

import type { ColumnDef } from "@tanstack/react-table";
import {
  BookmarkPlus,
  Download,
  ExternalLink,
  Mail,
  MessageCircle,
  Phone,
  Plus,
  Rows3,
  Rows4,
  Tag,
  Trash2,
  Upload,
  UserRoundPen,
  Users,
  ArrowRightLeft,
} from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useMemo, useState } from "react";
import {
  bulkUpdateContacts,
  currentUser,
  deleteContacts,
  listContacts,
  restoreContactFields,
  restoreContacts,
  type ContactRow,
} from "@/lib/api";
import { downloadCsv, toCsv } from "@/lib/csv";
import { formatCount, formatDate, formatDateTime, formatPhone, MISSING, phoneHref, whatsappHref } from "@/lib/format";
import { useLocalStorage, useQuery, useUrlState, useViewport } from "@/lib/hooks";
import { CONTACT_STATUSES, LEAD_SOURCES, type ContactStatus, type TeamMember } from "@/lib/types";
import { firstName, pluralize } from "@/lib/utils";
import { useCreate } from "@/components/forms/create-provider";
import { MobileFab } from "@/components/shell/topbar";
import { Avatar } from "@/components/ui/avatar";
import { ContactStatusBadge } from "@/components/ui/badge";
import { Button, IconButton } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import { ColumnSettings, type ColumnSetting } from "@/components/ui/column-settings";
import { DataTable, MobileRowCard, TableSkeleton, type Density } from "@/components/ui/data-table";
import { ConfirmDialog, Modal } from "@/components/ui/dialog";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuSub,
  DropdownMenuSubContent,
  DropdownMenuSubTrigger,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { Field, Input } from "@/components/ui/field";
import { ActiveFilters, FilterChip, FilterDrawer, FilterGroup } from "@/components/ui/filters";
import { PageHeader } from "@/components/ui/page-header";
import { RelativeTime } from "@/components/ui/relative-time";
import { SearchInput } from "@/components/ui/search-input";
import { MultiSelect, Select } from "@/components/ui/select";
import { SkeletonGroup } from "@/components/ui/skeleton";
import { EmptyState, ErrorState, FilteredEmpty } from "@/components/ui/states";
import { Tabs, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { toast } from "@/components/ui/toast";
import { Tooltip } from "@/components/ui/tooltip";
import { ImportContactsModal } from "./import-modal";

const DAY = 86_400_000;
type ActivityFilter = "today" | "7d" | "30d" | "older" | "none";
const ACTIVITY_OPTIONS: { value: ActivityFilter; label: string }[] = [
  { value: "today", label: "Today" },
  { value: "7d", label: "Last 7 days" },
  { value: "30d", label: "Last 30 days" },
  { value: "older", label: "Over 30 days ago" },
  { value: "none", label: "No activity" },
];
const CREATED_OPTIONS = [
  { value: "7", label: "Last 7 days" },
  { value: "30", label: "Last 30 days" },
  { value: "90", label: "Last 90 days" },
];

const BUILT_IN_VIEWS = [
  { id: "all", label: "All" },
  { id: "mine", label: "My contacts" },
  { id: "new", label: "New this week" },
  { id: "hot", label: "Hot leads" },
] as const;
interface SavedView {
  id: string;
  label: string;
  query: string;
}

const COLUMN_DEFAULTS: ColumnSetting[] = [
  { id: "name", label: "Name", visible: true, required: true },
  { id: "company", label: "Company", visible: true },
  { id: "email", label: "Email", visible: true },
  { id: "phone", label: "Phone", visible: true },
  { id: "leadSource", label: "Lead source", visible: true },
  { id: "owner", label: "Owner", visible: true },
  { id: "status", label: "Status", visible: true },
  { id: "lastActivity", label: "Last activity", visible: true },
];
// Tablet hides Phone, Lead source and Last activity behind the Columns control (spec 10).
const TABLET_HIDDEN = new Set(["phone", "leadSource", "lastActivity"]);

function matchesActivity(c: ContactRow, f: ActivityFilter, now: number) {
  if (f === "none") return !c.lastActivityAt;
  if (!c.lastActivityAt) return false;
  const age = now - Date.parse(c.lastActivityAt);
  if (f === "today") return age < DAY;
  if (f === "7d") return age < 7 * DAY;
  if (f === "30d") return age < 30 * DAY;
  return age >= 30 * DAY;
}

export function ContactsView() {
  const router = useRouter();
  const url = useUrlState();
  const openCreate = useCreate();
  const viewport = useViewport();
  const q = useQuery("contacts", listContacts);
  const me = currentUser();

  // ── URL-backed filter state ──
  const view = url.get("view") ?? "all";
  const search = url.get("q") ?? "";
  const statuses = url.getList("status") as ContactStatus[];
  const owners = url.getList("owner");
  const sources = url.getList("source");
  const activity = url.getList("activity") as ActivityFilter[];
  const tags = url.getList("tags");
  const cities = url.getList("city");
  const companies = url.getList("company");
  const created = url.get("created");

  const [savedViews, setSavedViews] = useLocalStorage<SavedView[]>("nexora.contacts.views", []);
  const [columnsPref, setColumnsPref] = useLocalStorage<ColumnSetting[] | null>("nexora.contacts.columns", null);
  const [density, setDensity] = useLocalStorage<Density>("nexora.contacts.density", "comfortable");
  const [importOpen, setImportOpen] = useState(false);
  const [saveViewOpen, setSaveViewOpen] = useState(false);
  const [viewName, setViewName] = useState("");
  const [toDelete, setToDelete] = useState<ContactRow[] | null>(null);
  const [deleting, setDeleting] = useState(false);
  const [now, setNow] = useState(0);
  useEffect(() => setNow(Date.now()), [q.data]);

  const columnsSetting = useMemo(
    () => columnsPref ?? COLUMN_DEFAULTS.map((c) => ({ ...c, visible: viewport === "tablet" ? !TABLET_HIDDEN.has(c.id) : c.visible })),
    [columnsPref, viewport],
  );

  const data = q.data;
  const team = data?.team ?? [];
  const ownerName = (id: string) => team.find((m) => m.id === id)?.name ?? "Unassigned";

  const filtered = useMemo(() => {
    if (!data) return [];
    const s = search.toLowerCase();
    const digits = s.replace(/\D/g, "");
    return data.contacts.filter((c) => {
      if (view === "mine" && c.ownerId !== me.id) return false;
      if (view === "new" && now - Date.parse(c.createdAt) > 7 * DAY) return false;
      if (view === "hot" && !c.tags.includes("Hot")) return false;
      if (s) {
        const hay = `${c.name} ${c.email} ${c.companyName ?? ""}`.toLowerCase();
        if (!hay.includes(s) && !(digits.length >= 3 && c.phone.includes(digits))) return false;
      }
      if (statuses.length && !statuses.includes(c.status)) return false;
      if (owners.length && !owners.includes(c.ownerId)) return false;
      if (sources.length && !sources.includes(c.leadSource)) return false;
      if (activity.length && !activity.some((a) => matchesActivity(c, a, now))) return false;
      if (tags.length && !tags.some((t) => c.tags.includes(t))) return false;
      if (cities.length && !(c.city && cities.includes(c.city))) return false;
      if (companies.length && !(c.companyId && companies.includes(c.companyId))) return false;
      if (created && now - Date.parse(c.createdAt) > Number(created) * DAY) return false;
      return true;
    });
  }, [data, search, view, statuses, owners, sources, activity, tags, cities, companies, created, now, me.id]);

  const filterKey = url.params.toString();
  const hasFilters = !!(search || statuses.length || owners.length || sources.length || activity.length || tags.length || cities.length || companies.length || created);
  const clearFilters = () => url.set({ q: null, status: null, owner: null, source: null, activity: null, tags: null, city: null, company: null, created: null });

  // ── Mutations ──
  const assign = async (rows: ContactRow[], member: TeamMember, clear?: () => void) => {
    try {
      const previous = await bulkUpdateContacts(
        rows.map((r) => r.id),
        { ownerId: member.id },
      );
      clear?.();
      toast.success(`Assigned ${formatCount(rows.length)} ${pluralize(rows.length, "contact")} to ${member.name}`, { onUndo: () => restoreContactFields(previous).catch(console.error) });
    } catch (e) {
      console.error(e);
      toast.error("Couldn’t assign the owner", { onRetry: () => assign(rows, member, clear) });
    }
  };
  const changeStatus = async (rows: ContactRow[], status: ContactStatus, clear?: () => void) => {
    try {
      const previous = await bulkUpdateContacts(
        rows.map((r) => r.id),
        { status },
      );
      clear?.();
      toast.success(`Status changed to ${status} for ${formatCount(rows.length)} ${pluralize(rows.length, "contact")}`, { onUndo: () => restoreContactFields(previous).catch(console.error) });
    } catch (e) {
      console.error(e);
      toast.error("Couldn’t change the status", { onRetry: () => changeStatus(rows, status, clear) });
    }
  };
  const addTag = async (rows: ContactRow[], tag: string, clear?: () => void) => {
    try {
      const previous = await bulkUpdateContacts(
        rows.map((r) => r.id),
        { addTag: tag },
      );
      clear?.();
      toast.success(`Tagged ${formatCount(rows.length)} ${pluralize(rows.length, "contact")} “${tag}”`, { onUndo: () => restoreContactFields(previous).catch(console.error) });
    } catch (e) {
      console.error(e);
      toast.error("Couldn’t add the tag", { onRetry: () => addTag(rows, tag, clear) });
    }
  };
  const exportRows = (rows: ContactRow[]) => {
    const csv = toCsv([
      ["Name", "Company", "Email", "Phone", "Lead source", "Owner", "Status", "Last activity", "Created"],
      ...rows.map((c) => [c.name, c.companyName, c.email, c.phone ? formatPhone(c.phone) : "", c.leadSource, c.ownerName, c.status, c.lastActivityAt ? formatDateTime(c.lastActivityAt) : "", formatDate(c.createdAt)]),
    ]);
    downloadCsv(`nexora-contacts-${new Date().toISOString().slice(0, 10)}.csv`, csv);
    toast.success(`Exported ${formatCount(rows.length)} ${pluralize(rows.length, "contact")}`);
  };
  const [clearSelection, setClearSelection] = useState<(() => void) | null>(null);
  const confirmDelete = async () => {
    if (!toDelete) return;
    setDeleting(true);
    try {
      const removed = await deleteContacts(toDelete.map((c) => c.id));
      clearSelection?.();
      toast.success(`Deleted ${formatCount(removed.length)} ${pluralize(removed.length, "contact")}`, { onUndo: () => restoreContacts(removed).catch(console.error) });
      setToDelete(null);
    } catch (e) {
      console.error(e);
      toast.error("Couldn’t delete contacts", { onRetry: confirmDelete });
    } finally {
      setDeleting(false);
    }
  };

  // ── Columns ──
  const columns = useMemo<ColumnDef<ContactRow, unknown>[]>(
    () => [
      {
        id: "name",
        accessorFn: (c) => c.name,
        header: "Name",
        meta: { label: "Name", width: "w-52" },
        cell: ({ row }) => (
          <Link href={`/contacts/${row.original.id}`} onClick={(e) => e.stopPropagation()} className="flex min-w-0 items-center gap-3 rounded-sm" title={row.original.name}>
            <Avatar name={row.original.name} size={32} decorative />
            <span className="truncate text-body font-medium text-text-primary">{row.original.name}</span>
          </Link>
        ),
      },
      {
        id: "company",
        accessorFn: (c) => c.companyName ?? "",
        header: "Company",
        meta: { label: "Company", width: "w-40" },
        cell: ({ row }) => <Truncate text={row.original.companyName} />,
      },
      {
        id: "email",
        accessorFn: (c) => c.email,
        header: "Email",
        enableSorting: false,
        meta: { label: "Email", width: "w-52" },
        cell: ({ row }) => (
          <a href={`mailto:${row.original.email}`} onClick={(e) => e.stopPropagation()} className="block truncate text-text-primary hover:text-primary-600 hover:underline" title={row.original.email}>
            {row.original.email}
          </a>
        ),
      },
      {
        id: "phone",
        accessorFn: (c) => c.phone,
        header: "Phone",
        enableSorting: false,
        meta: { label: "Phone", width: "w-36" },
        cell: ({ row }) =>
          row.original.phone ? (
            <a href={phoneHref(row.original.phone)} onClick={(e) => e.stopPropagation()} className="whitespace-nowrap text-text-primary tabular hover:text-primary-600 hover:underline">
              {formatPhone(row.original.phone)}
            </a>
          ) : (
            <span className="text-text-secondary">{MISSING}</span>
          ),
      },
      { id: "leadSource", accessorFn: (c) => c.leadSource, header: "Lead source", meta: { label: "Lead source", width: "w-28" }, cell: ({ row }) => <span className="whitespace-nowrap">{row.original.leadSource}</span> },
      {
        id: "owner",
        accessorFn: (c) => c.ownerName,
        header: "Owner",
        meta: { label: "Owner", width: "w-28" },
        cell: ({ row }) => (
          <span className="flex items-center gap-2 whitespace-nowrap">
            <Avatar name={row.original.ownerName} size={24} decorative />
            <span title={row.original.ownerName}>{firstName(row.original.ownerName)}</span>
          </span>
        ),
      },
      {
        id: "status",
        accessorFn: (c) => CONTACT_STATUSES.indexOf(c.status),
        header: "Status",
        meta: { label: "Status", width: "w-28" },
        cell: ({ row }) => <ContactStatusBadge status={row.original.status} />,
      },
      {
        id: "lastActivity",
        accessorFn: (c) => (c.lastActivityAt ? Date.parse(c.lastActivityAt) : 0),
        header: "Last activity",
        sortDescFirst: true,
        meta: { label: "Last activity", width: "w-32" },
        cell: ({ row }) => <RelativeTime value={row.original.lastActivityAt} className="text-text-secondary" />,
      },
    ],
    [],
  );

  const visibility = Object.fromEntries(columnsSetting.map((c) => [c.id, c.visible]));
  const order = columnsSetting.map((c) => c.id);

  const rowActions = (c: ContactRow) => (
    <>
      <DropdownMenuItem icon={<ExternalLink aria-hidden />} href={`/contacts/${c.id}`}>
        Open
      </DropdownMenuItem>
      <DropdownMenuItem icon={<Phone aria-hidden />} href={c.phone ? phoneHref(c.phone) : undefined} external disabled={!c.phone}>
        Call
      </DropdownMenuItem>
      <DropdownMenuItem icon={<MessageCircle aria-hidden />} href={c.phone ? whatsappHref(c.phone) : undefined} external disabled={!c.phone}>
        WhatsApp
      </DropdownMenuItem>
      <DropdownMenuItem icon={<Mail aria-hidden />} href={`mailto:${c.email}`} external>
        Email
      </DropdownMenuItem>
      <DropdownMenuSeparator />
      <DropdownMenuSub>
        <DropdownMenuSubTrigger icon={<UserRoundPen aria-hidden />}>Assign owner</DropdownMenuSubTrigger>
        <DropdownMenuSubContent>
          {team
            .filter((m) => m.role !== "Accountant")
            .map((m) => (
              <DropdownMenuItem key={m.id} onSelect={() => assign([c], m)}>
                {m.name}
              </DropdownMenuItem>
            ))}
        </DropdownMenuSubContent>
      </DropdownMenuSub>
      <DropdownMenuSub>
        <DropdownMenuSubTrigger icon={<ArrowRightLeft aria-hidden />}>Change status</DropdownMenuSubTrigger>
        <DropdownMenuSubContent>
          {CONTACT_STATUSES.map((s) => (
            <DropdownMenuItem key={s} onSelect={() => changeStatus([c], s)} disabled={s === c.status}>
              {s}
            </DropdownMenuItem>
          ))}
        </DropdownMenuSubContent>
      </DropdownMenuSub>
      <DropdownMenuSeparator />
      <DropdownMenuItem icon={<Trash2 aria-hidden />} destructive onSelect={() => setToDelete([c])}>
        Delete
      </DropdownMenuItem>
    </>
  );

  const bulkActions = (rows: ContactRow[], clear: () => void) => (
    <>
      <DropdownMenu>
        <DropdownMenuTrigger asChild>
          <Button variant="secondary" size="sm" icon={<UserRoundPen strokeWidth={1.5} aria-hidden="true" />}>
            Assign owner
          </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="start">
          {team
            .filter((m) => m.role !== "Accountant")
            .map((m) => (
              <DropdownMenuItem key={m.id} onSelect={() => assign(rows, m, clear)}>
                {m.name}
              </DropdownMenuItem>
            ))}
        </DropdownMenuContent>
      </DropdownMenu>
      <DropdownMenu>
        <DropdownMenuTrigger asChild>
          <Button variant="secondary" size="sm" icon={<ArrowRightLeft strokeWidth={1.5} aria-hidden="true" />}>
            Change status
          </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="start">
          {CONTACT_STATUSES.map((s) => (
            <DropdownMenuItem key={s} onSelect={() => changeStatus(rows, s, clear)}>
              {s}
            </DropdownMenuItem>
          ))}
        </DropdownMenuContent>
      </DropdownMenu>
      <DropdownMenu>
        <DropdownMenuTrigger asChild>
          <Button variant="secondary" size="sm" icon={<Tag strokeWidth={1.5} aria-hidden="true" />}>
            Add tag
          </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="start">
          {(data?.tags ?? []).map((t) => (
            <DropdownMenuItem key={t} onSelect={() => addTag(rows, t, clear)}>
              {t}
            </DropdownMenuItem>
          ))}
        </DropdownMenuContent>
      </DropdownMenu>
      <Button variant="secondary" size="sm" icon={<Download strokeWidth={1.5} aria-hidden="true" />} onClick={() => exportRows(rows)}>
        Export
      </Button>
      <Button
        variant="secondary"
        size="sm"
        className="text-danger-fg"
        icon={<Trash2 strokeWidth={1.5} aria-hidden="true" />}
        onClick={() => {
          setClearSelection(() => clear);
          setToDelete(rows);
        }}
      >
        Delete
      </Button>
    </>
  );

  const ownerOptions = team.filter((m) => m.role !== "Accountant").map((m) => ({ value: m.id, label: m.name }));
  const activeChips = [
    ...statuses.map((v) => ({ key: `status-${v}`, label: `Status: ${v}`, onRemove: () => url.set({ status: statuses.filter((x) => x !== v) }) })),
    ...owners.map((v) => ({ key: `owner-${v}`, label: `Owner: ${ownerName(v)}`, onRemove: () => url.set({ owner: owners.filter((x) => x !== v) }) })),
    ...sources.map((v) => ({ key: `source-${v}`, label: `Source: ${v}`, onRemove: () => url.set({ source: sources.filter((x) => x !== v) }) })),
    ...activity.map((v) => ({ key: `activity-${v}`, label: `Last activity: ${ACTIVITY_OPTIONS.find((o) => o.value === v)?.label}`, onRemove: () => url.set({ activity: activity.filter((x) => x !== v) }) })),
    ...tags.map((v) => ({ key: `tag-${v}`, label: `Tag: ${v}`, onRemove: () => url.set({ tags: tags.filter((x) => x !== v) }) })),
    ...cities.map((v) => ({ key: `city-${v}`, label: `City: ${v}`, onRemove: () => url.set({ city: cities.filter((x) => x !== v) }) })),
    ...companies.map((v) => ({ key: `company-${v}`, label: `Company: ${data?.companies.find((c) => c.id === v)?.name ?? v}`, onRemove: () => url.set({ company: companies.filter((x) => x !== v) }) })),
    ...(created ? [{ key: "created", label: `Created: ${CREATED_OPTIONS.find((o) => o.value === created)?.label}`, onRemove: () => url.set({ created: null }) }] : []),
  ];

  const toolbar = (
    <div className="flex flex-col gap-3">
      <div className="flex items-center gap-2">
        <SearchInput className="min-w-0 flex-1 sm:max-w-80" label="Search contacts" placeholder="Search name, email, phone, company" value={search} onSearch={(v) => url.set({ q: v })} size="sm" />
        {viewport !== "mobile" && (
          <div className="ml-auto flex items-center gap-2">
            <ColumnSettings columns={columnsSetting} onChange={setColumnsPref} onReset={() => setColumnsPref(null)} />
            <IconButton
              label={density === "compact" ? "Switch to comfortable rows" : "Switch to compact rows"}
              aria-pressed={density === "compact"}
              variant="secondary"
              size="icon-sm"
              icon={density === "compact" ? <Rows3 strokeWidth={1.5} aria-hidden="true" /> : <Rows4 strokeWidth={1.5} aria-hidden="true" />}
              onClick={() => setDensity(density === "compact" ? "comfortable" : "compact")}
            />
          </div>
        )}
      </div>
      <div className="-mx-1 flex items-center gap-2 overflow-x-auto px-1 py-0.5 scrollbar-thin" role="group" aria-label="Filters">
        <FilterChip label="Status" options={CONTACT_STATUSES.map((s) => ({ value: s, label: s }))} values={statuses} onChange={(v) => url.set({ status: v })} />
        <FilterChip label="Owner" options={ownerOptions} values={owners} onChange={(v) => url.set({ owner: v })} />
        <FilterChip label="Lead source" options={LEAD_SOURCES.map((s) => ({ value: s, label: s }))} values={sources} onChange={(v) => url.set({ source: v })} />
        <FilterChip label="Last activity" options={ACTIVITY_OPTIONS} values={activity} onChange={(v) => url.set({ activity: v })} />
        <FilterChip label="Tags" options={(data?.tags ?? []).map((t) => ({ value: t, label: t }))} values={tags} onChange={(v) => url.set({ tags: v })} />
        <MoreFilters
          key={`${cities.join()}|${companies.join()}|${created}`}
          cities={cities}
          companies={companies}
          created={created}
          cityOptions={Array.from(new Set((data?.contacts ?? []).map((c) => c.city).filter((c): c is string => !!c))).sort().map((c) => ({ value: c, label: c }))}
          companyOptions={(data?.companies ?? []).map((c) => ({ value: c.id, label: c.name }))}
          onApply={(v) => url.set(v)}
        />
      </div>
      <ActiveFilters chips={activeChips} onClearAll={clearFilters} />
    </div>
  );

  const total = data?.contacts.length ?? 0;
  const viewCounts = useMemo<Record<string, number>>(() => {
    if (!data) return {} as Record<string, number>;
    return {
      all: data.contacts.length,
      mine: data.contacts.filter((c) => c.ownerId === me.id).length,
      new: data.contacts.filter((c) => now - Date.parse(c.createdAt) <= 7 * DAY).length,
      hot: data.contacts.filter((c) => c.tags.includes("Hot")).length,
    };
  }, [data, me.id, now]);

  return (
    <div className="min-w-0">
      <PageHeader
        title="Contacts"
        titleSuffix={data ? <span className="text-body-sm text-text-secondary tabular">{formatCount(total)} contacts</span> : null}
        actions={
          <>
            <Button variant="secondary" icon={<Upload strokeWidth={1.5} aria-hidden="true" />} onClick={() => setImportOpen(true)}>
              Import
            </Button>
            <Button variant="secondary" icon={<Download strokeWidth={1.5} aria-hidden="true" />} onClick={() => exportRows(filtered)} disabled={!filtered.length}>
              Export
            </Button>
            <Button variant="primary" className="max-sm:hidden" icon={<Plus strokeWidth={1.5} aria-hidden="true" />} onClick={() => openCreate("contact")}>
              New contact
            </Button>
          </>
        }
      />
      <MobileFab label="New contact" icon={<Plus strokeWidth={1.5} aria-hidden="true" />} onClick={() => openCreate("contact")} />

      <Tabs
        value={view}
        onValueChange={(v) => {
          const saved = savedViews.find((s) => s.id === v);
          if (saved) router.replace(`/contacts?${saved.query}&view=${saved.id}`, { scroll: false });
          else url.set({ view: v === "all" ? null : v });
        }}
        className="mb-4"
      >
        <TabsList aria-label="Saved views">
          {BUILT_IN_VIEWS.map((v) => (
            <TabsTrigger key={v.id} value={v.id} count={data ? viewCounts[v.id] : undefined}>
              {v.label}
            </TabsTrigger>
          ))}
          {savedViews.map((v) => (
            <TabsTrigger key={v.id} value={v.id}>
              {v.label}
            </TabsTrigger>
          ))}
          <Button variant="ghost" size="sm" className="my-1 shrink-0" icon={<BookmarkPlus strokeWidth={1.5} aria-hidden="true" />} onClick={() => setSaveViewOpen(true)}>
            Save view
          </Button>
        </TabsList>
      </Tabs>

      <Card>
        {q.status === "error" ? (
          <ErrorState thing="contacts" module="Contacts" error={q.error} onRetry={q.retry} />
        ) : q.status === "loading" || !data ? (
          <SkeletonGroup visible={q.showSkeleton} label="Loading contacts">
            <TableSkeleton rows={8} columns={viewport === "mobile" ? 2 : 7} selectable />
          </SkeletonGroup>
        ) : total === 0 ? (
          <EmptyState
            icon={Users}
            title="No contacts yet"
            description="Import a CSV or add your first contact."
            action={
              <Button variant="primary" icon={<Upload strokeWidth={1.5} aria-hidden="true" />} onClick={() => setImportOpen(true)}>
                Import contacts
              </Button>
            }
            secondary={
              <Button variant="link" size="sm" onClick={() => openCreate("contact")}>
                Add a contact
              </Button>
            }
          />
        ) : (
          <DataTable
            data={filtered}
            columns={columns}
            getRowId={(c) => c.id}
            caption="Contacts"
            selectable
            onRowClick={(c) => router.push(`/contacts/${c.id}`)}
            rowActions={rowActions}
            rowActionsLabel={(c) => `Actions for ${c.name}`}
            bulkActions={bulkActions}
            toolbar={toolbar}
            density={density}
            columnVisibility={visibility}
            columnOrder={order}
            initialSorting={[{ id: "lastActivity", desc: true }]}
            resetKey={filterKey}
            isMobile={viewport === "mobile"}
            mobileCard={(c) => (
              <MobileRowCard href={`/contacts/${c.id}`} leading={<Avatar name={c.name} size={40} decorative />} primary={c.name} secondary={c.companyName ?? c.email} value={<ContactStatusBadge status={c.status} />} />
            )}
            empty={<FilteredEmpty query={search || undefined} onClear={() => url.set({ q: null, status: null, owner: null, source: null, activity: null, tags: null, city: null, company: null, created: null, view: null })} />}
          />
        )}
      </Card>

      <ImportContactsModal open={importOpen} onOpenChange={setImportOpen} />
      <ConfirmDialog
        open={!!toDelete}
        onOpenChange={(o) => !o && setToDelete(null)}
        title={toDelete && toDelete.length === 1 ? `Delete ${toDelete[0].name}?` : `Delete ${formatCount(toDelete?.length ?? 0)} contacts?`}
        body="This can’t be undone. Their activity history, notes and documents will be removed too."
        confirmLabel={toDelete && toDelete.length === 1 ? "Delete contact" : "Delete contacts"}
        onConfirm={confirmDelete}
        loading={deleting}
      />
      <Modal
        open={saveViewOpen}
        onOpenChange={setSaveViewOpen}
        title="Save view"
        description="Saves the current search and filters as a tab."
        size="md"
        footer={
          <>
            <Button variant="secondary" onClick={() => setSaveViewOpen(false)}>
              Cancel
            </Button>
            <Button
              variant="primary"
              disabled={!viewName.trim()}
              onClick={() => {
                const params = new URLSearchParams(url.params.toString());
                params.delete("view");
                const id = `v${Date.now()}`;
                setSavedViews([...savedViews, { id, label: viewName.trim(), query: params.toString() }]);
                setViewName("");
                setSaveViewOpen(false);
                url.set({ view: id });
                toast.success("View saved", { description: viewName.trim() });
              }}
            >
              Save view
            </Button>
          </>
        }
      >
        <Field label="View name" required>
          <Input value={viewName} onChange={(e) => setViewName(e.target.value)} placeholder="e.g. Pune customers" autoFocus />
        </Field>
      </Modal>
    </div>
  );
}

function Truncate({ text }: { text: string | null }) {
  if (!text) return <span className="text-text-secondary">{MISSING}</span>;
  return (
    <Tooltip content={text}>
      <span className="block truncate" title={text}>
        {text}
      </span>
    </Tooltip>
  );
}

function MoreFilters({
  cities,
  companies,
  created,
  cityOptions,
  companyOptions,
  onApply,
}: {
  cities: string[];
  companies: string[];
  created: string | null;
  cityOptions: { value: string; label: string }[];
  companyOptions: { value: string; label: string }[];
  onApply: (v: Record<string, string | string[] | null>) => void;
}) {
  const [draft, setDraft] = useState({ city: cities, company: companies, created });
  const active = (cities.length ? 1 : 0) + (companies.length ? 1 : 0) + (created ? 1 : 0);
  return (
    <FilterDrawer activeCount={active} onApply={() => onApply(draft)} onReset={() => setDraft({ city: [], company: [], created: null })}>
      <FilterGroup title="Location">
        <Field label="City">
          <MultiSelect values={draft.city} onChange={(v) => setDraft((d) => ({ ...d, city: v }))} options={cityOptions} placeholder="Any city" />
        </Field>
      </FilterGroup>
      <FilterGroup title="Company">
        <Field label="Company">
          <MultiSelect values={draft.company} onChange={(v) => setDraft((d) => ({ ...d, company: v }))} options={companyOptions} placeholder="Any company" />
        </Field>
      </FilterGroup>
      <FilterGroup title="Dates">
        <Field label="Created">
          <Select value={draft.created} onChange={(v) => setDraft((d) => ({ ...d, created: v }))} options={CREATED_OPTIONS} placeholder="Any time" />
        </Field>
      </FilterGroup>
    </FilterDrawer>
  );
}

