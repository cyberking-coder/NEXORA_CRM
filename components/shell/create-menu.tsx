"use client";

import { KanbanSquare, Plus, Receipt, SquareCheck, UserPlus } from "lucide-react";
import { Button } from "@/components/ui/button";
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from "@/components/ui/dropdown-menu";
import { useCreate } from "@/components/forms/create-provider";

/** "+ Create" menu: Contact, Deal, Invoice, Task (spec 6.2). */
export function CreateMenu({ variant = "secondary", label = "Create", iconOnly, fab }: { variant?: "primary" | "secondary"; label?: string; iconOnly?: boolean; fab?: boolean }) {
  const openCreate = useCreate();
  return (
    <DropdownMenu>
      <DropdownMenuTrigger asChild>
        {fab ? (
          <Button variant="primary" aria-label={label} className="size-14 rounded-full p-0 shadow-drag">
            <Plus strokeWidth={1.5} aria-hidden="true" />
          </Button>
        ) : iconOnly ? (
          <Button variant={variant} size="icon" aria-label={label}>
            <Plus strokeWidth={1.5} aria-hidden="true" />
          </Button>
        ) : (
          <Button variant={variant} icon={<Plus strokeWidth={1.5} aria-hidden="true" />}>
            {label}
          </Button>
        )}
      </DropdownMenuTrigger>
      <DropdownMenuContent>
        <DropdownMenuItem icon={<UserPlus aria-hidden />} onSelect={() => openCreate("contact")}>
          Contact
        </DropdownMenuItem>
        <DropdownMenuItem icon={<KanbanSquare aria-hidden />} onSelect={() => openCreate("deal")}>
          Deal
        </DropdownMenuItem>
        <DropdownMenuItem icon={<Receipt aria-hidden />} onSelect={() => openCreate("invoice")}>
          Invoice
        </DropdownMenuItem>
        <DropdownMenuItem icon={<SquareCheck aria-hidden />} onSelect={() => openCreate("task")}>
          Task
        </DropdownMenuItem>
      </DropdownMenuContent>
    </DropdownMenu>
  );
}
