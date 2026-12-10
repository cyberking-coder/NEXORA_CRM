"use client";

import {
  Building2,
  ChevronDown,
  Ellipsis,
  FileText,
  History,
  LifeBuoy,
  Mail,
  MessageCircle,
  Merge,
  NotebookPen,
  Pencil,
  Phone,
  Plus,
  Receipt,
  RefreshCw,
  Sparkles,
  Trash2,
  Upload,
} from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useMemo, useRef, useState } from "react";
import {
  companyOptions,
  deleteContacts,
  getContact,
  regenerateSummary,
  restoreContacts,
  updateContact,
  uploadDocuments,
  type ContactDetail,
  type ContactPatch,
} from "@/lib/api";
import { formatDate, formatFileSize, formatIdentifier, formatINR, formatINRCompact, formatPhone, MISSING, phoneHref, whatsappHref } from "@/lib/format";
import { isEmail, isIndianMobile } from "@/lib/form";
import { useQuery, useViewport } from "@/lib/hooks";
import { COMMUNICATION_TYPES, CONTACT_STATUSES, DEAL_STAGE_LABEL, LEAD_SOURCES, type ActivityType, type ContactStatus } from "@/lib/types";
import { cn } from "@/lib/utils";
import { useCreate } from "@/components/forms/create-provider";
import { pushRecent } from "@/components/shell/command-palette";
import { MobileFab } from "@/components/shell/topbar";
import { ACTIVITY_META, ActivityTimeline, TimelineSkeleton } from "@/components/ui/activity-timeline";
import { Avatar, CompanyMark } from "@/components/ui/avatar";
import { Badge, ContactStatusBadge, InvoiceStatusBadge, PriorityBadge } from "@/components/ui/badge";
import { Button, IconButton } from "@/components/ui/button";
import { Card, CardBody, CardHeader } from "@/components/ui/card";
import { ConfirmDialog, Modal } from "@/components/ui/dialog";
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from "@/components/ui/dropdown-menu";
import { Field, Input } from "@/components/ui/field";
import { PageHeader } from "@/components/ui/page-header";
import { RelativeTime } from "@/components/ui/relative-time";
import { Select } from "@/components/ui/select";
import { Skeleton, SkeletonGroup } from "@/components/ui/skeleton";
import { EmptyState, ErrorState } from "@/components/ui/states";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { toast } from "@/components/ui/toast";
import { Composer } from "./composer";
import { InlineField } from "./inline-field";

export function ContactDetailView({ id }: { id: string }) {
  const q = useQuery(`contact:${id}`, () => getContact(id));
  const viewport = useViewport();

  useEffect(() => {
    if (q.data) pushRecent({ href: `/contacts/${id}`, label: q.data.contact.name, kind: "contact" });
  }, [q.data, id]);

  if (q.status === "error") {
    const notFound = q.error?.code === "not_found";
    return (
      <div className="mx-auto max-w-content">
        <PageHeader breadcrumb={[{ label: "Contacts", href: "/contacts" }, { label: notFound ? "Not found" : "Contact" }]} title={notFound ? "Contact not found" : "Contact"} />
        <Card>
          {notFound ? (
            <EmptyState
              icon={Building2}
              title="This contact doesn’t exist"
              description="It may have been deleted or merged."
              action={
                <Button variant="primary" asChild>
                  <Link href="/contacts">Back to contacts</Link>
                </Button>
              }
            />
          ) : (
            <ErrorState thing="this contact" module="Contacts" error={q.error} onRetry={q.retry} />
          )}
        </Card>
      </div>
    );
  }
  if (q.status === "loading" || !q.data) return <DetailSkeleton visible={q.showSkeleton} />;
  return <Detail data={q.data} stacked={viewport === "mobile" || viewport === "tablet"} />;
}

