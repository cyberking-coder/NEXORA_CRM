"use client";

import { Plus, Trash2, UserPlus } from "lucide-react";
import { useState, type FormEvent } from "react";
import { FormMessage } from "@/components/auth/auth-shell";
import { Avatar } from "@/components/ui/avatar";
import { Badge } from "@/components/ui/badge";
import { Button, IconButton } from "@/components/ui/button";
import { ConfirmDialog, Modal } from "@/components/ui/dialog";
import { Field, Input } from "@/components/ui/field";
import { Select } from "@/components/ui/select";
import { toast } from "@/components/ui/toast";
import { formError } from "@/components/auth/errors";
import { can } from "@/lib/can";
import { formatDate, formatRelative } from "@/lib/format";
import { useQuery } from "@/lib/hooks";
import {
  createTeam,
  deleteTeam,
  invite,
  listInvitations,
  listMembers,
  listTeams,
  removeMember,
  resendInvitation,
  revokeInvitation,
  updateMember,
  type Member,
  type Team,
} from "@/lib/live/account";
import { session } from "@/lib/live/session";
import { QueryView, ROLE_OPTIONS, Section, useAction } from "./shared";

export function TeamSection() {
  const manage = can("users.manage");
  const members = useQuery("settings.members", () => listMembers({ per_page: 100 }));
  const invitations = useQuery("settings.invitations", () => (manage ? listInvitations() : Promise.resolve({ data: [] })));
  const teams = useQuery("settings.teams", listTeams);
  const [inviteOpen, setInviteOpen] = useState(false);

  const teamOptions = [{ value: "", label: "No team" }, ...(teams.data?.data ?? []).map((t) => ({ value: t.id, label: t.name }))];

  return (
    <div className="flex flex-col gap-6">
      <Section
        title="Members"
        description="People who can sign in to this business, and what they can see."
        actions={manage && (
          <Button variant="primary" icon={<UserPlus aria-hidden />} onClick={() => setInviteOpen(true)}>
            Invite member
          </Button>
        )}
      >
        <QueryView query={members} thing="members">
          {(m) => (
            <ul className="divide-y divide-divider">
              {m.data.map((member) => (
                <MemberRow key={member.id} member={member} manage={manage} teamOptions={teamOptions} onChanged={members.retry} />
              ))}
            </ul>
          )}
        </QueryView>
      </Section>

      {manage && (
        <Section title="Pending invitations" description="Invitations expire after 7 days.">
          <QueryView query={invitations} thing="invitations">
            {(i) => {
              const pending = i.data.filter((x) => x.status === "pending");
              if (pending.length === 0) return <p className="text-body-sm text-text-secondary">No pending invitations.</p>;
              return (
                <ul className="divide-y divide-divider">
                  {pending.map((inv) => (
                    <li key={inv.id} className="flex flex-wrap items-center justify-between gap-2 py-3">
                      <div className="min-w-0">
                        <p className="truncate text-body font-medium text-text-primary">{inv.email}</p>
                        <p className="text-body-sm text-text-secondary">
                          {inv.role}
                          {inv.team ? ` · ${inv.team.name}` : ""} · expires {formatDate(inv.expires_at)}
                        </p>
                      </div>
                      <div className="flex gap-2">
                        <Button size="sm" onClick={() => void resendInvitation(inv.id).then(() => toast.success(`Invitation sent again to ${inv.email}`), (e) => toast.error(formError(e) ?? "Couldn’t resend"))}>
                          Resend
                        </Button>
                        <Button size="sm" variant="ghost" onClick={() => void revokeInvitation(inv.id).then(() => { toast.success("Invitation revoked"); invitations.retry(); }, (e) => toast.error(formError(e) ?? "Couldn’t revoke"))}>
                          Revoke
                        </Button>
                      </div>
                    </li>
                  ))}
                </ul>
              );
            }}
          </QueryView>
        </Section>
      )}

      <TeamsBlock query={teams} />

      {inviteOpen && (
        <InviteModal
          teamOptions={teamOptions}
          onClose={() => setInviteOpen(false)}
          onInvited={() => {
            setInviteOpen(false);
            invitations.retry();
          }}
        />
      )}
    </div>
  );
}

