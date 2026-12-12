"use client";

import { CircleAlert, CircleCheck, FileSpreadsheet, Upload } from "lucide-react";
import { useEffect, useRef, useState } from "react";
import { ApiError, getImport, importReportUrl, previewImport, runImport, startImport, undoImport, type DuplicatePolicy, type ImportJob, type ImportPreview } from "@/lib/api";
import { formatCount } from "@/lib/format";
import { cn, pluralize } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Modal } from "@/components/ui/dialog";
import { Field } from "@/components/ui/field";
import { ProgressBar } from "@/components/ui/progress";
import { Select } from "@/components/ui/select";
import { toast } from "@/components/ui/toast";

type Step = "upload" | "map" | "preview" | "running" | "done";

const SKIP = "__skip";
const POLICIES: { value: DuplicatePolicy; label: string; description: string }[] = [
  { value: "skip", label: "Skip them", description: "Keep the existing contact as it is." },
  { value: "update", label: "Update them", description: "Fill in the existing contact from the file." },
  { value: "create", label: "Create new ones", description: "Add a second contact anyway." },
];
// Progress checks count towards the 120 requests a minute each person may make.
const POLL_MS = 3000;

const message = (e: unknown, fallback: string) => (e instanceof ApiError ? e.message : fallback);

/**
 * Contact import (spec §7): upload a CSV → match its columns to contact fields → preview the
 * first 20 rows and the counts → run it (in the background on the live API) → result, with a
 * report of the rows that failed and Undo for the contacts it created.
 */