function DetailSkeleton({ visible }: { visible: boolean }) {
  return (
    <SkeletonGroup visible={visible} label="Loading contact" className="mx-auto max-w-content">
      <Skeleton className="mb-6 h-4 w-40" />
      <Card>
        <CardBody className="flex items-center gap-4">
          <Skeleton className="size-14 rounded-full" />
          <div className="flex flex-1 flex-col gap-2">
            <Skeleton className="h-6 w-56" />
            <Skeleton className="h-3 w-72" />
          </div>
        </CardBody>
      </Card>
      <div className="mt-4 grid gap-4 lg:grid-cols-[320px_minmax(0,1fr)] xl:grid-cols-[360px_minmax(0,1fr)]">
        <Card>
          <CardBody className="flex flex-col gap-4">
            {[0, 1, 2, 3, 4, 5].map((i) => (
              <Skeleton key={i} className="h-4 w-full" />
            ))}
          </CardBody>
        </Card>
        <Card>
          <CardBody>
            <TimelineSkeleton rows={5} />
          </CardBody>
        </Card>
      </div>
    </SkeletonGroup>
  );
}

function Detail({ data, stacked }: { data: ContactDetail; stacked: boolean }) {
  const router = useRouter();
  const openCreate = useCreate();
  const { contact: c, company } = data;
  const [tab, setTab] = useState("activity");
  const [editOpen, setEditOpen] = useState(false);
  const [mergeOpen, setMergeOpen] = useState(false);
  const [deleteOpen, setDeleteOpen] = useState(false);
  const [deleting, setDeleting] = useState(false);
  const [detailsOpen, setDetailsOpen] = useState(false);
  const [regenerating, setRegenerating] = useState(false);

  const save = async (patch: ContactPatch, label: string) => {
    try {
      await updateContact(c.id, patch);
      toast.success(`${label} updated`);
    } catch (e) {
      console.error(e);
      toast.error(`Couldn’t update ${label.toLowerCase()}`);
      throw e;
    }
  };

  const logActivity = () => {
    setTab("activity");
    requestAnimationFrame(() => {
      const el = document.getElementById(`composer-activity-${c.id}`);
      el?.scrollIntoView({ block: "center", behavior: "smooth" });
      el?.focus();
    });
  };

  const remove = async () => {
    setDeleting(true);
    try {
      const removed = await deleteContacts([c.id]);
      toast.success(`Deleted ${c.name}`, { onUndo: () => restoreContacts(removed).then(() => router.push(`/contacts/${c.id}`)).catch(console.error) });
      router.push("/contacts");
    } catch (e) {
      console.error(e);
      toast.error("Couldn’t delete the contact", { onRetry: remove });
      setDeleting(false);
    }
  };

  const counts = useMemo(() => {
    const comms = data.activities.filter((a) => COMMUNICATION_TYPES.includes(a.type));
    const notes = data.activities.filter((a) => a.type === "note");
    return { activity: data.activities.length, comms, notes };
  }, [data.activities]);

  const subtitle = [c.jobTitle, c.companyName].filter(Boolean).join(", ");

  const details = (
    <dl className="divide-y divide-divider">
      <InlineField label="Email" value={c.email} display={c.email} type="email" inputMode="email" validate={(v) => (!v.trim() ? "Required. Enter an email address." : !isEmail(v) ? "Enter an email like name@company.in." : null)} onSave={(v) => save({ email: v.trim() }, "Email")} />
      <InlineField
        label="Phone"
        value={c.phone}
        prefix="+91"
        display={c.phone ? <span className="tabular">{formatPhone(c.phone)}</span> : <span className="text-text-secondary">{MISSING}</span>}
        type="tel"
        inputMode="tel"
        validate={(v) => (v.trim() && !isIndianMobile(v) ? "Enter a 10-digit mobile number." : null)}
        onSave={(v) => save({ phone: v.replace(/\D/g, "").slice(-10) }, "Phone")}
      />
      <InlineField label="Lead source" value={c.leadSource} display={c.leadSource} type="select" options={LEAD_SOURCES.map((s) => ({ value: s, label: s }))} onSave={(v) => save({ leadSource: v as ContactDetail["contact"]["leadSource"] }, "Lead source")} />
      <InlineField
        label="Owner"
        value={c.ownerId}
        display={
          <span className="flex items-center gap-2">
            <Avatar name={c.ownerName} size={24} decorative />
            {c.ownerName}
          </span>
        }
        type="select"
        options={data.team.filter((m) => m.role !== "Accountant").map((m) => ({ value: m.id, label: m.name }))}
        onSave={(v) => save({ ownerId: v }, "Owner")}
      />
      <InlineField label="Status" value={c.status} display={<ContactStatusBadge status={c.status} />} type="select" options={CONTACT_STATUSES.map((s) => ({ value: s, label: s }))} onSave={(v) => save({ status: v as ContactStatus }, "Status")} />
      <InlineField label="City" value={c.city ?? ""} display={c.city ?? <span className="text-text-secondary">{MISSING}</span>} onSave={(v) => save({ city: v.trim() || null }, "City")} />
      <InlineField
        label="Tags"
        value={c.tags.join(", ")}
        display={
          c.tags.length ? (
            <span className="flex flex-wrap gap-1">
              {c.tags.map((t) => (
                <Badge key={t} tone="neutral">
                  {t}
                </Badge>
              ))}
            </span>
          ) : (
            <span className="text-text-secondary">{MISSING}</span>
          )
        }
        onSave={(v) =>
          save(
            {
              tags: v
                .split(",")
                .map((t) => t.trim())
                .filter(Boolean),
            },
            "Tags",
          )
        }
      />
      <InlineField label="Created" readOnly value="" display={<span className="tabular">{formatDate(c.createdAt)}</span>} onSave={async () => {}} />
    </dl>
  );

  const leftColumn = (
    <div className="flex min-w-0 flex-col gap-4">
      {stacked ? (
        <Card>
          <button
            type="button"
            className="flex w-full items-center justify-between px-4 py-4 text-left"
            aria-expanded={detailsOpen}
            aria-controls="contact-details-panel"
            onClick={() => setDetailsOpen((o) => !o)}
          >
            <h2 className="text-h2">Details</h2>
            <ChevronDown className={cn("size-5 text-text-secondary transition-transform duration-fast", detailsOpen && "rotate-180")} strokeWidth={1.5} aria-hidden="true" />
          </button>
          {detailsOpen && (
            <div id="contact-details-panel" className="px-4 pb-4">
              {details}
            </div>
          )}
        </Card>
      ) : (
        <Card>
          <CardHeader title="Contact details" />
          <CardBody className="pt-2">{details}</CardBody>
        </Card>
      )}

      <Card>
        <CardHeader title="Company" />
        <CardBody>
          {company ? (
            <div className="flex items-start gap-3">
              <CompanyMark name={company.name} />
              <div className="min-w-0">
                <Link href={`/companies?highlight=${company.id}`} className="block truncate text-body font-medium text-text-primary hover:text-primary-600 hover:underline">
                  {company.name}
                </Link>
                <p className="mt-0.5 text-body-sm text-text-secondary">
                  {company.industry} · {company.size}
                </p>
                <p className="mt-0.5 text-body-sm text-text-secondary">
                  {company.city}, {company.state} · <span className="whitespace-nowrap">GSTIN {formatIdentifier(company.gstin)}</span>
                </p>
              </div>
            </div>
          ) : (
            <p className="text-body-sm text-text-secondary">No company linked.</p>
          )}
        </CardBody>
      </Card>

      <Card>
        <CardHeader
          title="Deals"
          actions={
            data.deals.length > 0 ? (
              <Button variant="link" size="sm" asChild>
                <Link href="/pipeline">Open board</Link>
              </Button>
            ) : undefined
          }
        />
        <CardBody className="pt-3">
          {data.deals.length === 0 ? (
            <div className="flex flex-col items-start gap-2">
              <p className="text-body-sm text-text-secondary">No deals yet.</p>
              <Button variant="secondary" size="sm" icon={<Plus strokeWidth={1.5} aria-hidden="true" />} onClick={() => openCreate("deal", { contactId: c.id })}>
                Add deal
              </Button>
            </div>
          ) : (
            <ul className="flex flex-col divide-y divide-divider">
              {data.deals.map((d) => (
                <li key={d.id} className="py-3 first:pt-0 last:pb-0">
                  <Link href={`/pipeline?deal=${d.id}`} className="group block rounded-sm">
                    <div className="flex items-start justify-between gap-3">
                      <span className="min-w-0 truncate text-body font-medium text-text-primary group-hover:text-primary-600 group-hover:underline">{d.name}</span>
                      <span className="shrink-0 text-body font-semibold tabular">{formatINRCompact(d.value)}</span>
                    </div>
                    <div className="mt-1 flex items-center justify-between gap-3 text-caption font-medium text-text-secondary">
                      <span>{DEAL_STAGE_LABEL[d.stage]}</span>
                      <span className="tabular">Close {formatDate(d.closeDate)}</span>
                    </div>
                  </Link>
                </li>
              ))}
            </ul>
          )}
        </CardBody>
      </Card>

      <Card>
        <CardHeader title="Owner and followers" />
        <CardBody className="flex flex-col gap-3">
          {data.owner && (
            <div className="flex items-center gap-3">
              <Avatar name={data.owner.name} size={32} />
              <div className="min-w-0">
                <p className="truncate text-body font-medium">{data.owner.name}</p>
                <p className="text-caption font-medium text-text-secondary">{data.owner.role === "Owner" ? "Owner" : `Owner · ${data.owner.role}`}</p>
              </div>
            </div>
          )}
          {data.followers.map((f) => (
            <div key={f.id} className="flex items-center gap-3">
              <Avatar name={f.name} size={32} />
              <div className="min-w-0">
                <p className="truncate text-body font-medium">{f.name}</p>
                <p className="text-caption font-medium text-text-secondary">Follower</p>
              </div>
            </div>
          ))}
          {data.followers.length === 0 && <p className="text-body-sm text-text-secondary">No followers.</p>}
        </CardBody>
      </Card>
    </div>
  );

  return (
    <div className="mx-auto max-w-content">
      <nav aria-label="Breadcrumb" className="mb-4">
        <ol className="flex items-center gap-1 text-body-sm text-text-secondary">
          <li>
            <Link href="/contacts" className="rounded-sm hover:text-text-primary hover:underline">
              Contacts
            </Link>
          </li>
          <li aria-hidden="true">/</li>
          <li aria-current="page" className="truncate text-text-primary">
            {c.name}
          </li>
        </ol>
      </nav>

      {/* Profile header */}
      <Card className="mb-4">
        <CardBody className="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
          <div className="flex min-w-0 items-center gap-4">
            <Avatar name={c.name} size={56} />
            <div className="min-w-0">
              <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                <h1 className="truncate text-h1 text-text-primary">{c.name}</h1>
                <ContactStatusBadge status={c.status} />
              </div>
              {subtitle && <p className="mt-0.5 truncate text-body text-text-secondary">{subtitle}</p>}
              <p className="mt-0.5 text-body-sm text-text-secondary">
                {c.lastActivityAt ? (
                  <>
                    Last activity <RelativeTime value={c.lastActivityAt} />
                  </>
                ) : (
                  "No activity yet"
                )}
              </p>
            </div>
          </div>
          <div className="flex flex-wrap items-center gap-2">
            {c.phone ? (
              <>
                <Button variant="secondary" asChild>
                  <a href={phoneHref(c.phone)}>
                    <Phone strokeWidth={1.5} aria-hidden="true" />
                    Call
                  </a>
                </Button>
                <Button variant="secondary" asChild>
                  <a href={whatsappHref(c.phone)} target="_blank" rel="noreferrer">
                    <MessageCircle strokeWidth={1.5} aria-hidden="true" />
                    WhatsApp
                  </a>
                </Button>
              </>
            ) : null}
            <Button variant="secondary" asChild>
              <a href={`mailto:${c.email}`}>
                <Mail strokeWidth={1.5} aria-hidden="true" />
                Email
              </a>
            </Button>
            <Button variant="secondary" icon={<NotebookPen strokeWidth={1.5} aria-hidden="true" />} onClick={logActivity}>
              Log activity
            </Button>
            <Button variant="primary" className="max-sm:hidden" icon={<Plus strokeWidth={1.5} aria-hidden="true" />} onClick={() => openCreate("deal", { contactId: c.id })}>
              New deal
            </Button>
            <DropdownMenu>
              <DropdownMenuTrigger asChild>
                <IconButton label="More actions" variant="secondary" icon={<Ellipsis strokeWidth={1.5} aria-hidden="true" />} />
              </DropdownMenuTrigger>
              <DropdownMenuContent>
                <DropdownMenuItem icon={<Pencil aria-hidden />} onSelect={() => setEditOpen(true)}>
                  Edit
                </DropdownMenuItem>
                <DropdownMenuItem icon={<Merge aria-hidden />} onSelect={() => setMergeOpen(true)}>
                  Merge duplicates
                </DropdownMenuItem>
                <DropdownMenuSeparator />
                <DropdownMenuItem icon={<Trash2 aria-hidden />} destructive onSelect={() => setDeleteOpen(true)}>
                  Delete
                </DropdownMenuItem>
              </DropdownMenuContent>
            </DropdownMenu>
          </div>
        </CardBody>
      </Card>
      <MobileFab label="New deal" icon={<Plus strokeWidth={1.5} aria-hidden="true" />} onClick={() => openCreate("deal", { contactId: c.id })} />

      <div className={cn("grid gap-4", !stacked && "lg:grid-cols-[320px_minmax(0,1fr)] xl:grid-cols-[360px_minmax(0,1fr)]")}>
        {leftColumn}

        <div className="flex min-w-0 flex-col gap-4">
          {c.aiSummary && (
            <section aria-label="AI summary" className="flex items-start gap-3 rounded-lg bg-primary-50 p-4">
              <Sparkles className="mt-0.5 size-4 shrink-0 text-primary-800" strokeWidth={1.5} aria-hidden="true" />
              <p className="prose-width flex-1 text-body-sm leading-5 text-primary-800" aria-live="polite">
                {c.aiSummary}
              </p>
              <Button
                variant="ghost"
                size="sm"
                className="shrink-0 text-primary-800 hover:bg-primary-100 hover:text-primary-800"
                loading={regenerating}
                icon={<RefreshCw strokeWidth={1.5} aria-hidden="true" />}
                onClick={async () => {
                  setRegenerating(true);
                  try {
                    await regenerateSummary(c.id);
                  } catch (e) {
                    console.error(e);
                    toast.error("Couldn’t regenerate the summary");
                  } finally {
                    setRegenerating(false);
                  }
                }}
              >
                Regenerate
              </Button>
            </section>
          )}

          <Card className="min-w-0">
            <Tabs value={tab} onValueChange={setTab}>
              <div className="px-4 pt-2 sm:px-5">
                <TabsList aria-label="Contact records">
                  <TabsTrigger value="activity" count={counts.activity}>
                    Activity
                  </TabsTrigger>
                  <TabsTrigger value="comms" count={counts.comms.length}>
                    Communications
                  </TabsTrigger>
                  <TabsTrigger value="notes" count={counts.notes.length}>
                    Notes
                  </TabsTrigger>
                  <TabsTrigger value="documents" count={data.documents.length}>
                    Documents
                  </TabsTrigger>
                  <TabsTrigger value="invoices" count={data.invoices.length}>
                    Invoices
                  </TabsTrigger>
                  <TabsTrigger value="tickets" count={data.tickets.length}>
                    Support tickets
                  </TabsTrigger>
                </TabsList>
              </div>
              <div className="p-4 sm:p-5">
                <TabsContent value="activity" className="flex flex-col gap-4">
                  <Composer contactId={c.id} textareaId={`composer-activity-${c.id}`} />
                  <FilteredTimeline items={data.activities} emptyTitle="No activity yet" emptyText="Calls, emails and notes will appear here." />
                </TabsContent>
                <TabsContent value="comms">
                  <FilteredTimeline items={counts.comms} types={COMMUNICATION_TYPES} emptyTitle="No communications yet" emptyText="Emails, WhatsApp messages, calls and SMS will appear here." />
                </TabsContent>
                <TabsContent value="notes" className="flex flex-col gap-4">
                  <Composer contactId={c.id} lockType defaultType="note" textareaId={`composer-notes-${c.id}`} />
                  {counts.notes.length === 0 ? <EmptyState compact icon={NotebookPen} title="No notes yet" description="Notes you write about this contact will appear here." /> : <ActivityTimeline items={counts.notes} />}
                </TabsContent>
                <TabsContent value="documents">
                  <Documents contactId={c.id} docs={data.documents} />
                </TabsContent>
                <TabsContent value="invoices">
                  <InvoicesTab data={data} />
                </TabsContent>
                <TabsContent value="tickets">
                  <TicketsTab data={data} />
                </TabsContent>
              </div>
            </Tabs>
          </Card>
        </div>
      </div>

      <EditContactModal open={editOpen} onOpenChange={setEditOpen} data={data} />
      <MergeModal open={mergeOpen} onOpenChange={setMergeOpen} name={c.name} />
      <ConfirmDialog
        open={deleteOpen}
        onOpenChange={setDeleteOpen}
        title={`Delete ${c.name}?`}
        body="This can’t be undone. Their activity history, notes and documents will be removed too."
        confirmLabel="Delete contact"
        loading={deleting}
        onConfirm={remove}
      />
    </div>
  );
}

