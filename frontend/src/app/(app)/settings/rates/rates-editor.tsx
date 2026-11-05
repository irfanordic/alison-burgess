"use client";

import { Archive, Pencil } from "lucide-react";
import { useState, type FormEvent } from "react";
import { confirmDialog } from "@/components/confirm-dialog";
import { Field, FormError } from "@/components/form";
import { Spinner } from "@/components/loading/spinner";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { send } from "@/lib/client-api";
import { selectClass } from "@/lib/matters";
import { centsToInput, formatMoney, parseMoney } from "@/lib/time";
import type { RateSettings, RateTier } from "@/lib/types";

export function RatesEditor({ initial, editable }: { initial: RateSettings; editable: boolean }) {
  const [settings, setSettings] = useState(initial);
  const [editing, setEditing] = useState<number | "new" | null>(null);
  const [message, setMessage] = useState<string | null>(null);

  function saved(next: RateSettings) {
    setSettings(next);
    setEditing(null);
  }

  async function archive(tier: RateTier) {
    if (!(await confirmDialog({ title: `Stop offering “${tier.name}”?`, description: "Matters already using it keep it.", confirmLabel: "Stop offering" }))) return;
    setMessage(null);
    const result = await send<RateSettings>("POST", `/api/rate-tiers/${tier.id}/archive`);
    if (!result.ok) setMessage(result.message);
    else setSettings(result.data);
  }

  return (
    <div className="space-y-6">
      <Card>
        <CardHeader>
          <CardTitle className="text-base">Rate tiers</CardTitle>
          <CardDescription>
            For example <em>Standard</em> and <em>Reduced — below income threshold</em> for sliding-scale clients. Only the tier is
            stored on the matter, never the client’s income. The default applies to matters without a tier.
          </CardDescription>
        </CardHeader>
        <CardContent className="space-y-3 text-sm">
          <FormError message={message} />
          {settings.data.length === 0 && (
            <p className="text-muted-foreground">No rates yet, so time is logged at $0/h. {editable ? "Add your standard rate to start." : "Ask an owner to add them."}</p>
          )}
          <ul className="divide-y">
            {settings.data.map((tier) =>
              editing === tier.id ? (
                <li key={tier.id} className="py-3">
                  <TierForm tier={tier} onSaved={saved} onCancel={() => setEditing(null)} />
                </li>
              ) : (
                <li key={tier.id} className="flex items-center gap-3 py-2.5">
                  <span className="min-w-0 flex-1">
                    {tier.name} {tier.is_default && <Badge variant="secondary">Default</Badge>}
                  </span>
                  <span className="tabular-nums">{formatMoney(tier.hourly_rate_cents)}/h</span>
                  {editable && (
                    <>
                      <Button variant="ghost" size="icon-sm" aria-label={`Edit ${tier.name}`} onClick={() => setEditing(tier.id)}>
                        <Pencil />
                      </Button>
                      {!tier.is_default && (
                        <Button variant="ghost" size="icon-sm" aria-label={`Archive ${tier.name}`} onClick={() => void archive(tier)}>
                          <Archive />
                        </Button>
                      )}
                    </>
                  )}
                </li>
              ),
            )}
          </ul>
          {editable &&
            (editing === "new" ? (
              <div className="rounded-lg border p-3">
                <TierForm onSaved={saved} onCancel={() => setEditing(null)} />
              </div>
            ) : (
              <Button variant="outline" className="h-9" onClick={() => setEditing("new")}>
                Add a tier
              </Button>
            ))}
          {!editable && <p className="text-muted-foreground">Only firm owners can change rates.</p>}
        </CardContent>
      </Card>

      <RoundingCard settings={settings} editable={editable} onSaved={setSettings} />
    </div>
  );
}

function TierForm({ tier, onSaved, onCancel }: { tier?: RateTier; onSaved: (settings: RateSettings) => void; onCancel: () => void }) {
  const [pending, setPending] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const prefix = tier ? `tier-${tier.id}-` : "new-tier-";

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const values = Object.fromEntries(new FormData(event.currentTarget)) as Record<string, string>;
    const cents = parseMoney(values.rate ?? "");
    if (cents === null) {
      setErrors({ hourly_rate_cents: ["Enter a rate like 250 or 250.50."] });
      return;
    }

    setPending(true);
    setMessage(null);
    setErrors({});
    const body = { name: values.name, hourly_rate_cents: cents, is_default: values.is_default === "on" };
    const result = tier ? await send<RateSettings>("PUT", `/api/rate-tiers/${tier.id}`, body) : await send<RateSettings>("POST", "/api/rate-tiers", body);
    setPending(false);
    if (!result.ok) {
      setErrors(result.errors);
      if (!Object.keys(result.errors).length) setMessage(result.message);
      return;
    }
    onSaved(result.data);
  }

  return (
    <form method="post" onSubmit={submit} className="space-y-3">
      <FormError message={message} />
      <div className="grid gap-3 sm:grid-cols-[1fr_9rem]">
        <Field label="Name" name="name" id={`${prefix}name`} defaultValue={tier?.name ?? ""} placeholder="e.g. Standard" maxLength={60} required autoFocus error={errors.name} />
        <Field
          label="Rate ($/hour)"
          name="rate"
          id={`${prefix}rate`}
          inputMode="decimal"
          defaultValue={tier ? centsToInput(tier.hourly_rate_cents) : ""}
          placeholder="250"
          required
          error={errors.hourly_rate_cents}
        />
      </div>
      {!tier?.is_default && (
        <label className="flex items-center gap-2 text-sm">
          <input type="checkbox" name="is_default" className="size-4 accent-primary" />
          Make this the default
        </label>
      )}
      <div className="flex gap-2">
        <Button type="submit" disabled={pending} className="h-9">
          {pending && <Spinner />}
          {pending ? "Saving…" : "Save"}
        </Button>
        <Button type="button" variant="ghost" className="h-9" onClick={onCancel}>
          Cancel
        </Button>
      </div>
    </form>
  );
}

function RoundingCard({ settings, editable, onSaved }: { settings: RateSettings; editable: boolean; onSaved: (settings: RateSettings) => void }) {
  const [value, setValue] = useState(settings.rounding);
  const [pending, setPending] = useState(false);
  const [message, setMessage] = useState<string | null>(null);

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setPending(true);
    setMessage(null);
    const result = await send<RateSettings>("PUT", "/api/settings/time-rounding", { rounding: value });
    setPending(false);
    if (!result.ok) setMessage(result.errors.rounding?.[0] ?? result.message);
    else onSaved(result.data);
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle className="text-base">Rounding</CardTitle>
        <CardDescription>
          Time is billed in tenths of an hour (6 minutes). This decides what happens to the minutes in between, for timers and typed-in
          time. Every entry is at least 0.1 h.
        </CardDescription>
      </CardHeader>
      <CardContent>
        <form method="post" onSubmit={submit} className="flex flex-wrap items-end gap-3">
          <FormError message={message} />
          <label className="grid gap-1.5 text-sm">
            <span className="font-medium">Rule</span>
            <select className={`${selectClass} w-72`} value={value} disabled={!editable || pending} onChange={(event) => setValue(event.target.value as RateSettings["rounding"])}>
              {settings.rounding_options.map((option) => (
                <option key={option.value} value={option.value}>
                  {option.label}
                </option>
              ))}
            </select>
          </label>
          {editable && (
            <Button type="submit" disabled={pending || value === settings.rounding} className="h-9">
              {pending && <Spinner />}
              {pending ? "Saving…" : "Save"}
            </Button>
          )}
        </form>
      </CardContent>
    </Card>
  );
}