function MemberRow({ member, manage, teamOptions, onChanged }: { member: Member; manage: boolean; teamOptions: { value: string; label: string }[]; onChanged: () => void }) {
  const isMe = member.id === session()?.user.id;
  const [confirm, setConfirm] = useState(false);
  const act = useAction();
  const change = (input: { role?: string; team?: string | null }) =>
    void act.run(async () => {
      await updateMember(member.id, { ...input, lock_version: member.lock_version });
      toast.success(`${member.name} updated`);
      onChanged();
    }).then((ok) => !ok && toast.error(act.error ?? "Couldn’t update member"));

  return (
    <li className="flex flex-col gap-3 py-3 lg:flex-row lg:items-center lg:justify-between">
      <div className="flex min-w-0 items-center gap-3">
        <Avatar name={member.name} decorative />
        <div className="min-w-0">
          <p className="flex items-center gap-2 truncate text-body font-medium text-text-primary">
            {member.name}
            {isMe && <Badge tone="neutral">You</Badge>}
            {member.status === "suspended" && <Badge tone="warning">Suspended</Badge>}
          </p>
          <p className="truncate text-body-sm text-text-secondary">
            {member.email} · {member.last_login_at ? `last active ${formatRelative(member.last_login_at)}` : "never signed in"}
          </p>
        </div>
      </div>
      {manage && !isMe ? (
        <div className="flex flex-wrap items-center gap-2">
          <Select size="sm" label={`Role for ${member.name}`} value={member.role} options={ROLE_OPTIONS} onChange={(role) => change({ role })} disabled={act.busy} />
          <Select size="sm" label={`Team for ${member.name}`} value={member.team?.id ?? ""} options={teamOptions} onChange={(t) => change({ team: t || null })} disabled={act.busy} />
          <IconButton size="icon-sm" variant="ghost" label={`Remove ${member.name}`} icon={<Trash2 aria-hidden />} onClick={() => setConfirm(true)} />
          <ConfirmDialog
            open={confirm}
            onOpenChange={setConfirm}
            title={`Remove ${member.name}?`}
            body="They’ll be signed out of this business straight away. Records they own stay where they are."
            confirmLabel="Remove member"
            destructive
            loading={act.busy}
            onConfirm={() =>
              void act.run(async () => {
                await removeMember(member.id);
                setConfirm(false);
                toast.success(`${member.name} removed`);
                onChanged();
              }).then((ok) => !ok && toast.error(act.error ?? "Couldn’t remove member"))
            }
          />
        </div>
      ) : (
        <p className="text-body-sm text-text-secondary">
          {member.role ?? "No role"}
          {member.team ? ` · ${member.team.name}` : ""}
        </p>
      )}
    </li>
  );
}

function InviteModal({ teamOptions, onClose, onInvited }: { teamOptions: { value: string; label: string }[]; onClose: () => void; onInvited: () => void }) {
  const [email, setEmail] = useState("");
  const [role, setRole] = useState("Sales rep");
  const [team, setTeam] = useState("");
  const act = useAction();
  const submit = (e: FormEvent) => {
    e.preventDefault();
    void act.run(async () => {
      await invite({ email: email.trim(), role, team: team || null });
      toast.success(`Invitation sent to ${email.trim()}`);
      onInvited();
    });
  };
  return (
    <Modal
      open
      onOpenChange={(o) => !o && onClose()}
      title="Invite a member"
      description="They’ll get an email with a link to join this business."
      size="sm"
      footer={
        <>
          <Button onClick={onClose}>Cancel</Button>
          <Button variant="primary" type="submit" form="invite-form" loading={act.busy}>
            Send invitation
          </Button>
        </>
      }
    >
      <form id="invite-form" onSubmit={submit} noValidate className="flex flex-col gap-4">
        {act.error && <FormMessage>{act.error}</FormMessage>}
        <Field label="Email" required error={act.fields.email}>
          <Input type="email" autoComplete="off" value={email} onChange={(e) => setEmail(e.target.value)} required />
        </Field>
        <Field label="Role" required error={act.fields.role}>
          <Select value={role} options={ROLE_OPTIONS} onChange={setRole} />
        </Field>
        <Field label="Team" error={act.fields.team}>
          <Select value={team} options={teamOptions} onChange={setTeam} />
        </Field>
      </form>
    </Modal>
  );
}

function TeamsBlock({ query }: { query: ReturnType<typeof useQuery<{ data: Team[] }>> }) {
  const manage = can("teams.manage");
  const [name, setName] = useState("");
  const act = useAction();
  const add = (e: FormEvent) => {
    e.preventDefault();
    void act.run(async () => {
      await createTeam(name.trim());
      setName("");
      query.retry();
    });
  };
  return (
    <Section title="Teams" description="Sales managers see records owned by their team.">
      <QueryView query={query} thing="teams">
        {(t) => (
          <div className="flex flex-col gap-4">
            {t.data.length === 0 ? (
              <p className="text-body-sm text-text-secondary">No teams yet.</p>
            ) : (
              <ul className="divide-y divide-divider">
                {t.data.map((team) => (
                  <li key={team.id} className="flex items-center justify-between gap-2 py-2">
                    <span className="text-body text-text-primary">
                      {team.name} <span className="text-body-sm text-text-secondary">· {team.members} {team.members === 1 ? "member" : "members"}</span>
                    </span>
                    {manage && (
                      <IconButton
                        size="icon-sm"
                        variant="ghost"
                        label={`Delete team ${team.name}`}
                        icon={<Trash2 aria-hidden />}
                        onClick={() => void deleteTeam(team.id).then(() => { toast.success(`Team ${team.name} deleted`); query.retry(); }, (e) => toast.error(formError(e) ?? "Couldn’t delete team"))}
                      />
                    )}
                  </li>
                ))}
              </ul>
            )}
            {manage && (
              <form onSubmit={add} noValidate className="flex max-w-form items-end gap-2">
                <Field label="New team" className="flex-1" error={act.fields.name ?? act.error}>
                  <Input value={name} onChange={(e) => setName(e.target.value)} placeholder="e.g. North region" />
                </Field>
                <Button type="submit" icon={<Plus aria-hidden />} loading={act.busy} disabled={!name.trim()}>
                  Add team
                </Button>
              </form>
            )}
          </div>
        )}
      </QueryView>
    </Section>
  );
}