function FilteredTimeline({ items, types, emptyTitle, emptyText }: { items: ContactDetail["activities"]; types?: ActivityType[]; emptyTitle: string; emptyText: string }) {
  const [filter, setFilter] = useState<ActivityType | "all">("all");
  const available = types ?? (Array.from(new Set(items.map((i) => i.type))) as ActivityType[]);
  const shown = filter === "all" ? items : items.filter((i) => i.type === filter);
  if (items.length === 0) return <EmptyState compact icon={History} title={emptyTitle} description={emptyText} />;
  return (
    <div>
      <div className="mb-4 flex flex-wrap gap-2" role="group" aria-label="Filter by type">
        {(["all", ...available] as const).map((t) => (
          <button
            key={t}
            type="button"
            aria-pressed={filter === t}
            onClick={() => setFilter(t)}
            className={cn(
              "inline-flex h-8 items-center rounded-full border px-3 text-body-sm font-medium transition-colors duration-fast coarse:h-11",
              filter === t ? "border-primary-200 bg-primary-50 text-primary-800" : "border-border text-text-secondary hover:border-border-strong hover:text-text-primary",
            )}
          >
            {t === "all" ? "All" : ACTIVITY_META[t].label}
          </button>
        ))}
      </div>
      {shown.length === 0 ? <p className="py-6 text-center text-body-sm text-text-secondary">No {filter === "all" ? "" : ACTIVITY_META[filter].label.toLowerCase()} activity yet.</p> : <ActivityTimeline items={shown} />}
    </div>
  );
}

