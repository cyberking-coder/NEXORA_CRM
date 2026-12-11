import { ArrowRight, type LucideIcon } from "lucide-react";
import Link from "next/link";
import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import { PageHeader } from "@/components/ui/page-header";
import { EmptyState } from "@/components/ui/states";

/** Modules outside this release: a clear empty state with a way back, never a broken link. */
export function ModulePlaceholder({ title, description, icon, emptyTitle, emptyBody, action }: { title: string; description: string; icon: LucideIcon; emptyTitle: string; emptyBody: string; action: { label: string; href: string } }) {
  return (
    <div className="mx-auto max-w-content">
      <PageHeader title={title} description={description} />
      <Card>
        <EmptyState
          icon={icon}
          title={emptyTitle}
          description={emptyBody}
          action={
            <Button variant="secondary" asChild>
              <Link href={action.href}>
                {action.label} <ArrowRight className="size-4" strokeWidth={1.5} aria-hidden="true" />
              </Link>
            </Button>
          }
        />
      </Card>
    </div>
  );
}
