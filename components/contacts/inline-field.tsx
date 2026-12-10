"use client";

import { Check, Pencil, X } from "lucide-react";
import { useEffect, useRef, useState, type ReactNode } from "react";
import { cn } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { inputBase } from "@/components/ui/field";
import { Select, type Option } from "@/components/ui/select";

/**
 * Inline-editable detail row (spec 8.3): click to edit, ✓ / × buttons, Enter saves, Esc
 * cancels. On failure the edit stays open with the user's input.
 */
export function InlineField({
  label,
  display,
  value,
  onSave,
  type = "text",
  options,
  validate,
  readOnly,
  inputMode,
  prefix,
}: {
  label: string;
  display: ReactNode;
  value: string;
  onSave: (value: string) => Promise<void>;
  type?: "text" | "email" | "tel" | "select";
  options?: Option[];
  validate?: (v: string) => string | null;
  readOnly?: boolean;
  inputMode?: "text" | "email" | "tel";
  prefix?: string;
}) {
  const [editing, setEditing] = useState(false);
  const [draft, setDraft] = useState(value);
  const [error, setError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const inputRef = useRef<HTMLInputElement>(null);
  const triggerRef = useRef<HTMLButtonElement>(null);
  const id = `inline-${label.toLowerCase().replace(/\s+/g, "-")}`;

  useEffect(() => {
    if (!editing) setDraft(value);
  }, [value, editing]);
  useEffect(() => {
    if (editing) inputRef.current?.focus();
  }, [editing]);

  const cancel = () => {
    setEditing(false);
    setError(null);
    setDraft(value);
    requestAnimationFrame(() => triggerRef.current?.focus());
  };
  const save = async (next = draft) => {
    const problem = validate?.(next) ?? null;
    if (problem) {
      setError(problem);
      return;
    }
    if (next === value) {
      cancel();
      return;
    }
    setSaving(true);
    try {
      await onSave(next);
      setEditing(false);
      setError(null);
      requestAnimationFrame(() => triggerRef.current?.focus());
    } catch {
      setError("Couldn’t save. Try again.");
    } finally {
      setSaving(false);
    }
  };

  return (
    <div className="grid grid-cols-[112px_minmax(0,1fr)] items-start gap-3 py-2">
      <dt id={`${id}-label`} className="pt-2 text-body-sm text-text-secondary">
        {label}
      </dt>
      <dd className="min-w-0">
        {readOnly ? (
          <div className="flex min-h-9 items-center text-body text-text-primary">{display}</div>
        ) : !editing ? (
          <button
            ref={triggerRef}
            type="button"
            onClick={() => setEditing(true)}
            className="group -mx-2 flex min-h-9 w-[calc(100%+16px)] items-center gap-2 rounded-md px-2 text-left text-body text-text-primary hover:bg-subtle"
          >
            <span className="min-w-0 flex-1 truncate">{display}</span>
            <span className="sr-only">, edit {label.toLowerCase()}</span>
            <Pencil className="size-4 shrink-0 text-text-secondary opacity-0 group-hover:opacity-100 group-focus-visible:opacity-100" strokeWidth={1.5} aria-hidden="true" />
          </button>
        ) : (
          <div>
            <div className="flex items-center gap-1">
              {type === "select" && options ? (
                <div className="min-w-0 flex-1">
                  <Select size="sm" label={label} value={draft} options={options} onChange={(v) => save(v)} />
                </div>
              ) : (
                <div className="flex min-w-0 flex-1">
                  {prefix && <span className="inline-flex h-8 items-center rounded-l-md border border-r-0 border-border bg-subtle px-2 text-body-sm text-text-secondary">{prefix}</span>}
                  <input
                    ref={inputRef}
                    id={id}
                    type={type}
                    inputMode={inputMode}
                    value={draft}
                    aria-labelledby={`${id}-label`}
                    aria-invalid={!!error || undefined}
                    aria-describedby={error ? `${id}-error` : undefined}
                    onChange={(e) => {
                      setDraft(e.target.value);
                      if (error) setError(validate?.(e.target.value) ?? null);
                    }}
                    onKeyDown={(e) => {
                      if (e.key === "Enter") {
                        e.preventDefault();
                        save();
                      } else if (e.key === "Escape") {
                        e.preventDefault();
                        e.stopPropagation();
                        cancel();
                      }
                    }}
                    className={cn(inputBase, "h-8 text-body-sm", prefix && "rounded-l-none")}
                  />
                </div>
              )}
              <Button variant="ghost" size="icon-sm" aria-label={`Save ${label.toLowerCase()}`} loading={saving} onClick={() => save()}>
                <Check strokeWidth={1.5} aria-hidden="true" />
              </Button>
              <Button variant="ghost" size="icon-sm" aria-label="Cancel editing" onClick={cancel} disabled={saving}>
                <X strokeWidth={1.5} aria-hidden="true" />
              </Button>
            </div>
            {error && (
              <p id={`${id}-error`} className="mt-1 text-caption font-medium text-danger-fg">
                {error}
              </p>
            )}
          </div>
        )}
      </dd>
    </div>
  );
}
