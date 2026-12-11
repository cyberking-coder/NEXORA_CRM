"use client";

import { Settings } from "lucide-react";
import { Avatar } from "@/components/ui/avatar";
import { Card, CardBody, CardHeader } from "@/components/ui/card";
import { PageHeader } from "@/components/ui/page-header";
import { EmptyState } from "@/components/ui/states";
import { TabLinks } from "@/components/ui/tabs";
import { DATA_MODE, teamMembers } from "@/lib/api";
import { can } from "@/lib/can";
import { useUrlState } from "@/lib/hooks";
import { ApiTokensSection } from "./api-tokens-section";
import { CompanySection } from "./company-section";
import { ProfileSection } from "./profile-section";
import { SecuritySection } from "./security-section";
import { TeamSection } from "./team-section";

type SectionKey = "profile" | "company" | "team" | "security" | "api-tokens";

const ALL: { value: SectionKey; label: string; permission?: string }[] = [
  { value: "profile", label: "Profile" },
  { value: "company", label: "Business", permission: "tenant.view" },
  { value: "team", label: "Team", permission: "users.view" },
  { value: "security", label: "Security" },
  { value: "api-tokens", label: "API tokens", permission: "api_tokens.manage" },
];

export function SettingsView() {
  const url = useUrlState();
  const items = ALL.filter((s) => !s.permission || can(s.permission));
  const requested = url.get("section") as SectionKey | null;
  const section = items.find((i) => i.value === requested)?.value ?? "profile";

  return (
    <>
      <PageHeader title="Settings" description="Your profile, business details, team and sign-in security." />
      <TabLinks label="Settings sections" className="mb-6" items={items.map(({ value, label }) => ({ value, label }))} value={section} onChange={(v) => url.set({ section: v === "profile" ? null : v })} />
      {DATA_MODE !== "live" ? <DemoSettings section={section} /> : <LiveSection section={section} />}
    </>
  );
}

function LiveSection({ section }: { section: SectionKey }) {
  switch (section) {
    case "company":
      return <CompanySection />;
    case "team":
      return <TeamSection />;
    case "security":
      return <SecuritySection />;
    case "api-tokens":
      return <ApiTokensSection />;
    default:
      return <ProfileSection />;
  }
}

/** The demo build has no accounts: settings explain that, and Team shows the demo people read-only. */
function DemoSettings({ section }: { section: SectionKey }) {
  if (section === "team") {
    return (
      <Card>
        <CardHeader title="Members" description="Demo data. In a live workspace, Owners and Admins invite and manage members here." />
        <CardBody>
          <ul className="divide-y divide-divider">
            {teamMembers().map((m) => (
              <li key={m.id} className="flex items-center gap-3 py-3">
                <Avatar name={m.name} decorative />
                <div className="min-w-0">
                  <p className="truncate text-body font-medium text-text-primary">{m.name}</p>
                  <p className="truncate text-body-sm text-text-secondary">
                    {m.email} · {m.role}
                  </p>
                </div>
              </li>
            ))}
          </ul>
        </CardBody>
      </Card>
    );
  }
  return (
    <Card>
      <CardHeader title="Demo workspace" />
      <CardBody>
        <EmptyState icon={Settings} title="Settings are available in a live workspace" description="This demo has no accounts, so profile, business, security and API token settings can’t be changed here." />
      </CardBody>
    </Card>
  );
}