export function ImportContactsModal({ open, onOpenChange }: { open: boolean; onOpenChange: (o: boolean) => void }) {
  const [step, setStep] = useState<Step>("upload");
  const [fileName, setFileName] = useState("");
  const [job, setJob] = useState<ImportJob | null>(null);
  const [mapping, setMapping] = useState<Record<string, string | null>>({});
  const [policy, setPolicy] = useState<DuplicatePolicy>("skip");
  const [preview, setPreview] = useState<ImportPreview | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [dragging, setDragging] = useState(false);
  const input = useRef<HTMLInputElement>(null);

  const reset = () => {
    setStep("upload");
    setFileName("");
    setJob(null);
    setMapping({});
    setPolicy("skip");
    setPreview(null);
    setError(null);
    setBusy(false);
  };

  const close = (o: boolean) => {
    // A running import carries on in the background; closing only hides it.
    onOpenChange(o);
    if (!o) reset();
  };

  // While the import runs, follow its progress.
  useEffect(() => {
    if (step !== "running" || !job) return;
    let stopped = false;
    const tick = async () => {
      try {
        const next = await getImport(job.id);
        if (stopped) return;
        setJob(next);
        if (next.status === "completed" || next.status === "failed") {
          setStep("done");
          return;
        }
      } catch (e) {
        console.error(e);
      }
      if (!stopped) timer = setTimeout(tick, POLL_MS);
    };
    let timer = setTimeout(tick, POLL_MS);
    return () => {
      stopped = true;
      clearTimeout(timer);
    };
  }, [step, job?.id]); // eslint-disable-line react-hooks/exhaustive-deps

  const upload = async (file: File) => {
    setError(null);
    if (!/\.csv$/i.test(file.name)) {
      setError("Choose a .csv file.");
      return;
    }
    setFileName(file.name);
    setBusy(true);
    try {
      const created = await startImport(file);
      setJob(created);
      setMapping(created.mapping);
      setStep("map");
    } catch (e) {
      console.error(e);
      setError(message(e, "Couldn’t read the file. Try again."));
    } finally {
      setBusy(false);
    }
  };

  const mapped = new Set(Object.values(mapping).filter(Boolean));
  const missing = (job?.fields ?? []).filter((f) => f.required && !mapped.has(f.key) && !(f.key === "first_name" && mapped.has("name")));

  const runPreview = async () => {
    if (!job) return;
    setError(null);
    setBusy(true);
    try {
      setPreview(await previewImport(job.id, mapping, policy));
      setStep("preview");
    } catch (e) {
      console.error(e);
      setError(message(e, "Couldn’t check the file. Try again."));
    } finally {
      setBusy(false);
    }
  };

  const run = async () => {
    if (!job) return;
    setError(null);
    setBusy(true);
    try {
      const started = await runImport(job.id);
      setJob(started);
      setStep(started.status === "completed" || started.status === "failed" ? "done" : "running");
    } catch (e) {
      console.error(e);
      setError(message(e, "Couldn’t start the import. Try again."));
    } finally {
      setBusy(false);
    }
  };

  const undo = async () => {
    if (!job) return;
    setBusy(true);
    try {
      const undone = await undoImport(job.id);
      setJob(undone);
      toast.success(`Removed ${formatCount(job.created)} imported ${pluralize(job.created, "contact")}`);
      close(false);
    } catch (e) {
      console.error(e);
      toast.error("Couldn’t undo the import", { description: message(e, "Try again in a moment."), onRetry: undo });
    } finally {
      setBusy(false);
    }
  };

  const downloadReport = async () => {
    if (!job) return;
    try {
      const url = await importReportUrl(job.id);
      const a = document.createElement("a");
      a.href = url;
      a.download = `import-problems-${job.id}.csv`;
      document.body.appendChild(a);
      a.click();
      a.remove();
    } catch (e) {
      console.error(e);
      toast.error("Couldn’t download the report", { description: message(e, "Try again in a moment.") });
    }
  };

  const fieldOptions = [{ value: SKIP, label: "Don’t import" }, ...(job?.fields ?? []).map((f) => ({ value: f.key, label: f.required ? `${f.label} (required)` : f.label }))];
  const sampleOf = (col: string) => {
    const i = job?.columns.indexOf(col) ?? -1;
    return job?.sample.map((r) => r[i]).find((v) => v && v.trim()) ?? "";
  };
  const labelOf = (key: string) => job?.fields.find((f) => f.key === key)?.label ?? key;

  const descriptions: Record<Step, string> = {
    upload: "Upload a CSV with a header row, up to 50,000 rows. You’ll match the columns next.",
    map: "Match each column in your file to a contact field.",
    preview: "Check the first rows before anything is imported.",
    running: "Importing in the background. You can close this window.",
    done: job?.status === "failed" ? "The import stopped." : "The import has finished.",
  };

  const footer = (() => {
    switch (step) {
      case "upload":
        return (
          <Button variant="secondary" onClick={() => close(false)}>
            Cancel
          </Button>
        );
      case "map":
        return (
          <>
            <Button variant="secondary" onClick={reset} disabled={busy}>
              Back
            </Button>
            <Button variant="primary" onClick={runPreview} loading={busy} disabled={missing.length > 0}>
              Preview import
            </Button>
          </>
        );
      case "preview":
        return (
          <>
            <Button variant="secondary" onClick={() => setStep("map")} disabled={busy}>
              Back
            </Button>
            <Button variant="primary" onClick={run} loading={busy} disabled={!preview?.valid}>
              {preview?.valid ? `Import ${formatCount(preview.valid)} ${pluralize(preview.valid, "row")}` : "Nothing to import"}
            </Button>
          </>
        );
      case "running":
        return (
          <Button variant="secondary" onClick={() => close(false)}>
            Close
          </Button>
        );
      case "done":
        return (
          <>
            {job?.canUndo && (
              <Button variant="secondary" onClick={undo} loading={busy}>
                Undo import
              </Button>
            )}
            <Button variant="primary" onClick={() => close(false)}>
              Done
            </Button>
          </>
        );
    }
  })();

  return (
    <Modal open={open} onOpenChange={close} title="Import contacts" description={descriptions[step]} size={step === "map" || step === "preview" ? "lg" : "md"} footer={footer}>
      {step === "upload" && (
        <>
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
              if (f && !busy) upload(f);
            }}
            className={cn("flex flex-col items-center rounded-md border-2 border-dashed px-4 py-8 text-center transition-colors duration-fast", dragging ? "border-primary-300 bg-primary-50" : "border-border-strong")}
            aria-busy={busy || undefined}
          >
            {busy ? (
              <>
                <FileSpreadsheet className="size-10 text-text-secondary" strokeWidth={1.5} aria-hidden="true" />
                <p className="mt-3 text-body text-text-primary" aria-live="polite">
                  Uploading and checking {fileName}…
                </p>
              </>
            ) : (
              <>
                <Upload className="size-10 text-text-secondary" strokeWidth={1.5} aria-hidden="true" />
                <p className="mt-3 text-body text-text-primary">Drag a CSV file here</p>
                <p className="mt-1 text-body-sm text-text-secondary">or</p>
                <Button variant="secondary" size="sm" className="mt-2" onClick={() => input.current?.click()}>
                  Choose file
                </Button>
              </>
            )}
            <input
              ref={input}
              type="file"
              accept=".csv,text/csv"
              className="sr-only"
              aria-label="Choose CSV file"
              onChange={(e) => {
                const f = e.target.files?.[0];
                e.target.value = "";
                if (f) upload(f);
              }}
            />
          </div>
        </>
      )}

      {step === "map" && job && (
        <div className="flex flex-col gap-4">
          <p className="flex items-center gap-2 text-body-sm text-text-secondary">
            <FileSpreadsheet className="size-4 shrink-0" strokeWidth={1.5} aria-hidden="true" />
            <span className="truncate">
              {fileName} · {formatCount(job.totalRows)} {pluralize(job.totalRows, "row")}
            </span>
          </p>
          <div className="max-h-[45dvh] overflow-auto rounded-md border border-border scrollbar-thin" role="region" aria-label="Columns in the file" tabIndex={0}>
            <table className="w-full border-separate border-spacing-0 text-body-sm">
              <caption className="sr-only">Match columns to fields</caption>
              <thead className="sticky top-0 z-10 bg-surface">
                <tr>
                  <th scope="col" className="h-10 border-b border-border px-3 text-left text-caption font-medium text-text-secondary">
                    Column in file
                  </th>
                  <th scope="col" className="h-10 border-b border-border px-3 text-left text-caption font-medium text-text-secondary max-sm:hidden">
                    Example
                  </th>
                  <th scope="col" className="h-10 w-56 border-b border-border px-3 text-left text-caption font-medium text-text-secondary">
                    Import as
                  </th>
                </tr>
              </thead>
              <tbody>
                {job.columns.map((col) => (
                  <tr key={col}>
                    <td className="border-b border-divider px-3 py-2 font-medium text-text-primary">{col}</td>
                    <td className="max-w-48 truncate border-b border-divider px-3 py-2 text-text-secondary max-sm:hidden" title={sampleOf(col)}>
                      {sampleOf(col)}
                    </td>
                    <td className="border-b border-divider px-3 py-2">
                      <Select
                        size="sm"
                        label={`Import “${col}” as`}
                        value={mapping[col] ?? SKIP}
                        options={fieldOptions}
                        onChange={(v) => {
                          // A field can take one column: picking it here frees it elsewhere.
                          const next = Object.fromEntries(Object.entries(mapping).map(([c, k]) => [c, v !== SKIP && k === v ? null : k]));
                          setMapping({ ...next, [col]: v === SKIP ? null : v });
                        }}
                      />
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <Field label="Contacts that already exist (same email or phone)">
            <Select<DuplicatePolicy> value={policy} onChange={setPolicy} options={POLICIES.map((p) => ({ value: p.value, label: p.label, description: p.description }))} />
          </Field>
          {missing.length > 0 && (
            <p role="alert" className="text-body-sm text-danger-fg">
              Match a column to {missing.map((f) => f.label).join(", ")} (or to Full name).
            </p>
          )}
        </div>
      )}

      {step === "preview" && preview && (
        <div className="flex flex-col gap-4">
          <dl className="grid grid-cols-2 gap-3 sm:grid-cols-4">
            {[
              { label: "Ready to import", value: preview.valid },
              { label: "With problems", value: preview.invalid },
              { label: "Already exist", value: preview.existing },
              { label: "Repeated in file", value: preview.duplicatesInFile },
            ].map((s) => (
              <div key={s.label} className="rounded-md bg-subtle p-3">
                <dt className="text-caption font-medium text-text-secondary">{s.label}</dt>
                <dd className="mt-1 text-metric text-text-primary tabular">{formatCount(s.value)}</dd>
              </div>
            ))}
          </dl>
          <p className="text-body-sm text-text-secondary">
            Existing contacts: {POLICIES.find((p) => p.value === policy)?.label.toLowerCase()}. Rows with problems are skipped and listed in a report.
          </p>
          <div className="max-h-[40dvh] overflow-auto rounded-md border border-border scrollbar-thin" role="region" aria-label="First rows of the import" tabIndex={0}>
            <table className="w-full border-separate border-spacing-0 text-body-sm">
              <caption className="sr-only">First rows of the import</caption>
              <thead className="sticky top-0 z-10 bg-surface">
                <tr>
                  <th scope="col" className="h-10 w-16 border-b border-border px-3 text-left text-caption font-medium text-text-secondary">
                    Row
                  </th>
                  <th scope="col" className="h-10 border-b border-border px-3 text-left text-caption font-medium text-text-secondary">
                    Will import
                  </th>
                </tr>
              </thead>
              <tbody>
                {preview.rows.map((r) => (
                  <tr key={r.row}>
                    <td className="border-b border-divider px-3 py-2 align-top text-text-secondary tabular">{r.row}</td>
                    <td className="border-b border-divider px-3 py-2">
                      {r.error ? (
                        <span className="flex items-center gap-1.5 text-danger-fg">
                          <CircleAlert className="size-4 shrink-0" strokeWidth={1.5} aria-hidden="true" />
                          {r.error}
                        </span>
                      ) : (
                        <span className="block truncate text-text-primary">
                          {Object.entries(r.values)
                            .filter(([, v]) => v !== null && v !== "" && typeof v !== "object")
                            .map(([k, v]) => `${labelOf(k)}: ${String(v)}`)
                            .join(" · ")}
                        </span>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {step === "running" && job && (
        <div className="flex flex-col gap-2" aria-live="polite">
          <p className="text-body text-text-primary">
            {job.status === "queued" ? "Waiting to start…" : `Imported ${formatCount(job.processedRows)} of ${formatCount(job.totalRows)} rows`}
          </p>
          <ProgressBar value={job.processedRows} max={job.totalRows || 1} label="Import progress" />
        </div>
      )}

      {step === "done" && job && (
        <div className="flex flex-col gap-4" aria-live="polite">
          {job.status === "failed" ? (
            <p role="alert" className="flex items-start gap-2 text-body text-danger-fg">
              <CircleAlert className="mt-0.5 size-5 shrink-0" strokeWidth={1.5} aria-hidden="true" />
              {job.error ?? "The import couldn’t finish."}
            </p>
          ) : (
            <p className="flex items-start gap-2 text-body text-text-primary">
              <CircleCheck className="mt-0.5 size-5 shrink-0 text-success-fg" strokeWidth={1.5} aria-hidden="true" />
              {formatCount(job.created)} {pluralize(job.created, "contact")} added, {formatCount(job.updated)} updated.
            </p>
          )}
          <ul className="text-body-sm text-text-secondary">
            <li>{formatCount(job.skipped)} skipped as duplicates</li>
            <li>{formatCount(job.failed)} with problems</li>
          </ul>
          {job.hasReport && (
            <Button variant="link" size="sm" className="self-start" onClick={downloadReport}>
              Download the problem report
            </Button>
          )}
        </div>
      )}

      {error && (
        <p role="alert" className="mt-3 text-body-sm text-danger-fg">
          {error}
        </p>
      )}
    </Modal>
  );
}
