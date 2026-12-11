import { Settings } from "lucide-react";
import { ModulePlaceholder } from "@/components/placeholder/module-placeholder";

export const metadata = { title: "Settings" };

export default function SettingsPage() {
  return (
    <ModulePlaceholder
      title="Settings"
      description="Workspace, team, GST details and notifications."
      icon={Settings}
      emptyTitle="Settings aren’t available in this workspace yet"
      emptyBody="Ask your workspace owner to change GST details, team members or invoice numbering."
      action={{ label: "Back to dashboard", href: "/" }}
    />
  );
}
