"use client";

import { useState, type ReactNode } from "react";
import { Button } from "@/components/ui/button";
import { ConfirmDialog, Modal } from "@/components/ui/dialog";

/**
 * Modal wrapper for forms: warns before discarding unsaved changes (spec 7), keeps the
 * user's input on failure, primary action last.
 */
export function FormModal({
  open,
  onOpenChange,
  title,
  description,
  dirty,
  size = "md",
  children,
  submitLabel,
  submitting,
  onSubmit,
  secondaryAction,
  formId,
}: {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  title: string;
  description?: string;
  dirty: boolean;
  size?: "md" | "lg";
  children: ReactNode;
  submitLabel: string;
  submitting: boolean;
  onSubmit: () => void;
  secondaryAction?: ReactNode;
  formId: string;
}) {
  const [confirmDiscard, setConfirmDiscard] = useState(false);
  const requestClose = (next: boolean) => {
    if (!next && dirty && !submitting) {
      setConfirmDiscard(true);
      return;
    }
    if (!submitting) onOpenChange(next);
  };
  return (
    <>
      <Modal
        open={open}
        onOpenChange={requestClose}
        title={title}
        description={description}
        size={size}
        footer={
          <>
            <Button variant="secondary" onClick={() => requestClose(false)} disabled={submitting}>
              Cancel
            </Button>
            {secondaryAction}
            <Button variant="primary" type="submit" form={formId} loading={submitting}>
              {submitLabel}
            </Button>
          </>
        }
      >
        <form
          id={formId}
          noValidate
          onSubmit={(e) => {
            e.preventDefault();
            onSubmit();
          }}
          className="flex flex-col gap-4"
        >
          {children}
        </form>
      </Modal>
      <ConfirmDialog
        open={confirmDiscard}
        onOpenChange={setConfirmDiscard}
        title="Discard unsaved changes?"
        body="The details you entered will be lost."
        confirmLabel="Discard changes"
        onConfirm={() => {
          setConfirmDiscard(false);
          onOpenChange(false);
        }}
      />
    </>
  );
}

export function FormSection({ title, children }: { title?: string; children: ReactNode }) {
  return (
    <div className="flex flex-col gap-4">
      {title && <h3 className="text-h3 text-text-primary">{title}</h3>}
      {children}
    </div>
  );
}

/** Two columns only for short paired fields on ≥ 1024px (spec 7). */
export function FieldPair({ children }: { children: ReactNode }) {
  return <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">{children}</div>;
}
