import { Suspense } from "react";
import { AuthShell } from "@/components/auth/auth-shell";

export default function AuthLayout({ children }: { children: React.ReactNode }) {
  return (
    <Suspense>
      <AuthShell>{children}</AuthShell>
    </Suspense>
  );
}
