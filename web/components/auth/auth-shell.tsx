"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, type ReactNode } from "react";
import { DATA_MODE } from "@/lib/api";
import { Logo } from "@/components/shell/logo";

/**
 * Layout of the sign-in screens: logo, one card, centred on the app background.
 * The demo build has no accounts, so these screens send it to the dashboard.
 */
export function AuthShell({ children }: { children: ReactNode }) {
  const router = useRouter();
  useEffect(() => {
    if (DATA_MODE !== "live") router.replace("/");
  }, [router]);
  if (DATA_MODE !== "live") return null;

  return (
    <div className="flex min-h-dvh flex-col items-center bg-app px-4 py-10 sm:justify-center sm:py-12">
      <Link href="/login" className="mb-6 rounded-md [&>span>span:last-child]:text-text-primary">
        <Logo />
      </Link>
      <main id="main" className="w-full max-w-modal-sm">
        {children}
      </main>
    </div>
  );
}

/** The card every sign-in screen sits in. The title is the page's h1. */
export function AuthCard({ title, description, children, footer }: { title: string; description?: ReactNode; children: ReactNode; footer?: ReactNode }) {
  return (
    <>
      <section className="rounded-lg border border-border bg-surface p-6 sm:p-8">
        <h1 className="text-h1 text-text-primary">{title}</h1>
        {description && <p className="mt-1 text-body-sm text-text-secondary">{description}</p>}
        <div className="mt-6">{children}</div>
      </section>
      {footer && <p className="mt-4 text-center text-body-sm text-text-secondary">{footer}</p>}
    </>
  );
}

/** A message above a form: an error the person can act on, or a confirmation. */
export function FormMessage({ tone = "danger", children }: { tone?: "danger" | "success" | "info"; children: ReactNode }) {
  const tones = { danger: "bg-danger-bg text-danger-fg", success: "bg-success-bg text-success-fg", info: "bg-info-bg text-info-fg" };
  return (
    <p role={tone === "danger" ? "alert" : "status"} className={`mb-4 rounded-md p-3 text-body-sm ${tones[tone]}`}>
      {children}
    </p>
  );
}
