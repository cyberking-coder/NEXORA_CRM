"use client";

import { CalendarCheck, Plus } from "lucide-react";
import Link from "next/link";
import { useMemo, useState } from "react";
import { currentUser, listTasks, setTaskDone, type TaskItem } from "@/lib/api";
import { formatCount, formatDue, formatDateTime } from "@/lib/format";
import { useQuery, useUrlState } from "@/lib/hooks";
import { cn } from "@/lib/utils";
import { useCreate } from "@/components/forms/create-provider";
import { Avatar } from "@/components/ui/avatar";
import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import { Checkbox } from "@/components/ui/checkbox";
import { PageHeader } from "@/components/ui/page-header";
import { SegmentedControl } from "@/components/ui/segmented-control";
import { Skeleton, SkeletonGroup } from "@/components/ui/skeleton";
import { EmptyState, ErrorState } from "@/components/ui/states";
import { toast } from "@/components/ui/toast";

type Scope = "mine" | "all";
const GROUPS: { id: "overdue" | "today" | "upcoming" | "done"; label: string }[] = [
  { id: "overdue", label: "Overdue" },
  { id: "today", label: "Today" },
  { id: "upcoming", label: "Upcoming" },
  { id: "done", label: "Completed" },
];

export function TasksView() {
  const q = useQuery("tasks", listTasks);
  const url = useUrlState();
  const openCreate = useCreate();
  const me = currentUser();
  const scope: Scope = url.get("scope") === "all" ? "all" : "mine";
  // Optimistic done-state overrides, keyed by task id.
  const [overrides, setOverrides] = useState<Record<string, boolean>>({});

  const tasks = useMemo(() => (q.data ?? []).map((t) => ({ ...t, done: overrides[t.id] ?? t.done })).filter((t) => scope === "all" || t.assigneeId === me.id), [q.data, overrides, scope, me.id]);
  const grouped = useMemo(() => {
    const g: Record<(typeof GROUPS)[number]["id"], TaskItem[]> = { overdue: [], today: [], upcoming: [], done: [] };
    for (const t of tasks) {
      if (t.done) g.done.push(t);
      else {
        const tone = formatDue(t.dueAt).tone;
        g[tone === "overdue" ? "overdue" : tone === "today" ? "today" : "upcoming"].push(t);
      }
    }
    return g;
  }, [tasks]);
  const open = tasks.filter((t) => !t.done).length;

  const toggle = async (t: TaskItem, done: boolean, undoable = true) => {
    setOverrides((o) => ({ ...o, [t.id]: done }));
    try {
      await setTaskDone(t.id, done);
      if (undoable) toast.success(done ? "Task completed" : "Task reopened", { description: t.title, onUndo: () => toggle(t, !done, false) });
    } catch (e) {
      console.error(e);
      setOverrides((o) => ({ ...o, [t.id]: !done }));
      toast.error(done ? "Couldn’t complete the task" : "Couldn’t reopen the task", { onRetry: () => toggle(t, done, undoable) });
    }
  };

  return (
    <div className="mx-auto max-w-content">
      <PageHeader
        title="Tasks"
        description={q.data ? `${formatCount(open)} open` : "Follow-ups for you and your team."}
        actions={
          <>
            <SegmentedControl
              label="Show tasks for"
              options={[
                { value: "mine", label: "My tasks" },
                { value: "all", label: "Everyone" },
              ]}
              value={scope}
              onChange={(v) => url.set({ scope: v === "mine" ? null : v })}
            />
            <Button variant="primary" onClick={() => openCreate("task")} icon={<Plus strokeWidth={1.5} aria-hidden="true" />}>
              Add task
            </Button>
          </>
        }
      />
      {q.status === "error" ? (
        <Card>
          <ErrorState thing="tasks" module="tasks" error={q.error} onRetry={q.retry} />
        </Card>
      ) : !q.data ? (
        <SkeletonGroup visible={q.showSkeleton} label="Loading tasks">
          <Card className="flex flex-col gap-4 p-5">
            {Array.from({ length: 6 }, (_, i) => (
              <Skeleton key={i} className="h-10 w-full" />
            ))}
          </Card>
        </SkeletonGroup>
      ) : tasks.length === 0 ? (
        <Card>
          <EmptyState
            icon={CalendarCheck}
            title="You’re all caught up"
            description="No tasks yet. Add one to remind yourself to follow up."
            action={
              <Button variant="primary" onClick={() => openCreate("task")} icon={<Plus strokeWidth={1.5} aria-hidden="true" />}>
                Add task
              </Button>
            }
          />
        </Card>
      ) : (
        <div className="flex flex-col gap-4">
          {GROUPS.filter((g) => grouped[g.id].length).map((g) => (
            <Card key={g.id} aria-labelledby={`tasks-${g.id}`}>
              <h2 id={`tasks-${g.id}`} className="flex items-center gap-2 px-5 pt-4 text-h3 text-text-primary">
                {g.label} <span className="font-normal text-text-secondary tabular">({formatCount(grouped[g.id].length)})</span>
              </h2>
              <ul className="divide-y divide-divider px-5 pb-1">
                {grouped[g.id].map((t) => {
                  const due = formatDue(t.dueAt);
                  return (
                    <li key={t.id} className="flex items-start gap-3 py-3">
                      <Checkbox className="mt-0.5" aria-label={t.done ? `Mark “${t.title}” as not done` : `Mark “${t.title}” as done`} checked={t.done} onCheckedChange={(v) => toggle(t, !!v)} />
                      <div className="min-w-0 flex-1">
                        <p className={cn("text-body", t.done ? "text-text-secondary line-through" : "text-text-primary")}>{t.title}</p>
                        <p className="mt-0.5 flex flex-wrap gap-x-1 text-caption font-medium text-text-secondary">
                          <span title={formatDateTime(t.dueAt)} className={cn(!t.done && due.tone === "overdue" && "text-danger-fg", !t.done && due.tone === "today" && "font-semibold text-text-primary")}>
                            {due.label}
                          </span>
                          {t.contactName && t.contactId && (
                            <>
                              <span aria-hidden="true">·</span>
                              <Link href={`/contacts/${t.contactId}`} className="truncate hover:text-text-primary hover:underline">
                                {t.contactName}
                              </Link>
                            </>
                          )}
                        </p>
                      </div>
                      {scope === "all" && <Avatar name={t.assigneeName} size={24} />}
                    </li>
                  );
                })}
              </ul>
            </Card>
          ))}
        </div>
      )}
    </div>
  );
}
