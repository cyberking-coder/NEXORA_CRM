"use client";

import { LogOut, Settings, User } from "lucide-react";
import type { ReactNode } from "react";
import { currentUser } from "@/lib/api";
import { Avatar } from "@/components/ui/avatar";
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger } from "@/components/ui/dropdown-menu";
import { toast } from "@/components/ui/toast";

/** User menu: Profile, Settings, Sign out (spec 6.2). */
export function UserMenu({ trigger, side = "bottom", align = "end" }: { trigger: ReactNode; side?: "top" | "bottom" | "right"; align?: "start" | "end" }) {
  const me = currentUser();
  return (
    <DropdownMenu>
      <DropdownMenuTrigger asChild>{trigger}</DropdownMenuTrigger>
      <DropdownMenuContent side={side} align={align} className="w-60">
        <DropdownMenuLabel>
          <span className="flex items-center gap-2">
            <Avatar name={me.name} size={32} decorative />
            <span className="min-w-0">
              <span className="block truncate text-body font-medium text-text-primary">{me.name}</span>
              <span className="block truncate font-normal">{me.email}</span>
            </span>
          </span>
        </DropdownMenuLabel>
        <DropdownMenuSeparator />
        <DropdownMenuItem icon={<User aria-hidden />} href="/settings?section=profile">
          Profile
        </DropdownMenuItem>
        <DropdownMenuItem icon={<Settings aria-hidden />} href="/settings">
          Settings
        </DropdownMenuItem>
        <DropdownMenuSeparator />
        <DropdownMenuItem icon={<LogOut aria-hidden />} onSelect={() => toast.info("Sign-in isn’t set up in this demo", { description: "Authentication will connect to your identity provider." })}>
          Sign out
        </DropdownMenuItem>
      </DropdownMenuContent>
    </DropdownMenu>
  );
}

export function UserAvatarButton() {
  const me = currentUser();
  return (
    <UserMenu
      trigger={
        <button type="button" className="inline-flex size-10 items-center justify-center rounded-full hover:bg-subtle coarse:size-11">
          <Avatar name={me.name} size={32} decorative />
          <span className="sr-only">{me.name}, account menu</span>
        </button>
      }
    />
  );
}
