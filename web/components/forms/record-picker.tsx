"use client";

import { Command } from "cmdk";
import { Check, ChevronDown } from "lucide-react";
import { useEffect, useId, useRef, useState } from "react";
import { lookupRecords, type RecordOption } from "@/lib/api";
import { cn } from "@/lib/utils";
import { inputBase, useField } from "@/components/ui/field";
import { Popover, PopoverContent, PopoverTrigger } from "@/components/ui/popover";

const DEBOUNCE_MS = 200;

/**
 * Searchable picker for a contact or company (D-024). It looks and behaves like <Select>,
 * but asks the server for matches as you type instead of loading every record up front:
 * recent records when the search is empty, up to 20 matches otherwise.
 */
export function RecordPicker({
  type,
  value,
  onChange,
  selectedLabel,
  placeholder,
  label,
  onBlur,
}: {
  type: "contact" | "company";
  value: string | null;
  onChange: (id: string, option: RecordOption) => void;
  /** Name of the record already chosen (e.g. when editing), shown until the list loads. */
  selectedLabel?: string | null;
  placeholder?: string;
  /** Accessible name when not inside a <Field>. */
  label?: string;
  onBlur?: () => void;
}) {
  const [open, setOpen] = useState(false);
  const [term, setTerm] = useState("");
  const [options, setOptions] = useState<RecordOption[]>([]);
  const [state, setState] = useState<"idle" | "loading" | "error">("idle");
  const [chosen, setChosen] = useState<RecordOption | null>(null);
  const field = useField();
  const listId = useId();
  const request = useRef(0);
  const noun = type === "contact" ? "contacts" : "companies";

  useEffect(() => {
    if (!open) return;
    const id = ++request.current;
    setState("loading");
    const t = setTimeout(() => {
      lookupRecords(type, term)
        .then((found) => {
          if (id !== request.current) return;
          setOptions(found);
          setState("idle");
        })
        .catch((e: unknown) => {
          if (id !== request.current) return;
          console.error(e);
          setState("error");
        });
    }, term ? DEBOUNCE_MS : 0);
    return () => clearTimeout(t);
  }, [open, term, type]);

  // A form opened for a record (e.g. "New deal" on a contact) knows only its id: fetch its name.
  useEffect(() => {
    if (!value || selectedLabel || (chosen && chosen.id === value)) return;
    let live = true;
    lookupRecords(type, "", value)
      .then((found) => {
        if (live && found[0]) setChosen(found[0]);
      })
      .catch(console.error);
    return () => {
      live = false;
    };
  }, [value, selectedLabel, chosen, type]);

  const current = (chosen && chosen.id === value ? chosen : options.find((o) => o.id === value)) ?? null;
  const shown = current?.name ?? (value ? selectedLabel : null) ?? null;

  return (
    <Popover
      open={open}
      onOpenChange={(o) => {
        setOpen(o);
        if (!o) {
          setTerm("");
          onBlur?.();
        }
      }}
    >
      <PopoverTrigger asChild>
        <button
          type="button"
          role="combobox"
          aria-expanded={open}
          aria-controls={open ? listId : undefined}
          id={field?.id}
          aria-label={field ? undefined : label}
          aria-describedby={field?.describedBy}
          aria-invalid={field?.invalid || undefined}
          aria-haspopup="listbox"
          className={cn(inputBase, "flex h-control items-center justify-between gap-2 text-left")}
        >
          <span className={cn("min-w-0 truncate", !shown && "text-text-placeholder")}>{shown ?? placeholder ?? `Search ${noun}`}</span>
          <ChevronDown className="size-4 shrink-0 text-text-secondary" strokeWidth={1.5} aria-hidden="true" />
        </button>
      </PopoverTrigger>
      <PopoverContent id={listId} className="w-[var(--radix-popover-trigger-width)] min-w-56 p-0">
        <Command label={label ?? `Choose from ${noun}`} loop shouldFilter={false} className="flex max-h-80 flex-col">
          <div className="border-b border-divider p-1">
            <Command.Input
              value={term}
              onValueChange={setTerm}
              placeholder={`Search ${noun}…`}
              aria-label={`Search ${noun}`}
              className="h-9 w-full rounded-sm bg-transparent px-2 text-body text-text-primary outline-none placeholder:text-text-placeholder"
            />
          </div>
          <Command.List className="overflow-y-auto p-1 scrollbar-thin" aria-busy={state === "loading" || undefined}>
            {state === "error" ? (
              <div role="alert" className="px-2 py-3 text-body-sm text-danger-fg">
                Couldn’t load {noun}. Close and try again.
              </div>
            ) : options.length === 0 ? (
              <div className="px-2 py-3 text-body-sm text-text-secondary" aria-live="polite">
                {state === "loading" ? "Searching…" : term ? "No matches" : `No ${noun} yet`}
              </div>
            ) : (
              options.map((o) => (
                <Command.Item
                  key={o.id}
                  value={o.id}
                  onSelect={() => {
                    setChosen(o);
                    onChange(o.id, o);
                    setOpen(false);
                    setTerm("");
                    onBlur?.();
                  }}
                  aria-selected={o.id === value}
                  className="flex min-h-9 cursor-pointer items-center gap-2 rounded-sm px-2 text-body text-text-primary data-[selected=true]:bg-subtle coarse:min-h-11"
                >
                  <span className="min-w-0 flex-1">
                    <span className="block truncate">{o.name}</span>
                    {o.detail && <span className="block truncate text-caption font-normal text-text-secondary">{o.detail}</span>}
                  </span>
                  <Check className={cn("size-4 shrink-0 text-primary-600", o.id !== value && "invisible")} strokeWidth={2} aria-hidden="true" />
                </Command.Item>
              ))
            )}
          </Command.List>
        </Command>
      </PopoverContent>
    </Popover>
  );
}
