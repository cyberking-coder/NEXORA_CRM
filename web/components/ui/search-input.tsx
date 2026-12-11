"use client";

import { Search, X } from "lucide-react";
import { forwardRef, useEffect, useRef, useState } from "react";
import { SEARCH_DEBOUNCE_MS } from "@/lib/tokens";
import { cn } from "@/lib/utils";
import { inputBase } from "./field";

/**
 * Search bar (spec 7): leading icon, clear (×) when filled, debounced 300ms, Esc clears.
 * `onSearch` receives the debounced value.
 */
export const SearchInput = forwardRef<
  HTMLInputElement,
  {
    value?: string;
    onSearch: (value: string) => void;
    placeholder?: string;
    label: string;
    className?: string;
    autoFocus?: boolean;
    size?: "sm" | "md";
  }
>(function SearchInput({ value = "", onSearch, placeholder, label, className, autoFocus, size = "md" }, ref) {
  const [text, setText] = useState(value);
  const first = useRef(true);
  const onSearchRef = useRef(onSearch);
  onSearchRef.current = onSearch;

  useEffect(() => setText(value), [value]);
  useEffect(() => {
    if (first.current) {
      first.current = false;
      return;
    }
    const t = setTimeout(() => onSearchRef.current(text.trim()), SEARCH_DEBOUNCE_MS);
    return () => clearTimeout(t);
  }, [text]);

  return (
    <div className={cn("relative min-w-0", className)} role="search">
      <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-text-secondary" strokeWidth={1.5} aria-hidden="true" />
      <input
        ref={ref}
        type="search"
        value={text}
        autoFocus={autoFocus}
        onChange={(e) => setText(e.target.value)}
        onKeyDown={(e) => {
          if (e.key === "Escape" && text) {
            e.stopPropagation();
            setText("");
            onSearchRef.current("");
          }
        }}
        aria-label={label}
        placeholder={placeholder}
        className={cn(inputBase, size === "sm" ? "h-8 text-body-sm" : "h-control", "pl-9 pr-9 [&::-webkit-search-cancel-button]:appearance-none")}
      />
      {text && (
        <button
          type="button"
          onClick={() => {
            setText("");
            onSearchRef.current("");
          }}
          aria-label="Clear search"
          className="absolute right-1 top-1/2 inline-flex size-8 -translate-y-1/2 items-center justify-center rounded-md text-text-secondary hover:bg-subtle hover:text-text-primary"
        >
          <X className="size-4" strokeWidth={1.5} aria-hidden="true" />
        </button>
      )}
    </div>
  );
});
