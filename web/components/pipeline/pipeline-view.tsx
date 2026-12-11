"use client";

import {
  closestCorners,
  DndContext,
  DragOverlay,
  MeasuringStrategy,
  PointerSensor,
  TouchSensor,
  useDroppable,
  useSensor,
  useSensors,
  type DragEndEvent,
  type DragOverEvent,
  type DragStartEvent,
} from "@dnd-kit/core";
import { SortableContext, verticalListSortingStrategy } from "@dnd-kit/sortable";
import type { ColumnDef } from "@tanstack/react-table";
import { ChevronsLeftRight, KanbanSquare, List, Plus } from "lucide-react";
import { useRouter } from "next/navigation";
import { useCallback, useEffect, useMemo, useRef, useState, type KeyboardEvent } from "react";
import { listDeals, moveDeal, weightedForecast, type DealCard as Deal, type MoveDealExtra } from "@/lib/api";
import { formatCount, formatDate, formatINR, formatINRCompact, istDayDiff } from "@/lib/format";
import { fromDateInput, parseAmount, toDateInput } from "@/lib/form";
import { useQuery, useUrlState, useViewport } from "@/lib/hooks";
import { DEAL_STAGE_LABEL, DEAL_STAGES, LOST_REASONS, PIPELINES, PRIORITIES, type DealStage, type Pipeline, type Priority } from "@/lib/types";
import { cn, firstName } from "@/lib/utils";
import { useCreate } from "@/components/forms/create-provider";
import { MobileFab } from "@/components/shell/topbar";
import { Avatar } from "@/components/ui/avatar";
import { PriorityBadge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import { DataTable } from "@/components/ui/data-table";
import { Modal } from "@/components/ui/dialog";
import { Drawer } from "@/components/ui/drawer";
import { Field, Input, Textarea } from "@/components/ui/field";
import { ActiveFilters, FilterChip } from "@/components/ui/filters";
import { PageHeader } from "@/components/ui/page-header";
import { SearchInput } from "@/components/ui/search-input";
import { SegmentedControl } from "@/components/ui/segmented-control";
import { Select } from "@/components/ui/select";
import { Skeleton, SkeletonGroup } from "@/components/ui/skeleton";
import { EmptyState, ErrorState, FilteredEmpty } from "@/components/ui/states";
import { toast } from "@/components/ui/toast";
import { closeDateInfo, DealCardBody, SortableDealCard } from "./deal-card";

const STAGE_DOT: Record<DealStage, string> = {
  new: "bg-chart-6",
  qualified: "bg-chart-2",
  proposal: "bg-chart-3",
  negotiation: "bg-chart-1",
  won: "bg-chart-4",
  lost: "bg-danger-fg",
};
type CloseFilter = "overdue" | "week" | "month" | "later";
const CLOSE_OPTIONS: { value: CloseFilter; label: string }[] = [
  { value: "overdue", label: "Past close date" },
  { value: "week", label: "Next 7 days" },
  { value: "month", label: "Next 30 days" },
  { value: "later", label: "Later" },
];

/** Moves `id` into `stage` before `beforeId` (or at the end) and renumbers orders. */
function moveLocal(deals: Deal[], id: string, stage: DealStage, beforeId: string | null): Deal[] {
  const moving = deals.find((d) => d.id === id);
  if (!moving) return deals;
  const others = deals.filter((d) => d.id !== id);
  const column = others.filter((d) => d.stage === stage).sort((a, b) => a.order - b.order);
  const at = beforeId ? column.findIndex((d) => d.id === beforeId) : -1;
  column.splice(at < 0 ? column.length : at, 0, { ...moving, stage });
  const orders = new Map(column.map((d, i) => [d.id, i]));
  const fromCol = others.filter((d) => d.stage === moving.stage && moving.stage !== stage).sort((a, b) => a.order - b.order);
  fromCol.forEach((d, i) => orders.set(d.id, i));
  return [...others.filter((d) => d.stage !== stage), ...column].map((d) => (orders.has(d.id) ? { ...d, order: orders.get(d.id)! } : d));
}
const columnOf = (deals: Deal[], stage: DealStage) => deals.filter((d) => d.stage === stage).sort((a, b) => a.order - b.order);

interface PendingOutcome {
  id: string;
  stage: "won" | "lost";
  index: number;
  snapshot: Deal[];
}

export function PipelineView() {
  const router = useRouter();
  const url = useUrlState();
  const viewport = useViewport();
  const openCreate = useCreate();
  const pipeline = (url.get("pipeline") as Pipeline) || "Sales";
  const view = url.get("view") === "list" ? "list" : "board";
  const owners = url.getList("owner");
  const priorities = url.getList("priority") as Priority[];
  const close = url.getList("close") as CloseFilter[];
  const search = url.get("q") ?? "";
  const highlight = url.get("deal");

  const q = useQuery(`deals:${pipeline}`, () => listDeals(pipeline));
  const [deals, setDeals] = useState<Deal[]>([]);
  useEffect(() => {
    if (q.data) setDeals(q.data.deals);
  }, [q.data]);

  const [lostCollapsed, setLostCollapsed] = useState(true);
  const [activeId, setActiveId] = useState<string | null>(null);
  const [picked, setPicked] = useState<{ id: string; snapshot: Deal[] } | null>(null);
  const [announcement, setAnnouncement] = useState("");
  const [pending, setPending] = useState<PendingOutcome | null>(null);
  const [mobileStage, setMobileStage] = useState<DealStage>("new");
  const [moveSheet, setMoveSheet] = useState<Deal | null>(null);
  const dragSnapshot = useRef<Deal[] | null>(null);
  const isMobile = viewport === "mobile";

  const visible = useCallback(
    (d: Deal) => {
      if (owners.length && !owners.includes(d.ownerId)) return false;
      if (priorities.length && !priorities.includes(d.priority)) return false;
      if (search && !`${d.name} ${d.companyName ?? ""} ${d.contactName}`.toLowerCase().includes(search.toLowerCase())) return false;
      if (close.length) {
        const days = istDayDiff(new Date(), d.closeDate);
        const bucket: CloseFilter = days < 0 ? "overdue" : days <= 7 ? "week" : days <= 30 ? "month" : "later";
        if (!close.includes(bucket) && !(bucket === "week" && close.includes("month"))) return false;
      }
      return true;
    },
    [owners, priorities, search, close],
  );
  const shown = useMemo(() => deals.filter(visible), [deals, visible]);
  const open = shown.filter((d) => d.stage !== "won" && d.stage !== "lost");
  const openValue = open.reduce((s, d) => s + d.value, 0);
  const forecast = weightedForecast(shown);
  const hasFilters = !!(owners.length || priorities.length || close.length || search);

  // Highlight a deal linked from search/contact pages.
  useEffect(() => {
    if (!highlight || !deals.length) return;
    const d = deals.find((x) => x.id === highlight);
    if (!d) return;
    if (d.stage === "lost") setLostCollapsed(false);
    setMobileStage(d.stage);
    requestAnimationFrame(() => document.querySelector<HTMLElement>(`[data-deal-id="${highlight}"]`)?.scrollIntoView({ block: "center", inline: "center" }));
  }, [highlight, deals]);

  // ── Commit a move (optimistic; rollback + Retry on failure) ──
  const commit = useCallback(async (id: string, stage: DealStage, index: number, snapshot: Deal[], extra: MoveDealExtra = {}) => {
    const deal = snapshot.find((d) => d.id === id);
    try {
      await moveDeal(id, stage, index, extra);
      if (deal && deal.stage !== stage) toast.success(`Moved to ${DEAL_STAGE_LABEL[stage]}`, { description: deal.name });
    } catch (e) {
      console.error(e);
      setDeals(snapshot);
      setAnnouncement(`Couldn’t move ${deal?.name ?? "the deal"}. It’s back in ${deal ? DEAL_STAGE_LABEL[deal.stage] : "its column"}.`);
      toast.error("Couldn’t move the deal", {
        description: `${deal?.name ?? "The deal"} is back in ${deal ? DEAL_STAGE_LABEL[deal.stage] : "its column"}.`,
        onRetry: () => {
          setDeals((cur) => moveLocal(cur, id, stage, columnOf(cur, stage).filter((d) => d.id !== id)[index]?.id ?? null));
          commit(id, stage, index, snapshot, extra);
        },
      });
    }
  }, []);

  /** After a local move is final: open the Won/Lost modal or commit. */
  const finalize = useCallback(
    (id: string, current: Deal[], snapshot: Deal[]) => {
      const moved = current.find((d) => d.id === id);
      const before = snapshot.find((d) => d.id === id);
      if (!moved || !before) return;
      const index = columnOf(current, moved.stage).findIndex((d) => d.id === id);
      const beforeIndex = columnOf(snapshot, before.stage).findIndex((d) => d.id === id);
      if (moved.stage === before.stage && index === beforeIndex) return;
      if ((moved.stage === "won" || moved.stage === "lost") && moved.stage !== before.stage) {
        setPending({ id, stage: moved.stage, index, snapshot });
        return;
      }
      commit(id, moved.stage, index, snapshot);
    },
    [commit],
  );

  // ── Pointer / touch drag (dnd-kit) ──
  const sensors = useSensors(useSensor(PointerSensor, { activationConstraint: { distance: 6 } }), useSensor(TouchSensor, { activationConstraint: { delay: 250, tolerance: 6 } }));
  const stageOfOver = (over: DragOverEvent["over"]): DealStage | null => {
    if (!over) return null;
    const data = over.data.current as { type?: string; stage?: DealStage } | undefined;
    return data?.stage ?? null;
  };
  const onDragStart = (e: DragStartEvent) => {
    dragSnapshot.current = deals;
    setActiveId(String(e.active.id));
  };
  const onDragOver = (e: DragOverEvent) => {
    const overStage = stageOfOver(e.over);
    if (!overStage || !e.over) return;
    const id = String(e.active.id);
    setDeals((cur) => {
      const me = cur.find((d) => d.id === id);
      if (!me) return cur;
      const overIsCard = (e.over!.data.current as { type?: string })?.type === "card";
      if (me.stage === overStage && !overIsCard) return cur;
      const beforeId = overIsCard ? String(e.over!.id) : null;
      if (beforeId === id) return cur;
      if (overStage === "lost") setLostCollapsed(false);
      return moveLocal(cur, id, overStage, beforeId);
    });
  };
  const onDragEnd = (e: DragEndEvent) => {
    const id = String(e.active.id);
    const snapshot = dragSnapshot.current ?? deals;
    setActiveId(null);
    if (!e.over) {
      setDeals(snapshot);
      return;
    }
    let next = deals;
    const overIsCard = (e.over.data.current as { type?: string })?.type === "card";
    if (overIsCard && String(e.over.id) !== id) {
      const me = deals.find((d) => d.id === id)!;
      const col = columnOf(deals, me.stage);
      const from = col.findIndex((d) => d.id === id);
      const to = col.findIndex((d) => d.id === String(e.over!.id));
      const beforeId = from < to ? (col[to + 1]?.id ?? null) : col[to].id;
      next = moveLocal(deals, id, me.stage, beforeId);
      setDeals(next);
    }
    finalize(id, next, snapshot);
  };

  // ── Keyboard drag (spec 8.4): Space pick up · ←/→ column · ↑/↓ reorder · Space drop · Esc cancel ──
  const stages = DEAL_STAGES;
  const describe = (list: Deal[], id: string) => {
    const d = list.find((x) => x.id === id)!;
    const col = columnOf(list, d.stage).filter(visible);
    return `${DEAL_STAGE_LABEL[d.stage]}, position ${col.findIndex((x) => x.id === id) + 1} of ${col.length}`;
  };
  const refocus = (id: string) => requestAnimationFrame(() => document.querySelector<HTMLElement>(`[data-deal-id="${id}"]`)?.focus());

  const onCardKeyDown = (deal: Deal) => (e: KeyboardEvent<HTMLDivElement>) => {
    if (isMobile) {
      if (e.key === "Enter" || e.key === " ") {
        e.preventDefault();
        router.push(`/contacts/${deal.contactId}`);
      }
      return;
    }
    if (!picked) {
      if (e.key === " ") {
        e.preventDefault();
        setPicked({ id: deal.id, snapshot: deals });
        setAnnouncement(`Picked up ${deal.name}. ${describe(deals, deal.id)}. Use arrow keys to move, Space to drop, Escape to cancel.`);
      } else if (e.key === "Enter") {
        e.preventDefault();
        router.push(`/contacts/${deal.contactId}`);
      }
      return;
    }
    if (picked.id !== deal.id) return;
    const current = deals.find((d) => d.id === deal.id)!;
    const col = columnOf(deals, current.stage).filter(visible);
    const idx = col.findIndex((d) => d.id === deal.id);
    let next: Deal[] | null = null;
    if (e.key === "ArrowRight" || e.key === "ArrowLeft") {
      e.preventDefault();
      const si = stages.indexOf(current.stage) + (e.key === "ArrowRight" ? 1 : -1);
      if (si < 0 || si >= stages.length) return;
      const target = stages[si];
      if (target === "lost") setLostCollapsed(false);
      const targetCol = columnOf(deals, target).filter(visible);
      next = moveLocal(deals, deal.id, target, targetCol[Math.min(idx, targetCol.length)]?.id ?? null);
    } else if (e.key === "ArrowUp" || e.key === "ArrowDown") {
      e.preventDefault();
      const to = idx + (e.key === "ArrowDown" ? 1 : -1);
      if (to < 0 || to >= col.length) return;
      const beforeId = e.key === "ArrowDown" ? (col[to + 1]?.id ?? null) : col[to].id;
      next = moveLocal(deals, deal.id, current.stage, beforeId);
    } else if (e.key === " " || e.key === "Enter") {
      e.preventDefault();
      setAnnouncement(`Dropped ${deal.name}. ${describe(deals, deal.id)}.`);
      const snap = picked.snapshot;
      setPicked(null);
      finalize(deal.id, deals, snap);
      refocus(deal.id);
      return;
    } else if (e.key === "Escape") {
      e.preventDefault();
      setDeals(picked.snapshot);
      setPicked(null);
      setAnnouncement(`Move cancelled. ${deal.name} returned to ${describe(picked.snapshot, deal.id)}.`);
      refocus(deal.id);
      return;
    } else if (e.key === "Tab") {
      e.preventDefault();
      return;
    }
    if (next) {
      setDeals(next);
      setAnnouncement(`Moved ${deal.name} to ${describe(next, deal.id)}.`);
      refocus(deal.id);
    }
  };

  /** "Move to…" from the card menu or the mobile action sheet. */
  const moveTo = (deal: Deal, stage: DealStage) => {
    const snapshot = deals;
    const next = moveLocal(deals, deal.id, stage, null);
    setDeals(next);
    if (stage === "lost") setLostCollapsed(false);
    finalize(deal.id, next, snapshot);
  };

  const confirmOutcome = (extra: MoveDealExtra) => {
    if (!pending) return;
    if (extra.value !== undefined || extra.closeDate) setDeals((cur) => cur.map((d) => (d.id === pending.id ? { ...d, value: extra.value ?? d.value, closeDate: extra.closeDate ?? d.closeDate } : d)));
    commit(pending.id, pending.stage, pending.index, pending.snapshot, extra);
    setPending(null);
  };
  const cancelOutcome = () => {
    if (!pending) return;
    setDeals(pending.snapshot);
    const d = pending.snapshot.find((x) => x.id === pending.id);
    setAnnouncement(`Move cancelled. ${d?.name ?? "The deal"} returned to ${d ? DEAL_STAGE_LABEL[d.stage] : "its column"}.`);
    setPending(null);
  };

  const team = q.data?.team ?? [];
  const activeDeal = deals.find((d) => d.id === activeId) ?? null;

  const header = (
    <PageHeader
      title="Sales pipeline"
      titleSuffix={
        q.data ? (
          <span className="text-body-sm text-text-secondary tabular">
            {formatCount(open.length)} open deals · {formatINRCompact(openValue)}
          </span>
        ) : null
      }
      actions={
        <>
          <SegmentedControl
            label="View"
            size="md"
            value={view}
            onChange={(v) => url.set({ view: v === "board" ? null : v })}
            options={[
              { value: "board", label: (<><KanbanSquare aria-hidden="true" strokeWidth={1.5} />Board</>) },
              { value: "list", label: (<><List aria-hidden="true" strokeWidth={1.5} />List</>) },
            ]}
          />
          <Button variant="primary" className="max-sm:hidden" icon={<Plus strokeWidth={1.5} aria-hidden="true" />} onClick={() => openCreate("deal", { pipeline })}>
            New deal
          </Button>
        </>
      }
    />
  );

  const toolbar = (
    <div className="mb-4 flex flex-col gap-3">
      <div className="flex flex-wrap items-center gap-2">
        <Select<Pipeline> size="sm" label="Pipeline" className="w-40" value={pipeline} onChange={(v) => url.set({ pipeline: v === "Sales" ? null : v })} options={PIPELINES.map((p) => ({ value: p, label: `${p} pipeline` }))} />
        <div className="flex max-w-full items-center gap-2 overflow-x-auto py-0.5 scrollbar-thin" role="group" aria-label="Filters">
          <FilterChip label="Owner" options={team.filter((m) => m.role !== "Accountant").map((m) => ({ value: m.id, label: m.name }))} values={owners} onChange={(v) => url.set({ owner: v })} />
          <FilterChip label="Close date" options={CLOSE_OPTIONS} values={close} onChange={(v) => url.set({ close: v })} />
          <FilterChip label="Priority" options={PRIORITIES.map((p) => ({ value: p, label: p }))} values={priorities} onChange={(v) => url.set({ priority: v })} />
        </div>
        <SearchInput className="w-full sm:w-60" size="sm" label="Search deals" placeholder="Search deals" value={search} onSearch={(v) => url.set({ q: v })} />
        <p className="ml-auto text-body-sm text-text-secondary">
          Weighted forecast: <span className="font-semibold text-text-primary tabular">{formatINRCompact(forecast)}</span>
        </p>
      </div>
      <ActiveFilters
        onClearAll={() => url.set({ owner: null, priority: null, close: null, q: null })}
        chips={[
          ...owners.map((o) => ({ key: `o${o}`, label: `Owner: ${team.find((m) => m.id === o)?.name ?? o}`, onRemove: () => url.set({ owner: owners.filter((x) => x !== o) }) })),
          ...close.map((c) => ({ key: `c${c}`, label: `Close date: ${CLOSE_OPTIONS.find((x) => x.value === c)?.label}`, onRemove: () => url.set({ close: close.filter((x) => x !== c) }) })),
          ...priorities.map((p) => ({ key: `p${p}`, label: `Priority: ${p}`, onRemove: () => url.set({ priority: priorities.filter((x) => x !== p) }) })),
        ]}
      />
    </div>
  );

  if (q.status === "error")
    return (
      <div>
        {header}
        <Card>
          <ErrorState thing="the pipeline" module="Sales pipeline" error={q.error} onRetry={q.retry} />
        </Card>
      </div>
    );

  if (q.status === "loading" || !q.data)
    return (
      <div>
        {header}
        <SkeletonGroup visible={q.showSkeleton} label="Loading pipeline">
          <div className="flex gap-4 overflow-hidden">
            {[0, 1, 2, 3, 4].map((i) => (
              <div key={i} className="flex w-kanban-col min-w-kanban-col shrink-0 flex-col gap-2 rounded-lg bg-kanban-column p-3">
                <Skeleton className="h-4 w-24" />
                <Skeleton className="mb-2 h-5 w-20" />
                {[0, 1, 2].map((j) => (
                  <Skeleton key={j} className="h-28 w-full bg-surface" />
                ))}
              </div>
            ))}
          </div>
        </SkeletonGroup>
      </div>
    );

  if (deals.length === 0)
    return (
      <div>
        {header}
        <Card>
          <EmptyState
            icon={KanbanSquare}
            title="No deals yet"
            description="Create a deal to start tracking your sales."
            action={
              <Button variant="primary" icon={<Plus strokeWidth={1.5} aria-hidden="true" />} onClick={() => openCreate("deal", { pipeline })}>
                New deal
              </Button>
            }
          />
        </Card>
      </div>
    );

  return (
    <div className="min-w-0">
      {header}
      <MobileFab label="New deal" icon={<Plus strokeWidth={1.5} aria-hidden="true" />} onClick={() => openCreate("deal", { pipeline })} />
      {toolbar}
      <p id="kanban-instructions" className="sr-only">
        Press Space to pick up the deal. Use the left and right arrow keys to change stage and the up and down arrow keys to change position. Press Space again to drop, or Escape to cancel. Press Enter to open the contact.
      </p>
      <div aria-live="assertive" role="status" className="sr-only">
        {announcement}
      </div>

      {hasFilters && shown.length === 0 ? (
        <Card>
          <FilteredEmpty query={search || undefined} onClear={() => url.set({ owner: null, priority: null, close: null, q: null })} />
        </Card>
      ) : view === "list" ? (
        <DealList deals={shown} onOpen={(d) => router.push(`/contacts/${d.contactId}`)} isMobile={isMobile} />
      ) : isMobile ? (
        <MobileBoard
          deals={shown}
          stage={mobileStage}
          onStage={setMobileStage}
          highlight={highlight}
          onOpen={(d) => router.push(`/contacts/${d.contactId}`)}
          onMoveRequest={setMoveSheet}
          onAdd={(s) => openCreate("deal", { stage: s, pipeline })}
          onMove={moveTo}
        />
      ) : (
        <DndContext
          sensors={sensors}
          collisionDetection={closestCorners}
          measuring={{ droppable: { strategy: MeasuringStrategy.Always } }}
          onDragStart={onDragStart}
          onDragOver={onDragOver}
          onDragEnd={onDragEnd}
          onDragCancel={() => {
            if (dragSnapshot.current) setDeals(dragSnapshot.current);
            setActiveId(null);
          }}
          accessibility={{
            screenReaderInstructions: { draggable: "Use the keyboard: press Space to pick up the deal." },
            announcements: {
              onDragStart: ({ active }) => `Picked up ${deals.find((d) => d.id === active.id)?.name ?? "deal"}.`,
              onDragOver: ({ active }) => (deals.find((d) => d.id === active.id) ? `Over ${DEAL_STAGE_LABEL[deals.find((d) => d.id === active.id)!.stage]}.` : ""),
              onDragEnd: ({ active }) => `Dropped ${deals.find((d) => d.id === active.id)?.name ?? "deal"}.`,
              onDragCancel: () => "Move cancelled.",
            },
          }}
        >
          <div className="edge-fade -mx-4 flex gap-3 overflow-x-auto px-4 pb-4 scrollbar-thin sm:-mx-6 sm:px-6 lg:-mx-8 lg:px-8" role="region" aria-label="Pipeline board" tabIndex={0}>
            {DEAL_STAGES.map((stage) => (
              <Column
                key={stage}
                stage={stage}
                deals={columnOf(shown, stage)}
                collapsed={stage === "lost" && lostCollapsed && !picked}
                onToggleCollapse={() => setLostCollapsed((c) => !c)}
                isOver={!!activeId}
                pickedId={picked?.id ?? null}
                highlight={highlight}
                onKeyDown={onCardKeyDown}
                onOpen={(d) => {
                  if (!picked) router.push(`/contacts/${d.contactId}`);
                }}
                onMove={moveTo}
                onAdd={() => openCreate("deal", { stage, pipeline })}
              />
            ))}
          </div>
          <DragOverlay dropAnimation={null}>{activeDeal ? <DealCardBody deal={activeDeal} overlay className="w-kanban-col" /> : null}</DragOverlay>
        </DndContext>
      )}

      <WonModal pending={pending} deals={deals} onConfirm={confirmOutcome} onCancel={cancelOutcome} />
      <LostModal pending={pending} deals={deals} onConfirm={confirmOutcome} onCancel={cancelOutcome} />
      <Drawer open={!!moveSheet} onOpenChange={(o) => !o && setMoveSheet(null)} side="bottom" title={moveSheet ? `Move “${moveSheet.name}” to…` : "Move to…"}>
        <ul className="flex flex-col pb-4">
          {DEAL_STAGES.map((s) => (
            <li key={s}>
              <button
                type="button"
                disabled={moveSheet?.stage === s}
                onClick={() => {
                  if (moveSheet) moveTo(moveSheet, s);
                  setMoveSheet(null);
                  setMobileStage(s);
                }}
                className="flex h-12 w-full items-center gap-3 rounded-md px-2 text-left text-body hover:bg-subtle disabled:text-text-disabled"
              >
                <span className={cn("size-2 rounded-full", STAGE_DOT[s])} aria-hidden="true" />
                {DEAL_STAGE_LABEL[s]}
                {moveSheet?.stage === s && <span className="ml-auto text-caption text-text-secondary">Current stage</span>}
              </button>
            </li>
          ))}
        </ul>
      </Drawer>
    </div>
  );
}

function Column({
  stage,
  deals,
  collapsed,
  onToggleCollapse,
  pickedId,
  highlight,
  onKeyDown,
  onOpen,
  onMove,
  onAdd,
}: {
  stage: DealStage;
  deals: Deal[];
  collapsed: boolean;
  onToggleCollapse: () => void;
  isOver: boolean;
  pickedId: string | null;
  highlight: string | null;
  onKeyDown: (d: Deal) => (e: KeyboardEvent<HTMLDivElement>) => void;
  onOpen: (d: Deal) => void;
  onMove: (d: Deal, s: DealStage) => void;
  onAdd: () => void;
}) {
  const { setNodeRef, isOver } = useDroppable({ id: `col-${stage}`, data: { type: "column", stage } });
  const total = deals.reduce((s, d) => s + d.value, 0);
  const label = DEAL_STAGE_LABEL[stage];
  const headingId = `col-${stage}-title`;

  if (collapsed) {
    return (
      <section ref={setNodeRef} aria-labelledby={headingId} className={cn("flex w-12 shrink-0 flex-col items-center gap-3 rounded-lg py-3 transition-colors duration-fast", isOver ? "bg-primary-50" : "bg-kanban-column")}>
        <button type="button" onClick={onToggleCollapse} aria-expanded={false} aria-label={`Expand ${label} column, ${deals.length} deals`} className="inline-flex size-8 items-center justify-center rounded-md text-text-secondary hover:bg-surface hover:text-text-primary">
          <ChevronsLeftRight className="size-4" strokeWidth={1.5} aria-hidden="true" />
        </button>
        <span className={cn("size-2 rounded-full", STAGE_DOT[stage])} aria-hidden="true" />
        <h2 id={headingId} className="text-h3 text-text-primary [writing-mode:vertical-rl]">
          {label}
        </h2>
        <span className="inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-surface px-1.5 text-caption font-medium text-neutral-fg tabular">{deals.length}</span>
      </section>
    );
  }

  return (
    <section
      ref={setNodeRef}
      aria-labelledby={headingId}
      className={cn("flex max-h-[calc(100dvh-280px)] min-h-80 w-kanban-col min-w-kanban-col shrink-0 flex-col rounded-lg p-3 transition-colors duration-fast", isOver ? "bg-primary-50" : "bg-kanban-column")}
    >
      <header className="mb-3 px-1">
        <div className="flex items-center gap-2">
          <span className={cn("size-2 shrink-0 rounded-full", STAGE_DOT[stage])} aria-hidden="true" />
          <h2 id={headingId} className="text-h3 text-text-primary">
            {label}
          </h2>
          <span className="inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-surface px-1.5 text-caption font-medium text-neutral-fg tabular">
            {deals.length}
            <span className="sr-only"> deals</span>
          </span>
          {stage === "lost" && (
            <button type="button" onClick={onToggleCollapse} aria-expanded aria-label="Collapse Lost column" className="ml-auto inline-flex size-8 items-center justify-center rounded-md text-text-secondary hover:bg-surface">
              <ChevronsLeftRight className="size-4" strokeWidth={1.5} aria-hidden="true" />
            </button>
          )}
        </div>
        <p className="mt-1 text-metric text-text-primary tabular">{formatINRCompact(total)}</p>
      </header>
      <SortableContext items={deals.map((d) => d.id)} strategy={verticalListSortingStrategy}>
        <ul className="-mx-1 flex min-h-12 flex-1 flex-col gap-2 overflow-y-auto px-1 py-1 scrollbar-thin" aria-label={`${label} deals`}>
          {deals.length === 0 && <li className="list-none px-2 py-6 text-center text-body-sm text-text-secondary">No deals in {label}</li>}
          {deals.map((d) => (
            <SortableDealCard
              key={d.id}
              deal={d}
              picked={pickedId === d.id}
              highlighted={highlight === d.id}
              dragDisabled={false}
              onKeyDown={onKeyDown(d)}
              onOpen={() => onOpen(d)}
              onMove={(s) => onMove(d, s)}
            />
          ))}
        </ul>
      </SortableContext>
      {stage !== "won" && stage !== "lost" && (
        <button
          type="button"
          onClick={onAdd}
          className="mt-2 flex h-10 shrink-0 items-center justify-center gap-2 rounded-md border border-dashed border-border-strong text-body-sm font-medium text-text-secondary hover:border-primary-300 hover:bg-surface hover:text-text-primary"
        >
          <Plus className="size-4" strokeWidth={1.5} aria-hidden="true" />
          Add deal
        </button>
      )}
    </section>
  );
}

function MobileBoard({
  deals,
  stage,
  onStage,
  highlight,
  onOpen,
  onMoveRequest,
  onAdd,
}: {
  deals: Deal[];
  stage: DealStage;
  onStage: (s: DealStage) => void;
  highlight: string | null;
  onOpen: (d: Deal) => void;
  onMoveRequest: (d: Deal) => void;
  onAdd: (s: DealStage) => void;
  onMove: (d: Deal, s: DealStage) => void;
}) {
  const col = columnOf(deals, stage);
  return (
    <div>
      <div className="-mx-4 mb-3 flex gap-2 overflow-x-auto px-4 pb-1 scrollbar-thin" role="tablist" aria-label="Stages">
        {DEAL_STAGES.map((s) => {
          const n = deals.filter((d) => d.stage === s).length;
          return (
            <button
              key={s}
              type="button"
              role="tab"
              aria-selected={s === stage}
              onClick={() => onStage(s)}
              className={cn("inline-flex h-11 shrink-0 items-center gap-2 rounded-full border px-4 text-body-sm font-medium", s === stage ? "border-primary-200 bg-primary-50 text-primary-800" : "border-border bg-surface text-text-secondary")}
            >
              <span className={cn("size-2 rounded-full", STAGE_DOT[s])} aria-hidden="true" />
              {DEAL_STAGE_LABEL[s]} <span className="tabular">({n})</span>
            </button>
          );
        })}
      </div>
      <section role="tabpanel" aria-label={DEAL_STAGE_LABEL[stage]} className="rounded-lg bg-kanban-column p-3">
        <p className="mb-3 text-metric tabular">{formatINRCompact(col.reduce((s, d) => s + d.value, 0))}</p>
        {col.length === 0 ? (
          <p className="py-6 text-center text-body-sm text-text-secondary">No deals in {DEAL_STAGE_LABEL[stage]}</p>
        ) : (
          <ul className="flex flex-col gap-2">
            {col.map((d) => (
              <li key={d.id} className="relative">
                <button type="button" data-deal-id={d.id} onClick={() => onOpen(d)} className={cn("block w-full rounded-md text-left", highlight === d.id && "ring-2 ring-primary-400")}>
                  <DealCardBody deal={d} withMenu />
                </button>
                <Button variant="ghost" size="icon" className="absolute right-1 top-1" aria-label={`Move ${d.name} to another stage`} onClick={() => onMoveRequest(d)}>
                  <ChevronsLeftRight strokeWidth={1.5} aria-hidden="true" />
                </Button>
              </li>
            ))}
          </ul>
        )}
        {stage !== "won" && stage !== "lost" && (
          <button type="button" onClick={() => onAdd(stage)} className="mt-2 flex h-11 w-full items-center justify-center gap-2 rounded-md border border-dashed border-border-strong text-body-sm font-medium text-text-secondary">
            <Plus className="size-4" strokeWidth={1.5} aria-hidden="true" />
            Add deal
          </button>
        )}
      </section>
    </div>
  );
}

function DealList({ deals, onOpen, isMobile }: { deals: Deal[]; onOpen: (d: Deal) => void; isMobile: boolean }) {
  const columns = useMemo<ColumnDef<Deal, unknown>[]>(
    () => [
      { id: "name", accessorFn: (d) => d.name, header: "Deal", meta: { width: "w-64" }, cell: ({ row }) => <span className="block truncate font-medium">{row.original.name}</span> },
      { id: "company", accessorFn: (d) => d.companyName ?? d.contactName, header: "Company", meta: { width: "w-48" }, cell: ({ getValue }) => <span className="block truncate">{String(getValue())}</span> },
      {
        id: "stage",
        accessorFn: (d) => DEAL_STAGES.indexOf(d.stage),
        header: "Stage",
        cell: ({ row }) => (
          <span className="flex items-center gap-2 whitespace-nowrap">
            <span className={cn("size-2 rounded-full", STAGE_DOT[row.original.stage])} aria-hidden="true" />
            {DEAL_STAGE_LABEL[row.original.stage]}
          </span>
        ),
      },
      { id: "value", accessorFn: (d) => d.value, header: "Value", meta: { align: "right", footer: formatINR(deals.reduce((s, d) => s + d.value, 0)) }, cell: ({ row }) => formatINR(row.original.value) },
      {
        id: "close",
        accessorFn: (d) => Date.parse(d.closeDate),
        header: "Close date",
        cell: ({ row }) => {
          const c = closeDateInfo(row.original.closeDate, row.original.stage);
          return <span className={cn("whitespace-nowrap tabular", c.tone === "past" ? "text-danger-fg" : c.tone === "soon" ? "text-warning-fg" : "")}>{c.text}</span>;
        },
      },
      {
        id: "owner",
        accessorFn: (d) => d.ownerName,
        header: "Owner",
        cell: ({ row }) => (
          <span className="flex items-center gap-2 whitespace-nowrap">
            <Avatar name={row.original.ownerName} size={24} decorative />
            {firstName(row.original.ownerName)}
          </span>
        ),
      },
      { id: "priority", accessorFn: (d) => PRIORITIES.indexOf(d.priority), header: "Priority", cell: ({ row }) => <PriorityBadge priority={row.original.priority} /> },
    ],
    [deals],
  );
  return (
    <Card>
      <DataTable
        data={deals}
        columns={columns}
        getRowId={(d) => d.id}
        caption="Deals"
        onRowClick={onOpen}
        showFooter
        isMobile={isMobile}
        initialSorting={[{ id: "close", desc: false }]}
        mobileCard={(d) => <MobileRowCardLite deal={d} onOpen={onOpen} />}
      />
    </Card>
  );
}

function MobileRowCardLite({ deal, onOpen }: { deal: Deal; onOpen: (d: Deal) => void }) {
  return (
    <button type="button" onClick={() => onOpen(deal)} className="flex min-h-16 w-full items-center gap-3 px-4 py-3 text-left hover:bg-subtle">
      <span className="min-w-0 flex-1">
        <span className="block truncate text-body font-medium">{deal.name}</span>
        <span className="mt-0.5 block truncate text-body-sm text-text-secondary">
          {deal.companyName ?? deal.contactName} · {DEAL_STAGE_LABEL[deal.stage]}
        </span>
      </span>
      <span className="shrink-0 text-body-sm font-medium tabular">{formatINRCompact(deal.value)}</span>
    </button>
  );
}

function WonModal({ pending, deals, onConfirm, onCancel }: { pending: PendingOutcome | null; deals: Deal[]; onConfirm: (e: MoveDealExtra) => void; onCancel: () => void }) {
  const deal = pending?.stage === "won" ? deals.find((d) => d.id === pending.id) : undefined;
  const [value, setValue] = useState("");
  const [date, setDate] = useState("");
  const [error, setError] = useState<string | null>(null);
  useEffect(() => {
    if (deal) {
      setValue(String(deal.value));
      setDate(toDateInput(Date.now()));
      setError(null);
    }
  }, [deal?.id]); // eslint-disable-line react-hooks/exhaustive-deps
  const amount = parseAmount(value);
  return (
    <Modal
      open={!!deal}
      onOpenChange={(o) => !o && onCancel()}
      title="Mark deal as won"
      description={deal ? `Confirm the final value and close date for ${deal.name}.` : undefined}
      footer={
        <>
          <Button variant="secondary" onClick={onCancel}>
            Cancel
          </Button>
          <Button
            variant="primary"
            onClick={() => {
              if (!(amount > 0)) {
                setError("Enter an amount greater than zero.");
                return;
              }
              onConfirm({ value: amount, closeDate: fromDateInput(date) });
            }}
          >
            Mark as won
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-4">
        <Field label="Final value" required error={error} helper={amount > 0 ? formatINR(amount) : undefined}>
          <Input prefix="₹" inputMode="decimal" className="tabular" value={value} onChange={(e) => setValue(e.target.value)} onBlur={() => setError(amount > 0 ? null : "Enter an amount greater than zero.")} />
        </Field>
        <Field label="Close date" required helper={date ? formatDate(fromDateInput(date)) : undefined}>
          <Input type="date" value={date} onChange={(e) => setDate(e.target.value)} />
        </Field>
      </div>
    </Modal>
  );
}

function LostModal({ pending, deals, onConfirm, onCancel }: { pending: PendingOutcome | null; deals: Deal[]; onConfirm: (e: MoveDealExtra) => void; onCancel: () => void }) {
  const deal = pending?.stage === "lost" ? deals.find((d) => d.id === pending.id) : undefined;
  const [reason, setReason] = useState<string | null>(null);
  const [note, setNote] = useState("");
  const [error, setError] = useState<string | null>(null);
  useEffect(() => {
    if (deal) {
      setReason(null);
      setNote("");
      setError(null);
    }
  }, [deal?.id]); // eslint-disable-line react-hooks/exhaustive-deps
  return (
    <Modal
      open={!!deal}
      onOpenChange={(o) => !o && onCancel()}
      title="Mark deal as lost"
      description={deal ? `Tell us why ${deal.name} was lost. This helps improve forecasts.` : undefined}
      footer={
        <>
          <Button variant="secondary" onClick={onCancel}>
            Cancel
          </Button>
          <Button
            variant="primary"
            onClick={() => {
              if (!reason) {
                setError("Required. Choose a reason.");
                return;
              }
              onConfirm({ lostReason: reason, lostNote: note.trim() || undefined });
            }}
          >
            Mark as lost
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-4">
        <Field label="Reason" required error={error}>
          <Select
            value={reason}
            onChange={(v) => {
              setReason(v);
              setError(null);
            }}
            placeholder="Choose a reason"
            options={LOST_REASONS.map((r) => ({ value: r, label: r }))}
          />
        </Field>
        <Field label="Note" helper="Optional">
          <Textarea value={note} onChange={(e) => setNote(e.target.value)} rows={3} />
        </Field>
      </div>
    </Modal>
  );
}
