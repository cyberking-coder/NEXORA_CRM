import { CircleHelp } from "lucide-react";
import { ModulePlaceholder } from "@/components/placeholder/module-placeholder";

export const metadata = { title: "Help" };

export default function HelpPage() {
  return (
    <ModulePlaceholder
      title="Help"
      description="Guides, keyboard shortcuts and support."
      icon={CircleHelp}
      emptyTitle="Press Ctrl K to find anything"
      emptyBody="Search contacts, deals and invoices, or run quick actions, from the command palette. Use Tab and arrow keys to move around any page."
      action={{ label: "Back to dashboard", href: "/" }}
    />
  );
}
