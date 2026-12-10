"use client";

import { useSortable } from "@dnd-kit/sortable";
import { CSS } from "@dnd-kit/utilities";
import { ArrowRightLeft, Ellipsis, ExternalLink } from "lucide-react";
import { forwardRef, type KeyboardEvent } from "react";
import type { DealCard as Deal } from "@/lib/api";
import { formatDate, formatINR, istDayDiff } from "@/lib/format";
import { DEAL_STAGE_LABEL, DEAL_STAGES, type DealStage } from "@/lib/types";
import { cn } from "@/lib/utils";
import { Avatar } from "@/components/ui/avatar";
import { PriorityBadge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSub, DropdownMenuSubContent, DropdownMenuSubTrigger, DropdownMenuTrigger } from "@/components/ui/dropdown-menu";
import { Tooltip } from "@/components/ui/tooltip";

/** Close date tone (spec 8.4): red if past, amber if ≤ 7 days — always with words too. */
export function closeDateInfo(iso: string, stage: DealStage) {
  const closed = stage === "won" || stage === "lost";
  const days = istDayDiff(new Date(), iso);
  if (closed) return { text: formatDate(iso), tone: "normal" as const, label: `${stage === "won" ? "Won" : "Closed"} ${formatDate(iso)}` };
  if (days < 0) return { text: `Overdue · ${formatDate(iso)}`, tone: "past" as const, label: `Close date passed, ${formatDate(iso)}` };
  if (days <= 7) return { text: days === 0 ? "Closes today" : `Closes ${formatDate(iso)}`, tone: "soon" as const, label: `Closes within a week, ${formatDate(iso)}` };
  return { text: formatDate(iso), tone: "normal" as const, label: `Expected close ${formatDate(iso)}` };
}

interface CardBodyProps {
  deal: Deal;
  /** Reserve room for the ⋯ menu that sits on top of the card. */
  withMenu?: boolean;
}

/** Card body (spec 8.4): white, border, radius 8, padding 12, gap 8. */
export const DealCardBody = forwardRef<HTMLDivElement, CardBodyProps & { className?: string; overlay?: boolean }>(function DealCardBody({ deal, withMenu, className, overlay }, ref) {
  const close = closeDateInfo(deal.closeDate, deal.stage);
  return (
    <div ref={ref} className={cn("flex flex-col gap-2 rounded-md border border-border bg-surface p-3 text-left", overlay && "rotate-[1.5deg] cursor-grabbing shadow-drag", className)}>
      <div className="flex items-start gap-2">
        <p className="line-clamp-2 min-w-0 flex-1 text-h3 text-text-primary">{deal.name}</p>
        <div className={cn("flex shrink-0 items-center", withMenu && "pr-7")}>
          <PriorityBadge priority={deal.priority} />
        </div>
      </div>
      <p className="truncate text-body-sm text-text-secondary" title={deal.companyName ?? deal.contactName}>
        {deal.companyName ?? deal.contactName}
      </p>
      <div className="h-px bg-divider" aria-hidden="true" />
      <div className="flex items-center justify-between gap-2">
        <span className="text-h3 text-text-primary tabular">{formatINR(deal.value)}</span>
        <span className="flex min-w-0 items-center gap-2">
          <span
            aria-label={close.label}
            className={cn("truncate text-caption font-medium tabular", close.tone === "past" ? "text-danger-fg" : close.tone === "soon" ? "text-warning-fg" : "text-text-secondary")}
          >
            {close.text}
          </span>
          <Tooltip content={deal.ownerName}>
            <span>
              <Avatar name={deal.ownerName} size={24} />
            </span>
          </Tooltip>
        </span>
      </div>
    </div>
  );
});

export function DealMenu({ deal, onMove, onOpen }: { deal: Deal; onMove: (stage: DealStage) => void; onOpen: () => void }) {
  return (
    <DropdownMenu>
      <DropdownMenuTrigger asChild>
        <Button
          variant="ghost"
          size="icon-sm"
          className="size-7 coarse:size-11"
          aria-label={`Actions for ${deal.name}`}
          onPointerDown={(e) => e.stopPropagation()}
          onKeyDown={(e) => e.stopPropagation()}
        >
          <Ellipsis strokeWidth={1.5} aria-hidden="true" />
        </Button>
      </DropdownMenuTrigger>
      <DropdownMenuContent onClick={(e) => e.stopPropagation()}>
        <DropdownMenuItem icon={<ExternalLink aria-hidden />} onSelect={onOpen}>
          Open contact
        </DropdownMenuItem>
        <DropdownMenuSub>
          <DropdownMenuSubTrigger icon={<ArrowRightLeft aria-hidden />}>Move to…</DropdownMenuSubTrigger>
          <DropdownMenuSubContent>
            {DEAL_STAGES.map((s) => (
              <DropdownMenuItem key={s} disabled={s === deal.stage} onSelect={() => onMove(s)}>
                {DEAL_STAGE_LABEL[s]}
              </DropdownMenuItem>
            ))}
          </DropdownMenuSubContent>
        </DropdownMenuSub>
      </DropdownMenuContent>
    </DropdownMenu>
  );
}

/** Sortable card: pointer/touch drag via dnd-kit; keyboard moves handled by the board. */
export function SortableDealCard({
  deal,
  picked,
  highlighted,
  dragDisabled,
  onKeyDown,
  onOpen,
  onMove,
}: {
  deal: Deal;
  picked: boolean;
  highlighted: boolean;
  dragDisabled: boolean;
  onKeyDown: (e: KeyboardEvent<HTMLDivElement>) => void;
  onOpen: () => void;
  onMove: (stage: DealStage) => void;
}) {
  const { setNodeRef, attributes, listeners, transform, transition, isDragging } = useSortable({ id: deal.id, data: { type: "card", stage: deal.stage }, disabled: dragDisabled });
  const style = { transform: CSS.Translate.toString(transform), transition };
  return (
    <li ref={setNodeRef} style={style} className="relative list-none">
      {isDragging ? (
        // Origin placeholder: dashed 2px indigo 300 (spec 8.4)
        <div className="rounded-md border-2 border-dashed border-primary-300 bg-primary-50" style={{ height: 118 }} aria-hidden="true" />
      ) : (
        <div
          {...attributes}
          {...listeners}
          role="button"
          tabIndex={0}
          data-deal-id={deal.id}
          aria-roledescription="Draggable deal"
          aria-describedby="kanban-instructions"
          aria-pressed={picked || undefined}
          aria-label={`${deal.name}, ${deal.companyName ?? deal.contactName}, ${formatINR(deal.value)}, ${deal.priority} priority, ${closeDateInfo(deal.closeDate, deal.stage).label}, owner ${deal.ownerName}`}
          onKeyDown={onKeyDown}
          onClick={onOpen}
          className={cn(
            "rounded-md transition-shadow duration-fast",
            dragDisabled ? "cursor-pointer" : "cursor-grab active:cursor-grabbing",
            picked && "outline outline-2 outline-offset-2 outline-primary-400 shadow-drag",
            highlighted && "ring-2 ring-primary-400",
          )}
          style={{ touchAction: dragDisabled ? "auto" : "manipulation" }}
        >
          <DealCardBody deal={deal} className="hover:border-border-strong" withMenu />
        </div>
      )}
      {!isDragging && (
        <div className="absolute right-2 top-2">
          <DealMenu deal={deal} onMove={onMove} onOpen={onOpen} />
        </div>
      )}
    </li>
  );
}
