"use client";

import { LogOut, Settings, User } from "lucide-react";
import type { ReactNode } from "react";
import { currentUser, DATA_MODE } from "@/lib/api";
import { logout } from "@/lib/live/account";
import { clearSession } from "@/lib/live/session";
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
        <DropdownMenuItem icon={<LogOut aria-hidden />} onSelect={() => {
            if (DATA_MODE !== "live") {
              toast.info("Sign-in isn’t set up in this demo", { description: "Sign out works in a live workspace." });
              return;
            }
            void logout()
              .catch(() => undefined)
              .finally(() => {
                clearSession();
                window.location.assign("/login");
              });
          }}>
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
