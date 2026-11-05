"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";
import { ContactPicker } from "@/components/contact-picker";
import { Field, FormError } from "@/components/form";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { send } from "@/lib/client-api";
import { PAYER_TYPES, PRACTICE_AREAS, selectClass } from "@/lib/matters";
import { centsToInput, formatMoney, parseMoney } from "@/lib/time";
import type { Contact, Matter, PayerType, RateTier } from "@/lib/types";
import { Spinner } from "@/components/loading/spinner";

type Option = { id: number; label: string };

type Props = {
  matter?: Matter;
  teammates: Option[];
  clearedChecks: Option[];
  /** null: this person can't see billing, so the field isn't shown (or sent). */
  rateTiers: RateTier[] | null;
};

function Select({ id, label, error, hint, children, ...props }: React.ComponentProps<"select"> & { id: string; label: string; error?: string[]; hint?: React.ReactNode }) {
  const describedBy = error ? `${id}-error` : hint ? `${id}-hint` : undefined;
  return (
    <div className="grid gap-1.5">
      <Label htmlFor={id}>{label}</Label>
      <select id={id} name={id} aria-invalid={error ? true : undefined} aria-describedby={describedBy} className={selectClass} {...props}>
        {children}
      </select>
      {error ? (
        <p id={`${id}-error`} className="text-sm text-destructive">
          {error[0]}
        </p>
      ) : (
        hint && (
          <p id={`${id}-hint`} className="text-xs text-amber-700 dark:text-amber-400">
            {hint}
          </p>
        )
      )}
    </div>
  );
}

/** Payer types that charge a flat fee, so the fee box only shows when it means something. */
const FLAT_FEE_PAYERS: PayerType[] = ["private_flat_fee", "private_flat_fee_hourly"];

