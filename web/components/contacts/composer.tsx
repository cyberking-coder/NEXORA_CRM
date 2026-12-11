"use client";

import { Paperclip } from "lucide-react";
import { useRef, useState } from "react";
import { addActivity, teamMembers, uploadDocuments } from "@/lib/api";
import type { ActivityType } from "@/lib/types";
import { cn } from "@/lib/utils";
import { Avatar } from "@/components/ui/avatar";
import { Button } from "@/components/ui/button";
import { inputBase } from "@/components/ui/field";
import { SegmentedControl } from "@/components/ui/segmented-control";
import { toast } from "@/components/ui/toast";

type ComposerType = Extract<ActivityType, "note" | "call" | "meeting">;

/**
 * Composer (spec 8.3): textarea with @mentions, type selector (Note, Call, Meeting), attach,
 * Save. The user's text is kept if saving fails.
 */
export function Composer({ contactId, defaultType = "note", lockType, textareaId }: { contactId: string; defaultType?: ComposerType; lockType?: boolean; textareaId?: string }) {
  const [type, setType] = useState<ComposerType>(defaultType);
  const [text, setText] = useState("");
  const [files, setFiles] = useState<File[]>([]);
  const [saving, setSaving] = useState(false);
  const [mention, setMention] = useState<{ query: string; start: number } | null>(null);
  const [active, setActive] = useState(0);
  const ref = useRef<HTMLTextAreaElement>(null);
  const fileRef = useRef<HTMLInputElement>(null);
  const people = mention ? teamMembers().filter((m) => m.name.toLowerCase().includes(mention.query.toLowerCase())).slice(0, 5) : [];

  const onChange = (value: string, caret: number) => {
    setText(value);
    const before = value.slice(0, caret);
    const m = /(^|\s)@([\p{L}]*)$/u.exec(before);
    if (m) {
      setMention({ query: m[2], start: caret - m[2].length - 1 });
      setActive(0);
    } else setMention(null);
  };
  const insertMention = (name: string) => {
    if (!mention) return;
    const caret = ref.current?.selectionStart ?? text.length;
    const next = `${text.slice(0, mention.start)}@${name} ${text.slice(caret)}`;
    setText(next);
    setMention(null);
    requestAnimationFrame(() => {
      const pos = mention.start + name.length + 2;
      ref.current?.focus();
      ref.current?.setSelectionRange(pos, pos);
    });
  };

  const save = async () => {
    if (!text.trim() && !files.length) return;
    setSaving(true);
    try {
      if (text.trim()) await addActivity(contactId, type, text.trim());
      if (files.length) await uploadDocuments(contactId, files.map((f) => ({ name: f.name, size: f.size })));
      toast.success(type === "note" ? "Note saved" : type === "call" ? "Call logged" : "Meeting logged");
      setText("");
      setFiles([]);
    } catch (e) {
      console.error(e);
      toast.error("Couldn’t save", { description: "Your text is still in the composer.", onRetry: save });
    } finally {
      setSaving(false);
    }
  };

  const placeholder = type === "note" ? "Write a note. Type @ to mention a teammate." : type === "call" ? "What was discussed on the call?" : "Summarise the meeting.";
  return (
    <div className="rounded-lg border border-border bg-subtle p-3">
      {!lockType && (
        <SegmentedControl<ComposerType>
          label="Activity type"
          className="mb-2"
          options={[
            { value: "note", label: "Note" },
            { value: "call", label: "Call" },
            { value: "meeting", label: "Meeting" },
          ]}
          value={type}
          onChange={setType}
        />
      )}
      <div className="relative">
        <label htmlFor={textareaId ?? `composer-${contactId}`} className="sr-only">
          {type === "note" ? "Note" : type === "call" ? "Call summary" : "Meeting summary"}
        </label>
        <textarea
          ref={ref}
          id={textareaId ?? `composer-${contactId}`}
          value={text}
          rows={3}
          placeholder={placeholder}
          role="combobox"
          aria-expanded={!!mention && people.length > 0}
          aria-controls={`${contactId}-mentions`}
          aria-autocomplete="list"
          aria-activedescendant={mention && people[active] ? `${contactId}-mention-${people[active].id}` : undefined}
          onChange={(e) => onChange(e.target.value, e.target.selectionStart)}
          onKeyDown={(e) => {
            if (mention && people.length) {
              if (e.key === "ArrowDown") {
                e.preventDefault();
                setActive((a) => (a + 1) % people.length);
              } else if (e.key === "ArrowUp") {
                e.preventDefault();
                setActive((a) => (a - 1 + people.length) % people.length);
              } else if (e.key === "Enter" || e.key === "Tab") {
                e.preventDefault();
                insertMention(people[active].name);
              } else if (e.key === "Escape") {
                e.stopPropagation();
                setMention(null);
              }
            } else if (e.key === "Enter" && (e.metaKey || e.ctrlKey)) {
              e.preventDefault();
              save();
            }
          }}
          className={cn(inputBase, "min-h-20 resize-y bg-surface py-2")}
        />
        {mention && people.length > 0 && (
          <ul id={`${contactId}-mentions`} role="listbox" aria-label="Mention a teammate" className="absolute left-2 top-full z-dropdown mt-1 w-64 rounded-md border border-border bg-surface p-1 shadow-popover">
            {people.map((p, i) => (
              <li
                key={p.id}
                id={`${contactId}-mention-${p.id}`}
                role="option"
                aria-selected={i === active}
                onMouseDown={(e) => {
                  e.preventDefault();
                  insertMention(p.name);
                }}
                className={cn("flex h-9 cursor-pointer items-center gap-2 rounded-sm px-2 text-body", i === active && "bg-subtle")}
              >
                <Avatar name={p.name} size={24} decorative />
                {p.name}
              </li>
            ))}
          </ul>
        )}
      </div>
      {files.length > 0 && (
        <ul className="mt-2 flex flex-wrap gap-2" aria-label="Attachments">
          {files.map((f, i) => (
            <li key={i} className="inline-flex h-7 items-center gap-1 rounded-full bg-neutral-bg pl-3 pr-1 text-caption font-medium text-neutral-fg">
              <span className="max-w-40 truncate">{f.name}</span>
              <button type="button" className="inline-flex size-6 items-center justify-center rounded-full hover:bg-border" aria-label={`Remove ${f.name}`} onClick={() => setFiles(files.filter((_, j) => j !== i))}>
                ×
              </button>
            </li>
          ))}
        </ul>
      )}
      <div className="mt-2 flex items-center justify-between gap-2">
        <Button variant="ghost" size="sm" icon={<Paperclip strokeWidth={1.5} aria-hidden="true" />} onClick={() => fileRef.current?.click()}>
          Attach
        </Button>
        <input ref={fileRef} type="file" multiple className="sr-only" tabIndex={-1} aria-hidden="true" onChange={(e) => setFiles([...files, ...Array.from(e.target.files ?? [])])} />
        <div className="flex items-center gap-3">
          <span className="hidden text-caption text-text-secondary sm:inline">Ctrl Enter to save</span>
          <Button variant="secondary" size="sm" loading={saving} disabled={!text.trim() && !files.length} onClick={save}>
            Save
          </Button>
        </div>
      </div>
    </div>
  );
}
