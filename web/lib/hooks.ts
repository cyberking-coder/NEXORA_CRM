"use client";

import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { useCallback, useEffect, useMemo, useRef, useState, useSyncExternalStore } from "react";
import { ApiError, subscribe } from "@/lib/api";
import { breakpoints, SKELETON_DELAY_MS } from "@/lib/tokens";

// ── Data fetching ───────────────────────────────────────────────────────────────────────

export type QueryStatus = "loading" | "success" | "error";

export interface QueryResult<T> {
  data: T | undefined;
  status: QueryStatus;
  error: ApiError | null;
  /** True once loading has lasted longer than 200 ms (spec 9: avoid skeleton flicker). */
  showSkeleton: boolean;
  retry: () => void;
  /** Replace data locally (optimistic updates). */
  setData: (updater: (prev: T | undefined) => T | undefined) => void;
  /** With `keepPrevious`: a new key is loading while the previous data stays on screen. */
  fetching: boolean;
}

export interface QueryOptions {
  /** When the key changes, keep showing the previous data until the new data arrives (paged lists). */
  keepPrevious?: boolean;
}

/**
 * Minimal query hook: runs `fetcher` when `key` changes, refetches silently after any
 * mutation (via the API change subscription) and logs failures to the console only.
 */
export function useQuery<T>(key: string, fetcher: () => Promise<T>, options: QueryOptions = {}): QueryResult<T> {
  const [data, setDataState] = useState<T | undefined>(undefined);
  const [status, setStatus] = useState<QueryStatus>("loading");
  const [error, setError] = useState<ApiError | null>(null);
  const [attempt, setAttempt] = useState(0);
  const [fetching, setFetching] = useState(false);
  const fetcherRef = useRef(fetcher);
  fetcherRef.current = fetcher;
  const requestId = useRef(0);
  const hasData = useRef(false);
  const keepPrevious = !!options.keepPrevious;

  const run = useCallback((silent: boolean) => {
    const id = ++requestId.current;
    if (!silent) {
      if (keepPrevious && hasData.current) setFetching(true);
      else setStatus("loading");
      setError(null);
    }
    fetcherRef
      .current()
      .then((result) => {
        if (id !== requestId.current) return;
        hasData.current = true;
        setDataState(result);
        setStatus("success");
        setError(null);
        setFetching(false);
      })
      .catch((err: unknown) => {
        if (id !== requestId.current) return;
        console.error(`[nexora] query "${key}" failed`, err);
        setFetching(false);
        if (silent) return;
        hasData.current = false;
        setError(err instanceof ApiError ? err : new ApiError(String(err)));
        setStatus("error");
      });
  }, [key, keepPrevious]);

  useEffect(() => {
    run(false);
  }, [run, attempt]);

  useEffect(() => subscribe(() => run(true)), [run]);

  const showSkeleton = useDelayedFlag(status === "loading", SKELETON_DELAY_MS);
  const retry = useCallback(() => setAttempt((a) => a + 1), []);
  const setData = useCallback((updater: (prev: T | undefined) => T | undefined) => setDataState(updater), []);

  return { data, status, error, showSkeleton, retry, setData, fetching };
}

/** Returns true only after `active` has been true for `delay` ms. */
export function useDelayedFlag(active: boolean, delay: number) {
  const [flag, setFlag] = useState(false);
  useEffect(() => {
    if (!active) {
      setFlag(false);
      return;
    }
    const t = setTimeout(() => setFlag(true), delay);
    return () => clearTimeout(t);
  }, [active, delay]);
  return flag;
}

// ── Environment ─────────────────────────────────────────────────────────────────────────

export function useMediaQuery(query: string, serverValue = false) {
  return useSyncExternalStore(
    (cb) => {
      const mql = window.matchMedia(query);
      mql.addEventListener("change", cb);
      return () => mql.removeEventListener("change", cb);
    },
    () => window.matchMedia(query).matches,
    () => serverValue,
  );
}

export type Viewport = "mobile" | "tablet" | "laptop" | "desktop";
export function useViewport(): Viewport {
  const tablet = useMediaQuery(`(min-width: ${breakpoints.tablet}px)`, true);
  const laptop = useMediaQuery(`(min-width: ${breakpoints.laptop}px)`, true);
  const desktop = useMediaQuery(`(min-width: ${breakpoints.desktop}px)`, true);
  return desktop ? "desktop" : laptop ? "laptop" : tablet ? "tablet" : "mobile";
}

export function useReducedMotion() {
  return useMediaQuery("(prefers-reduced-motion: reduce)");
}

export function useLocalStorage<T>(key: string, initial: T): [T, (value: T) => void] {
  const [value, setValue] = useState<T>(initial);
  useEffect(() => {
    try {
      const raw = window.localStorage.getItem(key);
      if (raw !== null) setValue(JSON.parse(raw) as T);
    } catch {
      /* ignore unavailable storage */
    }
  }, [key]);
  const set = useCallback(
    (next: T) => {
      setValue(next);
      try {
        window.localStorage.setItem(key, JSON.stringify(next));
      } catch {
        /* ignore */
      }
    },
    [key],
  );
  return [value, set];
}

export function useDebounced<T>(value: T, delay: number) {
  const [debounced, setDebounced] = useState(value);
  useEffect(() => {
    const t = setTimeout(() => setDebounced(value), delay);
    return () => clearTimeout(t);
  }, [value, delay]);
  return debounced;
}

/** Current time, refreshed every minute so relative times stay accurate. Null until mounted. */
export function useNow(intervalMs = 60_000) {
  const [now, setNow] = useState<Date | null>(null);
  useEffect(() => {
    setNow(new Date());
    const t = setInterval(() => setNow(new Date()), intervalMs);
    return () => clearInterval(t);
  }, [intervalMs]);
  return now;
}

/** True after hydration (client-only rendering of time-dependent text). */
export function useMounted() {
  const [mounted, setMounted] = useState(false);
  useEffect(() => setMounted(true), []);
  return mounted;
}

// ── URL state (filters live in the query string, spec 7) ───────────────────────────────

export function useUrlState() {
  const router = useRouter();
  const pathname = usePathname();
  const params = useSearchParams();

  const get = useCallback((key: string) => params.get(key), [params]);
  const getList = useCallback((key: string) => (params.get(key) ? params.get(key)!.split(",").filter(Boolean) : []), [params]);

  const set = useCallback(
    (updates: Record<string, string | string[] | null | undefined>) => {
      const next = new URLSearchParams(params.toString());
      Object.entries(updates).forEach(([k, v]) => {
        const value = Array.isArray(v) ? v.join(",") : v;
        if (value === null || value === undefined || value === "") next.delete(k);
        else next.set(k, value);
      });
      const qs = next.toString();
      router.replace(qs ? `${pathname}?${qs}` : pathname, { scroll: false });
    },
    [params, pathname, router],
  );

  return useMemo(() => ({ params, get, getList, set }), [params, get, getList, set]);
}

/** Warn before leaving the page while a form has unsaved changes. */
export function useUnsavedChangesWarning(dirty: boolean) {
  useEffect(() => {
    if (!dirty) return;
    const handler = (e: BeforeUnloadEvent) => {
      e.preventDefault();
    };
    window.addEventListener("beforeunload", handler);
    return () => window.removeEventListener("beforeunload", handler);
  }, [dirty]);
}
