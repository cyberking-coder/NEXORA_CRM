"use client";

import { FileSpreadsheet, Upload } from "lucide-react";
import { useRef, useState } from "react";
import { createContact, currentUser } from "@/lib/api";
import { parseCsv } from "@/lib/csv";
import { formatCount } from "@/lib/format";
import { isEmail } from "@/lib/form";
import { cn } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Modal } from "@/components/ui/dialog";
import { toast } from "@/components/ui/toast";

interface Parsed {
  fileName: string;
  valid: { firstName: string; lastName: string; email: string; phone: string; city: string }[];
  skipped: number;
}

/** CSV import: columns name, email, phone, city (header row required). */
export function ImportContactsModal({ open, onOpenChange }: { open: boolean; onOpenChange: (o: boolean) => void }) {
  const [parsed, setParsed] = useState<Parsed | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [dragging, setDragging] = useState(false);
  const [busy, setBusy] = useState(false);
  const input = useRef<HTMLInputElement>(null);

  const read = async (file: File) => {
    setError(null);
    if (!/\.csv$/i.test(file.name)) {
      setError("Choose a .csv file.");
      return;
    }
    const rows = parseCsv(await file.text());
    const [header, ...body] = rows;
    const idx = (name: string) => header?.findIndex((h) => h.trim().toLowerCase() === name) ?? -1;
    const iName = idx("name");
    const iEmail = idx("email");
    if (iName < 0 || iEmail < 0) {
      setError("The first row must include “name” and “email” columns.");
      return;
    }
    const valid: Parsed["valid"] = [];
    let skipped = 0;
    body.forEach((r) => {
      const name = (r[iName] ?? "").trim();
      const email = (r[iEmail] ?? "").trim();
      if (!name || !isEmail(email)) {
        skipped++;
        return;
      }
      const [firstName, ...rest] = name.split(/\s+/);
      valid.push({ firstName, lastName: rest.join(" "), email, phone: (r[idx("phone")] ?? "").trim(), city: (r[idx("city")] ?? "").trim() });
    });
    setParsed({ fileName: file.name, valid, skipped });
  };

  const close = (o: boolean) => {
    onOpenChange(o);
    if (!o) {
      setParsed(null);
      setError(null);
    }
  };

  const run = async () => {
    if (!parsed) return;
    setBusy(true);
    let created = 0;
    for (const c of parsed.valid) {
      try {
        await createContact({ ...c, companyId: null, jobTitle: "", leadSource: "Import", ownerId: currentUser().id, status: "New" });
        created++;
      } catch (e) {
        console.error(e);
      }
    }
    setBusy(false);
    toast.success(`Imported ${formatCount(created)} contacts`, { description: created < parsed.valid.length ? `${parsed.valid.length - created} were duplicates and were skipped.` : undefined });
    close(false);
  };

  return (
    <Modal
      open={open}
      onOpenChange={close}
      title="Import contacts"
      description="Upload a CSV with a header row. Required columns: name, email. Optional: phone, city."
      footer={
        <>
          <Button variant="secondary" onClick={() => close(false)} disabled={busy}>
            Cancel
          </Button>
          <Button variant="primary" onClick={run} loading={busy} disabled={!parsed?.valid.length}>
            {parsed?.valid.length ? `Import ${formatCount(parsed.valid.length)} contacts` : "Import contacts"}
          </Button>
        </>
      }
    >
      <div
        onDragOver={(e) => {
          e.preventDefault();
          setDragging(true);
        }}
        onDragLeave={() => setDragging(false)}
        onDrop={(e) => {
          e.preventDefault();
          setDragging(false);
          const f = e.dataTransfer.files[0];
          if (f) read(f);
        }}
        className={cn("flex flex-col items-center rounded-md border-2 border-dashed px-4 py-8 text-center transition-colors duration-fast", dragging ? "border-primary-300 bg-primary-50" : "border-border-strong")}
      >
        <Upload className="size-10 text-text-secondary" strokeWidth={1.5} aria-hidden="true" />
        <p className="mt-3 text-body text-text-primary">Drag a CSV file here</p>
        <p className="mt-1 text-body-sm text-text-secondary">or</p>
        <Button variant="secondary" size="sm" className="mt-2" onClick={() => input.current?.click()}>
          Choose file
        </Button>
        <input ref={input} type="file" accept=".csv,text/csv" className="sr-only" aria-label="Choose CSV file" onChange={(e) => e.target.files?.[0] && read(e.target.files[0])} />
      </div>
      {error && (
        <p role="alert" className="mt-3 text-body-sm text-danger-fg">
          {error}
        </p>
      )}
      {parsed && (
        <div className="mt-4 flex items-center gap-3 rounded-md bg-subtle p-3" aria-live="polite">
          <FileSpreadsheet className="size-5 text-text-secondary" strokeWidth={1.5} aria-hidden="true" />
          <div className="text-body-sm">
            <p className="font-medium text-text-primary">{parsed.fileName}</p>
            <p className="text-text-secondary">
              {formatCount(parsed.valid.length)} ready to import{parsed.skipped ? ` · ${formatCount(parsed.skipped)} rows skipped (missing name or email)` : ""}
            </p>
          </div>
        </div>
      )}
    </Modal>
  );
}
