"use client";

import { useCallback, useState, type ReactNode } from "react";
import { fieldErrors, formError } from "@/components/auth/errors";
import { Card, CardBody, CardHeader } from "@/components/ui/card";
import { SkeletonText } from "@/components/ui/skeleton";
import { ErrorState } from "@/components/ui/states";
import type { QueryResult } from "@/lib/hooks";

/** One settings block: a card with an h2 and its body. */
export function Section({ title, description, actions, children }: { title: string; description?: ReactNode; actions?: ReactNode; children: ReactNode }) {
  return (
    <Card>
      <CardHeader title={title} description={description} actions={actions} />
      <CardBody>{children}</CardBody>
    </Card>
  );
}

/** Loading / error / data for one query, inside a section. */
export function QueryView<T>({ query, thing, children }: { query: QueryResult<T>; thing: string; children: (data: T) => ReactNode }) {
  if (query.status === "error") return <ErrorState thing={thing} error={query.error} onRetry={query.retry} compact />;
  if (query.data === undefined) return query.showSkeleton ? <SkeletonText lines={3} /> : null;
  return <>{children(query.data)}</>;
}

/** Runs a form action: busy flag, field errors from a 422, and one form-level message otherwise. */
export function useAction() {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [fields, setFields] = useState<Record<string, string>>({});
  const run = useCallback(async (action: () => Promise<void>) => {
    setBusy(true);
    setError(null);
    setFields({});
    try {
      await action();
      return true;
    } catch (err) {
      setFields(fieldErrors(err));
      setError(formError(err));
      return false;
    } finally {
      setBusy(false);
    }
  }, []);
  const reset = useCallback(() => {
    setError(null);
    setFields({});
  }, []);
  return { busy, error, fields, run, reset };
}

export const ROLE_OPTIONS = ["Owner", "Admin", "Sales manager", "Sales rep", "Accountant", "Support", "Read-only"].map((r) => ({ value: r, label: r }));
