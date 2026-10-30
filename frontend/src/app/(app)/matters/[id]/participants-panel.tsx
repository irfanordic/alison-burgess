"use client";

import { Building2, Trash2, User } from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";
import { ContactPicker } from "@/components/contact-picker";
import { FormError } from "@/components/form";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { send } from "@/lib/client-api";
import { PARTICIPANT_ROLES, selectClass } from "@/lib/matters";
import type { Contact, Participant } from "@/lib/types";
import { Spinner } from "@/components/loading/spinner";

type Props = { matterId: number; participants: Participant[]; editable: boolean };

export function ParticipantsPanel({ matterId, participants, editable }: Props) {
  const router = useRouter();
  const [contact, setContact] = useState<Pick<Contact, "id" | "display_name" | "type" | "email"> | null>(null);
  const [pending, setPending] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});

  async function add(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const { role, notes } = Object.fromEntries(new FormData(form)) as Record<string, string>;
    setPending(true);
    setMessage(null);
    setErrors({});

    const result = await send("POST", `/api/matters/${matterId}/participants`, { contact_id: contact?.id ?? null, role, notes: notes || null });
    setPending(false);

    if (!result.ok) {
      setErrors(result.errors);
      if (!Object.keys(result.errors).length) setMessage(result.message);
      return;
    }
    setContact(null);
    form.reset();
    router.refresh();
  }

  async function remove(participant: Participant) {
    setMessage(null);
    const result = await send("DELETE", `/api/matters/${matterId}/participants/${participant.id}`);
    if (!result.ok) {
      setMessage(result.message);
      return;
    }
    router.refresh();
  }

  return (
    <div className="space-y-4">
      <FormError message={message} />
      <ul className="divide-y">
        {participants.map((participant) => (
          <li key={participant.id} className="flex items-center justify-between gap-3 py-2.5">
            <div className="min-w-0">
              <Link href={`/contacts/${participant.contact.id}`} className="flex items-center gap-2 text-sm font-medium hover:underline">
                {participant.contact.type === "person" ? <User className="size-4 text-muted-foreground" aria-hidden /> : <Building2 className="size-4 text-muted-foreground" aria-hidden />}
                {participant.contact.display_name}
              </Link>
              {participant.notes && <p className="text-xs text-muted-foreground">{participant.notes}</p>}
            </div>
            <div className="flex items-center gap-1">
              <Badge variant={participant.role === "client" ? "default" : "secondary"}>{participant.role_label}</Badge>
              {editable && (
                <Button
                  variant="ghost"
                  size="icon-sm"
                  aria-label={`Remove ${participant.contact.display_name} as ${participant.role_label}`}
                  onClick={() => remove(participant)}
                >
                  <Trash2 />
                </Button>
              )}
            </div>
          </li>
        ))}
      </ul>

      {editable && (
        <form method="post" onSubmit={add} className="space-y-3 rounded-lg border p-3">
          <p className="text-sm font-medium">Add someone to this matter</p>
          <ContactPicker label="Person or organization" value={contact} onChange={setContact} error={errors.contact_id} />
          <div className="grid gap-3 sm:grid-cols-2">
            <div className="grid gap-1.5">
              <Label htmlFor="role">Role</Label>
              <select id="role" name="role" defaultValue="family_member" aria-invalid={errors.role ? true : undefined} className={selectClass}>
                {PARTICIPANT_ROLES.map((option) => (
                  <option key={option.value} value={option.value}>
                    {option.label}
                  </option>
                ))}
              </select>
              {errors.role && <p className="text-sm text-destructive">{errors.role[0]}</p>}
            </div>
            <div className="grid gap-1.5">
              <Label htmlFor="notes">Note (optional)</Label>
              <Input id="notes" name="notes" placeholder="e.g. Son; filed the petition" className="h-9" />
            </div>
          </div>
          <Button type="submit" disabled={pending || !contact} className="h-9">
            {pending && <Spinner />}
            {pending ? "Adding…" : "Add to matter"}
          </Button>
        </form>
      )}
    </div>
  );
}
