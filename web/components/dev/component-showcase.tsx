"use client";

import { Download, Mail, Plus, Users } from "lucide-react";
import { useState, type ReactNode } from "react";
import { ActivityTimeline, TimelineSkeleton } from "@/components/ui/activity-timeline";
import { Avatar, CompanyMark } from "@/components/ui/avatar";
import { Badge, ContactStatusBadge, CountPill, InvoiceStatusBadge, PriorityBadge } from "@/components/ui/badge";
import { Button, IconButton } from "@/components/ui/button";
import { Card, CardBody, CardHeader } from "@/components/ui/card";
import { ChartSkeleton } from "@/components/ui/chart-card";
import { Checkbox } from "@/components/ui/checkbox";
import { TableSkeleton } from "@/components/ui/data-table";
import { ConfirmDialog, Modal } from "@/components/ui/dialog";
import { Drawer } from "@/components/ui/drawer";
import { ErrorSummary, Field, Input, Textarea } from "@/components/ui/field";
import { FilterChip } from "@/components/ui/filters";
import { KpiCard, KpiCardSkeleton } from "@/components/ui/kpi-card";
import { PageHeader } from "@/components/ui/page-header";
import { ProgressBar } from "@/components/ui/progress";
import { RelativeTime } from "@/components/ui/relative-time";
import { SearchInput } from "@/components/ui/search-input";
import { SegmentedControl } from "@/components/ui/segmented-control";
import { MultiSelect, Select } from "@/components/ui/select";
import { Skeleton } from "@/components/ui/skeleton";
import { EmptyState, ErrorState, FilteredEmpty, NoPermission } from "@/components/ui/states";
import { Switch } from "@/components/ui/switch";
import { Tabs, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { toast } from "@/components/ui/toast";
import { formatDelta } from "@/lib/format";
import { CONTACT_STATUSES, INVOICE_STATUSES, PRIORITIES, type ContactStatus } from "@/lib/types";
import type { ActivityItem } from "@/lib/api";
import { useMounted } from "@/lib/hooks";

function Section({ title, children }: { title: string; children: ReactNode }) {
  return (
    <Card>
      <CardHeader title={title} />
      <CardBody className="flex flex-col gap-6">{children}</CardBody>
    </Card>
  );
}
function Row({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div>
      <h3 className="mb-2 text-caption font-medium text-text-secondary">{label}</h3>
      <div className="flex flex-wrap items-center gap-3">{children}</div>
    </div>
  );
}

const ago = (min: number) => new Date(Date.now() - min * 60_000).toISOString();
const sampleActivity = (): ActivityItem[] => [
  { id: "x1", contactId: "c1", contactName: "Kavya Nair", type: "call", title: "Call with Kavya Nair", body: "Discussed the revised quotation.", actorId: "u1", actorName: "Aarav Mehta", at: ago(25) },
  { id: "x2", contactId: "c1", contactName: "Kavya Nair", type: "email", title: "Sent proposal", body: null, actorId: "u2", actorName: "Priya Sharma", at: ago(60 * 26) },
];

/** Every shared component in its states, for design QA (spec 13). Not linked from the app. */
export function ComponentShowcase() {
  const [modal, setModal] = useState(false);
  const [confirm, setConfirm] = useState(false);
  const [drawer, setDrawer] = useState(false);
  const [seg, setSeg] = useState<"a" | "b" | "c">("a");
  const [status, setStatus] = useState<ContactStatus | null>("New");
  const [multi, setMulti] = useState<string[]>(["New"]);
  const [chip, setChip] = useState<string[]>([]);
  const [checked, setChecked] = useState(true);
  // Sample times depend on "now": render them after hydration only.
  const mounted = useMounted();
  const statusOptions = CONTACT_STATUSES.map((s) => ({ value: s, label: s }));

  return (
    <div className="mx-auto flex max-w-content flex-col gap-4">
      <PageHeader title="Components" description="Shared UI in every state. For design and accessibility review." breadcrumb={[{ label: "Dev", href: "/dev/components" }, { label: "Components" }]} />

      <Section title="Buttons">
        <Row label="Variants">
          <Button variant="primary" icon={<Plus strokeWidth={1.5} aria-hidden="true" />}>
            Primary
          </Button>
          <Button variant="secondary">Secondary</Button>
          <Button variant="ghost">Ghost</Button>
          <Button variant="destructive">Destructive</Button>
          <Button variant="link">Link</Button>
        </Row>
        <Row label="Sizes and states">
          <Button size="sm">Small</Button>
          <Button size="md">Medium</Button>
          <Button size="lg">Large</Button>
          <Button loading>Saving…</Button>
          <Button disabled>Disabled</Button>
          <IconButton label="Download" icon={<Download strokeWidth={1.5} aria-hidden="true" />} />
          <IconButton label="Email" variant="secondary" icon={<Mail strokeWidth={1.5} aria-hidden="true" />} />
        </Row>
      </Section>

      <Section title="Form controls">
        <div className="grid grid-cols-1 gap-4 lg:grid-cols-3">
          <Field label="Full name" required helper="As it appears on GST invoices.">
            <Input placeholder="e.g. Kavya Nair" />
          </Field>
          <Field label="Email" error="Enter an email like name@company.com.">
            <Input defaultValue="kavya@" invalid />
          </Field>
          <Field label="Amount" helper="Disabled">
            <Input prefix="₹" defaultValue="1,25,000" disabled />
          </Field>
          <Field label="Status">
            <Select value={status} onChange={setStatus} options={statusOptions} />
          </Field>
          <Field label="Statuses">
            <MultiSelect values={multi} onChange={setMulti} options={statusOptions} />
          </Field>
          <Field label="Search">
            <SearchInput placeholder="Search contacts" onSearch={() => {}} label="Search contacts" />
          </Field>
          <Field label="Note" className="lg:col-span-2">
            <Textarea rows={3} placeholder="Add a note…" />
          </Field>
          <div className="flex flex-col gap-3">
            <label className="flex items-center gap-2 text-body">
              <Checkbox checked={checked} onCheckedChange={(v) => setChecked(!!v)} /> Send a copy to me
            </label>
            <label className="flex items-center gap-2 text-body text-text-secondary">
              <Checkbox disabled /> Disabled option
            </label>
            <Switch label="Compare to previous period" defaultChecked />
          </div>
        </div>
        <ErrorSummary errors={[{ field: "Email", id: "x", message: "Enter an email like name@company.com." }]} />
        <Row label="Filter chip and segmented control">
          <FilterChip label="Status" options={statusOptions} values={chip} onChange={setChip} />
          <SegmentedControl
            label="Example"
            value={seg}
            onChange={setSeg}
            options={[
              { value: "a", label: "Board" },
              { value: "b", label: "List" },
              { value: "c", label: "Calendar" },
            ]}
          />
        </Row>
      </Section>

      <Section title="Badges, avatars and progress">
        <Row label="Contact status">
          {CONTACT_STATUSES.map((s) => (
            <ContactStatusBadge key={s} status={s} />
          ))}
        </Row>
        <Row label="Invoice status">
          {INVOICE_STATUSES.map((s) => (
            <InvoiceStatusBadge key={s} status={s} />
          ))}
        </Row>
        <Row label="Priority, tones and counts">
          {PRIORITIES.map((p) => (
            <PriorityBadge key={p} priority={p} />
          ))}
          <Badge tone="info">Info</Badge>
          <Badge tone="indigo">Hot</Badge>
          <CountPill count={4} label="4 tasks due" />
        </Row>
        <Row label="Avatars">
          <Avatar name="Kavya Nair" size={24} />
          <Avatar name="Rohan Gupta" size={32} />
          <Avatar name="अनन्या शर्मा" size={40} />
          <Avatar name="Meera Iyer" size={56} />
          <CompanyMark name="Nimbus Interiors" />
        </Row>
        <div className="max-w-form">
          <ProgressBar value={62} max={100} label="62% of target" />
        </div>
        <Row label="Relative time (hover for the exact time)">
          {mounted && <RelativeTime value={ago(3)} />}
          {mounted && <RelativeTime value={ago(60 * 30)} />}
          <RelativeTime value={null} />
        </Row>
      </Section>

      <Section title="Tabs">
        <Tabs defaultValue="activity">
          <TabsList aria-label="Example tabs">
            <TabsTrigger value="activity" count={24} aria-controls={undefined}>
              Activity
            </TabsTrigger>
            <TabsTrigger value="notes" count={3} aria-controls={undefined}>
              Notes
            </TabsTrigger>
            <TabsTrigger value="docs" disabled aria-controls={undefined}>
              Documents
            </TabsTrigger>
          </TabsList>
        </Tabs>
      </Section>

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <KpiCard href="/finance/payments" label="Revenue collected" value="₹12.4 L" delta={formatDelta(1240000, 1100000)} deltaContext="vs last month" spark={[3, 5, 4, 7, 6, 8, 7, 9]} />
        <KpiCard href="/finance" label="Outstanding" value="₹3.2 L" delta={formatDelta(320000, 280000)} positiveIsGood={false} deltaContext="vs last month" subline="₹85,000 overdue" sublineTone="warning" />
        <KpiCard href="/contacts" label="Lead conversion rate" value="18.2%" delta={formatDelta(18.2, 18.2)} deltaContext="vs last month" />
        <KpiCardSkeleton />
      </div>

      <Section title="Overlays and feedback">
        <Row label="Dialogs">
          <Button onClick={() => setModal(true)}>Open modal</Button>
          <Button variant="destructive" onClick={() => setConfirm(true)}>
            Delete contact
          </Button>
          <Button onClick={() => setDrawer(true)}>Open drawer</Button>
        </Row>
        <Row label="Toasts">
          <Button onClick={() => toast.success("Contact saved", { onUndo: () => {} })}>Success with undo</Button>
          <Button onClick={() => toast.error("Couldn’t save the contact", { onRetry: () => {} })}>Error with retry</Button>
          <Button onClick={() => toast.info("Import started", { description: "We’ll notify you when it’s done." })}>Info</Button>
        </Row>
      </Section>

      <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <Card>
          <EmptyState icon={Users} title="No contacts yet" description="Add your first contact or import a CSV." action={<Button variant="primary">Add contact</Button>} secondary={<Button variant="link">Import CSV</Button>} />
        </Card>
        <Card>
          <FilteredEmpty query="kavya" onClear={() => {}} />
        </Card>
        <Card>
          <ErrorState thing="contacts" onRetry={() => {}} />
        </Card>
        <Card>
          <NoPermission module="finance" />
        </Card>
      </div>

      <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <Card>
          <CardHeader title="Activity timeline" />
          <CardBody>
            {mounted ? <ActivityTimeline items={sampleActivity()} /> : <TimelineSkeleton />}
          </CardBody>
        </Card>
        <Card>
          <CardHeader title="Loading states" />
          <CardBody className="flex flex-col gap-4">
            <Skeleton className="h-4 w-48" />
            <TimelineSkeleton />
            <ChartSkeleton height={120} />
          </CardBody>
        </Card>
      </div>
      <Card>
        <TableSkeleton rows={4} columns={5} selectable />
      </Card>

      <Modal
        open={modal}
        onOpenChange={setModal}
        title="New contact"
        description="Modal, medium width"
        footer={
          <>
            <Button onClick={() => setModal(false)}>Cancel</Button>
            <Button variant="primary" onClick={() => setModal(false)}>
              Save contact
            </Button>
          </>
        }
      >
        <Field label="Full name" required>
          <Input placeholder="e.g. Kavya Nair" />
        </Field>
      </Modal>
      <ConfirmDialog open={confirm} onOpenChange={setConfirm} title="Delete Kavya Nair?" body="This can’t be undone." confirmLabel="Delete contact" onConfirm={() => setConfirm(false)} />
      <Drawer open={drawer} onOpenChange={setDrawer} title="Filters" description="Drawer, 360px" footer={<Button variant="primary" onClick={() => setDrawer(false)}>Apply</Button>}>
        <p className="text-body text-text-secondary">Drawer content.</p>
      </Drawer>
    </div>
  );
}