function Documents({ contactId, docs }: { contactId: string; docs: ContactDetail["documents"] }) {
  const [dragging, setDragging] = useState(false);
  const [uploading, setUploading] = useState(false);
  const input = useRef<HTMLInputElement>(null);
  const upload = async (files: FileList | File[]) => {
    const list = Array.from(files);
    if (!list.length) return;
    setUploading(true);
    try {
      await uploadDocuments(
        contactId,
        list.map((f) => ({ name: f.name, size: f.size })),
      );
      toast.success(list.length === 1 ? `Uploaded ${list[0].name}` : `Uploaded ${list.length} files`);
    } catch (e) {
      console.error(e);
      toast.error("Couldn’t upload", { onRetry: () => upload(list) });
    } finally {
      setUploading(false);
    }
  };
  return (
    <div className="flex flex-col gap-4">
      <div
        onDragOver={(e) => {
          e.preventDefault();
          setDragging(true);
        }}
        onDragLeave={() => setDragging(false)}
        onDrop={(e) => {
          e.preventDefault();
          setDragging(false);
          upload(e.dataTransfer.files);
        }}
        className={cn("flex flex-col items-center gap-2 rounded-md border-2 border-dashed px-4 py-6 text-center transition-colors duration-fast", dragging ? "border-primary-300 bg-primary-50" : "border-border-strong")}
      >
        <Upload className="size-6 text-text-secondary" strokeWidth={1.5} aria-hidden="true" />
        <p className="text-body-sm text-text-secondary">Drag files here to upload, or</p>
        <Button variant="secondary" size="sm" loading={uploading} onClick={() => input.current?.click()}>
          Choose files
        </Button>
        <input ref={input} type="file" multiple className="sr-only" tabIndex={-1} aria-hidden="true" onChange={(e) => e.target.files && upload(e.target.files)} />
      </div>
      {docs.length === 0 ? (
        <EmptyState compact icon={FileText} title="No documents yet" description="Quotations, contracts and GST certificates will appear here." />
      ) : (
        <ul className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
          {docs.map((d) => (
            <li key={d.id} className="flex items-start gap-3 rounded-md border border-border p-3">
              <span className="inline-flex size-10 shrink-0 items-center justify-center rounded-md bg-neutral-bg text-neutral-fg" aria-hidden="true">
                <FileText className="size-5" strokeWidth={1.5} />
              </span>
              <div className="min-w-0 flex-1">
                <p className="truncate text-body font-medium" title={d.name}>
                  {d.name}
                </p>
                <p className="mt-0.5 text-caption font-medium text-text-secondary tabular">
                  {formatFileSize(d.size)} · {d.uploadedByName}
                </p>
                <p className="text-caption font-medium text-text-secondary tabular">{formatDate(d.at)}</p>
              </div>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

function InvoicesTab({ data }: { data: ContactDetail }) {
  const openCreate = useCreate();
  const action = (
    <Button variant="secondary" size="sm" icon={<Plus strokeWidth={1.5} aria-hidden="true" />} onClick={() => openCreate("invoice", { contactId: data.contact.id })}>
      Create invoice
    </Button>
  );
  if (data.invoices.length === 0) return <EmptyState compact icon={Receipt} title="No invoices yet" description="Create and send your first GST invoice." action={action} />;
  return (
    <div className="flex flex-col gap-3">
      <div className="flex justify-end">{action}</div>
      <div className="relative overflow-x-auto scrollbar-thin">
        <table className="w-full min-w-[560px] text-body-sm">
          <caption className="sr-only">Invoices for {data.contact.name}</caption>
          <thead>
            <tr className="text-caption text-text-secondary">
              <th scope="col" className="h-10 border-b border-border pr-3 text-left font-medium">Invoice</th>
              <th scope="col" className="h-10 border-b border-border px-3 text-left font-medium">Date</th>
              <th scope="col" className="h-10 border-b border-border px-3 text-right font-medium">Amount</th>
              <th scope="col" className="h-10 border-b border-border px-3 text-right font-medium">Balance</th>
              <th scope="col" className="h-10 border-b border-border pl-3 text-left font-medium">Status</th>
            </tr>
          </thead>
          <tbody>
            {data.invoices.map((i) => (
              <tr key={i.id} className="hover:bg-subtle">
                <td className="h-12 border-b border-divider pr-3">
                  <Link href={`/finance?invoice=${i.id}`} className="whitespace-nowrap font-medium hover:text-primary-600 hover:underline">
                    {formatIdentifier(i.number)}
                  </Link>
                </td>
                <td className="h-12 whitespace-nowrap border-b border-divider px-3 tabular">{formatDate(i.issueDate)}</td>
                <td className="h-12 border-b border-divider px-3 text-right tabular">{formatINR(i.total, { paise: true })}</td>
                <td className="h-12 border-b border-divider px-3 text-right tabular">{formatINR(i.balance, { paise: true })}</td>
                <td className="h-12 border-b border-divider pl-3">
                  <InvoiceStatusBadge status={i.displayStatus} />
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </div>
  );
}

function TicketsTab({ data }: { data: ContactDetail }) {
  if (data.tickets.length === 0) return <EmptyState compact icon={LifeBuoy} title="No support tickets" description="Tickets raised by this contact will appear here." />;
  return (
    <ul className="flex flex-col divide-y divide-divider">
      {data.tickets.map((t) => (
        <li key={t.id} className="flex flex-col gap-1 py-3 first:pt-0 sm:flex-row sm:items-center sm:gap-4">
          <span className="w-24 shrink-0 whitespace-nowrap text-body-sm font-medium text-text-secondary">{formatIdentifier(t.number)}</span>
          <span className="min-w-0 flex-1 truncate text-body font-medium" title={t.subject}>
            {t.subject}
          </span>
          <span className="flex shrink-0 items-center gap-2">
            <PriorityBadge priority={t.priority} />
            <Badge tone={t.status === "Resolved" ? "success" : t.status === "Pending" ? "warning" : "info"} dot>
              {t.status}
            </Badge>
            <span className="w-28 text-right text-caption font-medium text-text-secondary">
              <RelativeTime value={t.updatedAt} />
            </span>
          </span>
        </li>
      ))}
    </ul>
  );
}

function EditContactModal({ open, onOpenChange, data }: { open: boolean; onOpenChange: (o: boolean) => void; data: ContactDetail }) {
  const [name, setName] = useState(data.contact.name);
  const [jobTitle, setJobTitle] = useState(data.contact.jobTitle ?? "");
  const [companyId, setCompanyId] = useState(data.contact.companyId ?? "");
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);
  useEffect(() => {
    if (open) {
      setName(data.contact.name);
      setJobTitle(data.contact.jobTitle ?? "");
      setCompanyId(data.contact.companyId ?? "");
      setError(null);
    }
  }, [open, data.contact]);
  const submit = async () => {
    if (!name.trim()) {
      setError("Required. Enter a name.");
      return;
    }
    setSaving(true);
    try {
      await updateContact(data.contact.id, { name: name.trim(), jobTitle: jobTitle.trim() || null, companyId: companyId || null });
      toast.success("Contact updated");
      onOpenChange(false);
    } catch (e) {
      console.error(e);
      toast.error("Couldn’t save the contact", { description: "Your changes are still in the form." });
    } finally {
      setSaving(false);
    }
  };
  return (
    <Modal
      open={open}
      onOpenChange={onOpenChange}
      title="Edit contact"
      footer={
        <>
          <Button variant="secondary" onClick={() => onOpenChange(false)} disabled={saving}>
            Cancel
          </Button>
          <Button variant="primary" onClick={submit} loading={saving}>
            Save changes
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-4">
        <Field label="Name" required error={error}>
          <Input value={name} autoComplete="name" onChange={(e) => setName(e.target.value)} onBlur={() => setError(name.trim() ? null : "Required. Enter a name.")} />
        </Field>
        <Field label="Job title">
          <Input value={jobTitle} autoComplete="organization-title" onChange={(e) => setJobTitle(e.target.value)} />
        </Field>
        <Field label="Company">
          <Select value={companyId || null} onChange={setCompanyId} placeholder="Select a company" options={companyOptions().map((c) => ({ value: c.id, label: c.name }))} />
        </Field>
      </div>
    </Modal>
  );
}

function MergeModal({ open, onOpenChange, name }: { open: boolean; onOpenChange: (o: boolean) => void; name: string }) {
  return (
    <Modal
      open={open}
      onOpenChange={onOpenChange}
      title="Merge duplicates"
      footer={
        <Button variant="secondary" onClick={() => onOpenChange(false)}>
          Close
        </Button>
      }
    >
      <EmptyState compact icon={Merge} title="No likely duplicates" description={`We didn’t find other contacts that match ${name}’s email or phone number.`} />
    </Modal>
  );
}

