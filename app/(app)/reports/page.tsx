import { ChartColumn } from "lucide-react";
import { ModulePlaceholder } from "@/components/placeholder/module-placeholder";

export const metadata = { title: "Reports" };

export default function ReportsPage() {
  return (
    <ModulePlaceholder
      title="Reports"
      description="Saved reports on sales, collections and team performance."
      icon={ChartColumn}
      emptyTitle="No saved reports yet"
      emptyBody="Revenue, pipeline and receivables charts are on the dashboard and finance pages for now."
      action={{ label: "Open finance", href: "/finance" }}
    />
  );
}
