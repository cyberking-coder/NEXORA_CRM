import { Inbox } from "lucide-react";
import { ModulePlaceholder } from "@/components/placeholder/module-placeholder";

export const metadata = { title: "Inbox" };

export default function InboxPage() {
  return (
    <ModulePlaceholder
      title="Inbox"
      description="Email and WhatsApp conversations with your contacts."
      icon={Inbox}
      emptyTitle="Connect a channel to see messages"
      emptyBody="Once email or WhatsApp is connected, replies from contacts land here. Until then, log conversations from a contact’s page."
      action={{ label: "Go to contacts", href: "/contacts" }}
    />
  );
}
