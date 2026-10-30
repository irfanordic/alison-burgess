"use client";

import { useState, type FormEvent } from "react";
import { Field, FormError } from "@/components/form";
import { Spinner } from "@/components/loading/spinner";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { send } from "@/lib/client-api";
import { countdown, formatDate, shortDate } from "@/lib/dates";
import { selectClass } from "@/lib/matters";
import type { Member, Task } from "@/lib/types";
import { cn } from "@/lib/utils";

type Props = { matterId: number; initial: Task[]; members: Member[]; editable: boolean };

export function TasksPanel({ matterId, initial, members, editable }: Props) {
  const [tasks, setTasks] = useState(initial);
  const [error, setError] = useState<string | null>(null);
  const open = tasks.filter((task) => !task.done);
  const done = tasks.filter((task) => task.done);

  async function toggle(task: Task) {
    setError(null);
    const result = await send<{ data: Task }>("PUT", `/api/tasks/${task.id}`, { done: !task.done });
    if (!result.ok) {
      setError(result.message);
      return;
    }
    setTasks((current) => current.map((t) => (t.id === task.id ? result.data.data : t)));
  }

  return (
    <div className="space-y-4 text-sm">
      <FormError message={error} />

      {open.length === 0 && done.length === 0 && <p className="text-muted-foreground">No tasks yet.</p>}

      {open.length > 0 && (
        <ul className="space-y-2">
          {open.map((task) => (
            <TaskRow key={task.id} task={task} editable={editable} onToggle={toggle} />
          ))}
        </ul>
      )}

      {done.length > 0 && (
        <details>
          <summary className="cursor-pointer text-xs text-muted-foreground hover:text-foreground">Done ({done.length})</summary>
          <ul className="mt-2 space-y-2">
            {done.map((task) => (
              <TaskRow key={task.id} task={task} editable={editable} onToggle={toggle} />
            ))}
          </ul>
        </details>
      )}

      {editable && <AddTaskForm matterId={matterId} members={members} onAdded={(task) => setTasks((current) => [...current, task])} />}
    </div>
  );
}

function TaskRow({ task, editable, onToggle }: { task: Task; editable: boolean; onToggle: (task: Task) => Promise<void> }) {
  const [pending, setPending] = useState(false);
  const due = task.days_until !== null && !task.done ? countdown(task.days_until) : null;
  const id = `task-${task.id}`;

  async function change() {
    setPending(true);
    await onToggle(task);
    setPending(false);
  }

  return (
    <li className="flex items-start gap-3">
      <input
        id={id}
        type="checkbox"
        checked={task.done}
        disabled={!editable || pending}
        onChange={() => void change()}
        className="mt-0.5 size-4 accent-primary"
      />
      <div className="min-w-0 flex-1">
        <label htmlFor={id} className={cn("block", task.done && "text-muted-foreground line-through")}>
          {task.title}
        </label>
        <p className="text-xs text-muted-foreground">
          {task.due_on && <>Due {formatDate(task.due_on, shortDate)}</>}
          {due && <span className={cn("font-medium", due.tone)}> · {due.text}</span>}
          {task.assignee && <> · {task.assignee.name}</>}
          {task.done && task.completed_by && <> · done by {task.completed_by}</>}
        </p>
      </div>
    </li>
  );
}

function AddTaskForm({ matterId, members, onAdded }: { matterId: number; members: Member[]; onAdded: (task: Task) => void }) {
  const [pending, setPending] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const { title, due_on, assigned_to } = Object.fromEntries(new FormData(form)) as Record<string, string>;
    setPending(true);
    setMessage(null);
    setErrors({});

    const result = await send<{ data: Task }>("POST", `/api/matters/${matterId}/tasks`, {
      title,
      due_on: due_on || null,
      assigned_to: assigned_to ? Number(assigned_to) : null,
    });
    setPending(false);

    if (!result.ok) {
      setErrors(result.errors);
      if (!Object.keys(result.errors).length) setMessage(result.message);
      return;
    }
    form.reset();
    onAdded(result.data.data);
  }

  return (
    <form method="post" onSubmit={submit} className="space-y-3 border-t pt-4">
      <FormError message={message} />
      <Field label="New task" name="title" placeholder="e.g. Request the medical certificate" required error={errors.title} />
      <div className="grid gap-3 sm:grid-cols-2">
        <Field label="Due (optional)" name="due_on" type="date" error={errors.due_on} />
        <div className="grid gap-1.5">
          <Label htmlFor="assigned_to">Assigned to</Label>
          <select id="assigned_to" name="assigned_to" defaultValue="" className={selectClass}>
            <option value="">Nobody yet</option>
            {members.map((member) => (
              <option key={member.id} value={member.id}>
                {member.name}
              </option>
            ))}
          </select>
          {errors.assigned_to && <p className="text-sm text-destructive">{errors.assigned_to[0]}</p>}
        </div>
      </div>
      <Button type="submit" disabled={pending} className="h-9">
        {pending && <Spinner />}
        {pending ? "Adding…" : "Add task"}
      </Button>
    </form>
  );
}