/** Open a new matter (no `matter`) or edit one. The client is chosen only when opening. */
export function MatterForm({ matter, teammates, clearedChecks, rateTiers }: Props) {
  const router = useRouter();
  const [client, setClient] = useState<Pick<Contact, "id" | "display_name" | "type" | "email"> | null>(null);
  const [pending, setPending] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const defaultTier = rateTiers?.find((tier) => tier.is_default);
  // New matters start with nothing chosen: a silent "Estate planning, flat fee" default gets saved by accident.
  const [payer, setPayer] = useState<PayerType | "">(matter?.payer_type ?? "");
  const [conflictCheckId, setConflictCheckId] = useState<string>(matter?.conflict_check?.id ? String(matter.conflict_check.id) : "");
  const showFlatFee = rateTiers !== null && (FLAT_FEE_PAYERS.includes(payer as PayerType) || matter?.flat_fee_cents != null);

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = Object.fromEntries(new FormData(event.currentTarget)) as Record<string, string>;
    // The box is in dollars; the API wants cents (and doesn't know a "flat_fee" field).
    const { flat_fee: flatFeeText = "", ...fields } = form;
    const flatFee = flatFeeText ? parseMoney(flatFeeText) : null;
    if (showFlatFee && flatFeeText && flatFee === null) {
      setErrors({ flat_fee_cents: ["Enter the fee like 2500 or 2500.50."] });
      return;
    }
    const body = {
      ...fields,
      responsible_user_id: fields.responsible_user_id || null,
      conflict_check_id: fields.conflict_check_id || null,
      opened_on: fields.opened_on || null,
      ...(rateTiers ? { rate_tier_id: fields.rate_tier_id ? Number(fields.rate_tier_id) : null } : {}),
      // Only sent when the box is shown; otherwise an existing fee is left alone.
      ...(showFlatFee ? { flat_fee_cents: flatFee } : {}),
      ...(matter ? {} : { client_contact_id: client?.id ?? null }),
    };

    setPending(true);
    setMessage(null);
    setErrors({});
    const result = matter
      ? await send<{ data: Matter }>("PUT", `/api/matters/${matter.id}`, body)
      : await send<{ data: Matter }>("POST", "/api/matters", body);
    setPending(false);

    if (!result.ok) {
      setErrors(result.errors);
      if (!Object.keys(result.errors).length) setMessage(result.message);
      return;
    }

    router.push(`/matters/${result.data.data.id}`);
    router.refresh();
  }

  return (
    <form method="post" onSubmit={submit} className="space-y-6">
      <FormError message={message} />

      <Field label="Title" name="title" defaultValue={matter?.title ?? ""} placeholder="e.g. Guardianship defense — Elena Rivera" required autoFocus error={errors.title} />

      {!matter && <ContactPicker label="Client" value={client} onChange={setClient} error={errors.client_contact_id} />}

      <div className="grid gap-4 sm:grid-cols-2">
        <Select id="practice_area" label="Practice area" defaultValue={matter?.practice_area ?? ""} required error={errors.practice_area}>
          {!matter && (
            <option value="" disabled>
              Choose…
            </option>
          )}
          {PRACTICE_AREAS.map((area) => (
            <option key={area.value} value={area.value}>
              {area.label}
            </option>
          ))}
        </Select>
        <Select id="payer_type" label="Who pays" value={payer} onChange={(event) => setPayer(event.target.value as PayerType)} required error={errors.payer_type}>
          {!matter && (
            <option value="" disabled>
              Choose…
            </option>
          )}
          {PAYER_TYPES.map((payer) => (
            <option key={payer.value} value={payer.value}>
              {payer.label}
            </option>
          ))}
        </Select>
        {rateTiers && (
          <Select id="rate_tier_id" label="Rate tier" defaultValue={matter?.rate_tier?.id ?? ""} error={errors.rate_tier_id}>
            <option value="">Firm default{defaultTier ? ` (${defaultTier.name}, ${formatMoney(defaultTier.hourly_rate_cents)}/h)` : ""}</option>
            {rateTiers.map((tier) => (
              <option key={tier.id} value={tier.id}>
                {tier.name} — {formatMoney(tier.hourly_rate_cents)}/h
              </option>
            ))}
            {/* A tier archived since it was chosen stays selectable for this matter only. */}
            {matter?.rate_tier && !rateTiers.some((tier) => tier.id === matter.rate_tier?.id) && (
              <option value={matter.rate_tier.id}>{matter.rate_tier.name} (archived)</option>
            )}
          </Select>
        )}
        {showFlatFee && (
          <Field
            label="Flat fee ($)"
            name="flat_fee"
            inputMode="decimal"
            placeholder="2500"
            defaultValue={matter?.flat_fee_cents != null ? centsToInput(matter.flat_fee_cents) : ""}
            error={errors.flat_fee_cents}
          />
        )}
        <Select id="responsible_user_id" label="Responsible lawyer" defaultValue={matter?.responsible_user?.id ?? ""} error={errors.responsible_user_id}>
          <option value="">— Not assigned —</option>
          {teammates.map((person) => (
            <option key={person.id} value={person.id}>
              {person.label}
            </option>
          ))}
        </Select>
        <Field label="Opened on" name="opened_on" type="date" defaultValue={matter?.opened_on ?? ""} error={errors.opened_on} />
        <Field label="Docket number (optional)" name="docket_number" defaultValue={matter?.docket_number ?? ""} error={errors.docket_number} />
        <Select
          id="conflict_check_id"
          label="Conflict check"
          value={conflictCheckId}
          onChange={(event) => setConflictCheckId(event.target.value)}
          error={errors.conflict_check_id}
          hint={
            conflictCheckId === "" && (
              <>
                None linked. Check for conflicts before taking on a client.{" "}
                <Link href="/conflicts/new" target="_blank" rel="noopener" className="underline underline-offset-4">
                  Run a check (new tab)
                </Link>
              </>
            )
          }
        >
          <option value="">— None linked —</option>
          {clearedChecks.map((check) => (
            <option key={check.id} value={check.id}>
              {check.label}
            </option>
          ))}
        </Select>
      </div>

      <div className="grid gap-1.5">
        <Label htmlFor="description">Description (optional)</Label>
        <textarea
          id="description"
          name="description"
          rows={3}
          defaultValue={matter?.description ?? ""}
          className="w-full rounded-lg border border-input bg-transparent px-2.5 py-2 text-sm outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 dark:bg-input/30"
        />
      </div>

      <div className="flex gap-2">
        <Button type="submit" disabled={pending} className="h-9">
          {pending && <Spinner />}
          {pending ? "Saving…" : matter ? "Save changes" : "Open matter"}
        </Button>
        <Button type="button" variant="ghost" className="h-9" onClick={() => router.back()}>
          Cancel
        </Button>
      </div>
    </form>
  );
}
