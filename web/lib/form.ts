"use client";

import { useCallback, useMemo, useState } from "react";

export type Errors<T> = Partial<Record<keyof T, string>>;

/**
 * Form state per spec 7: validate a field on blur, then on every change once touched.
 * `submit` touches every field and returns false when invalid (callers focus the first error).
 */
export function useForm<T extends object>(initial: T, validate: (values: T) => Errors<T>) {
  const [values, setValues] = useState<T>(initial);
  const [touched, setTouched] = useState<Partial<Record<keyof T, boolean>>>({});
  const [submitted, setSubmitted] = useState(false);
  const [initialValues, setInitialValues] = useState(initial);

  const allErrors = useMemo(() => validate(values), [values, validate]);
  const errors = useMemo(() => {
    const out: Errors<T> = {};
    (Object.keys(allErrors) as (keyof T)[]).forEach((k) => {
      if (touched[k] || submitted) out[k] = allErrors[k];
    });
    return out;
  }, [allErrors, touched, submitted]);

  const set = useCallback(<K extends keyof T>(key: K, value: T[K]) => setValues((v) => ({ ...v, [key]: value })), []);
  const blur = useCallback((key: keyof T) => setTouched((t) => ({ ...t, [key]: true })), []);
  const dirty = useMemo(() => JSON.stringify(values) !== JSON.stringify(initialValues), [values, initialValues]);

  const submit = useCallback(() => {
    setSubmitted(true);
    return Object.keys(allErrors).length === 0;
  }, [allErrors]);

  const reset = useCallback((next?: T) => {
    setValues(next ?? initial);
    setInitialValues(next ?? initial);
    setTouched({});
    setSubmitted(false);
  }, [initial]);

  /** Helper to wire a text input. */
  const bind = useCallback(
    <K extends keyof T>(key: K) => ({
      value: (values[key] ?? "") as string,
      onChange: (e: { target: { value: string } }) => set(key, e.target.value as T[K]),
      onBlur: () => blur(key),
    }),
    [values, set, blur],
  );

  return { values, set, blur, errors, allErrors, submitted, dirty, submit, reset, bind };
}

export const isEmail = (v: string) => /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v.trim());
export const isIndianMobile = (v: string) => /^[6-9]\d{9}$/.test(v.replace(/\D/g, "").replace(/^91(?=\d{10}$)/, ""));

/** Focus the first invalid control after a failed submit. */
export function focusFirstError(container: HTMLElement | null) {
  requestAnimationFrame(() => {
    const el = container?.querySelector<HTMLElement>("[aria-invalid='true']");
    el?.focus();
  });
}

/** Parse "12,45,000.50" style input into a number. */
export function parseAmount(v: string): number {
  const n = Number(v.replace(/[,\s₹]/g, ""));
  return Number.isFinite(n) ? n : NaN;
}

/** yyyy-mm-dd for <input type="date"> in IST. */
export function toDateInput(value: Date | string | number): string {
  const d = new Date(value);
  return new Intl.DateTimeFormat("en-CA", { timeZone: "Asia/Kolkata", year: "numeric", month: "2-digit", day: "2-digit" }).format(d);
}
/** IST midday ISO from a yyyy-mm-dd string (avoids timezone day shifts). */
export function fromDateInput(v: string): string {
  return new Date(`${v}T12:00:00+05:30`).toISOString();
}
