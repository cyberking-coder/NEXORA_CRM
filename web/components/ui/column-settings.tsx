"use client";

import { ArrowDown, ArrowUp, Columns3Cog } from "lucide-react";
import { Button } from "./button";
import { Checkbox } from "./checkbox";
import { Popover, PopoverContent, PopoverTrigger } from "./popover";

export interface ColumnSetting {
  id: string;
  label: string;
  visible: boolean;
  required?: boolean;
}

/** Column settings: show/hide and reorder with buttons (keyboard accessible) — spec 8.2. */
export function ColumnSettings({ columns, onChange, onReset }: { columns: ColumnSetting[]; onChange: (cols: ColumnSetting[]) => void; onReset: () => void }) {
  const move = (index: number, delta: number) => {
    const next = [...columns];
    const [item] = next.splice(index, 1);
    next.splice(index + delta, 0, item);
    onChange(next);
  };
  return (
    <Popover>
      <PopoverTrigger asChild>
        <Button variant="secondary" size="sm" icon={<Columns3Cog strokeWidth={1.5} aria-hidden="true" />}>
          Columns
        </Button>
      </PopoverTrigger>
      <PopoverContent align="end" className="w-72 p-2">
        <p className="px-2 pb-2 pt-1 text-caption font-medium text-text-secondary">Show and reorder columns</p>
        <ul className="flex flex-col">
          {columns.map((c, i) => (
            <li key={c.id} className="flex min-h-9 items-center gap-2 rounded-sm px-2 hover:bg-subtle">
              <Checkbox
                id={`col-${c.id}`}
                checked={c.visible}
                disabled={c.required}
                onCheckedChange={(v) => onChange(columns.map((x) => (x.id === c.id ? { ...x, visible: !!v } : x)))}
              />
              <label htmlFor={`col-${c.id}`} className="flex-1 cursor-pointer truncate text-body text-text-primary">
                {c.label}
              </label>
              <Button variant="ghost" size="icon-sm" aria-label={`Move ${c.label} up`} disabled={i === 0} onClick={() => move(i, -1)}>
                <ArrowUp strokeWidth={1.5} aria-hidden="true" />
              </Button>
              <Button variant="ghost" size="icon-sm" aria-label={`Move ${c.label} down`} disabled={i === columns.length - 1} onClick={() => move(i, 1)}>
                <ArrowDown strokeWidth={1.5} aria-hidden="true" />
              </Button>
            </li>
          ))}
        </ul>
        <div className="mt-1 border-t border-divider pt-1">
          <Button variant="ghost" size="sm" className="w-full" onClick={onReset}>
            Reset to default
          </Button>
        </div>
      </PopoverContent>
    </Popover>
  );
}
