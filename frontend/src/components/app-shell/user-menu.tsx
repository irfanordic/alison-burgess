"use client";

import { LogOut, ShieldCheck } from "lucide-react";
import { useRouter } from "next/navigation";
import { Button } from "@/components/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuGroup,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { send } from "@/lib/client-api";

type Props = { name: string; email: string; role: string | null };

function initials(name: string) {
  return name
    .split(/\s+/)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase())
    .join("");
}

export function UserMenu({ name, email, role }: Props) {
  const router = useRouter();

  async function logout() {
    await send("POST", "/auth/logout");
    router.replace("/login");
    router.refresh();
  }

  return (
    <DropdownMenu>
      {/* No aria-label: screen readers and voice control ("click Sam Ortiz") use the name you can see. */}
      <DropdownMenuTrigger render={<Button variant="ghost" className="h-9 gap-2 px-2" />}>
        <span aria-hidden className="grid size-7 place-items-center rounded-full bg-primary text-xs font-medium text-primary-foreground">
          {initials(name)}
        </span>
        <span className="sr-only text-sm sm:not-sr-only">{name}</span>
        <span className="sr-only">, account menu</span>
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end" className="w-56">
        <DropdownMenuGroup>
          <DropdownMenuLabel className="space-y-0.5">
            <p className="truncate text-sm font-medium text-foreground">{name}</p>
            <p className="truncate text-xs font-normal text-muted-foreground">{email}</p>
            {role && <p className="text-xs font-normal capitalize text-muted-foreground">{role}</p>}
          </DropdownMenuLabel>
        </DropdownMenuGroup>
        <DropdownMenuSeparator />
        <DropdownMenuItem onClick={() => router.push("/settings/security")}>
          <ShieldCheck /> Security
        </DropdownMenuItem>
        <DropdownMenuItem onClick={logout}>
          <LogOut /> Log out
        </DropdownMenuItem>
      </DropdownMenuContent>
    </DropdownMenu>
  );
}
