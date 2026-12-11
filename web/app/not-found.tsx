import { FileQuestion } from "lucide-react";
import Link from "next/link";
import { Button } from "@/components/ui/button";
import { EmptyState } from "@/components/ui/states";

export const metadata = { title: "Page not found" };

export default function NotFound() {
  return (
    <main id="main" className="flex min-h-dvh items-center justify-center bg-app p-6">
      <EmptyState
        icon={FileQuestion}
        title="This page doesn’t exist"
        description="The link may be out of date, or the page may have moved."
        action={
          <Button variant="primary" asChild>
            <Link href="/">Go to dashboard</Link>
          </Button>
        }
      />
    </main>
  );
}
