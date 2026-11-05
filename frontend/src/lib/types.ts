export type Role = "owner" | "lawyer" | "paralegal";

export type Ability =
  | "view-billing"
  | "confirm-deadlines"
  | "decide-conflicts"
  | "manage-members"
  | "manage-pipelines"
  | "manage-firm-settings"
  | "view-audit-log"
  | "export-firm-data";

/** Shape of GET /api/me */
export type Me = {
  user: { id: number; name: string; email: string; two_factor_enabled: boolean };
  firm: { id: number; name: string } | null;
  role: Role | null;
  abilities: Ability[];
};

export type HealthResponse = {
  status: "ok" | "degraded";
  database: "ok" | "unreachable";
};

export type Member = { id: number; name: string; email: string; role: Role; joined_at: string };

export type PendingInvitation = {
  id: number;
  email: string;
  role: Role;
  invited_by?: string;
  expires_at: string;
  created_at: string;
};

/** Shape of GET /api/members */
export type Team = { members: Member[]; invitations: PendingInvitation[] | null };

/** Shape of GET /api/invitations/{token} (public) */
export type InvitationPreview = {
  firm: { name: string };
  email: string;
  role: Role;
  invited_by: string;
  expires_at: string;
  account_exists: boolean;
};

export type ContactType = "person" | "organization";

/** Shape of a contact from /api/contacts */
export type Contact = {
  id: number;
  type: ContactType;
  display_name: string;
  first_name: string | null;
  last_name: string | null;
  organization_name: string | null;
  aliases: string[];
  email: string | null;
  phone: string | null;
  address_line1: string | null;
  address_line2: string | null;
  city: string | null;
  state: string | null;
  postal_code: string | null;
  date_of_birth: string | null;
  notes: string | null;
  archived_at: string | null;
  created_at: string;
  updated_at: string;
  matters?: MatterRole[];
};

/** Laravel's paginated resource collection */
export type Paginated<T> = {
  data: T[];
  meta: { current_page: number; last_page: number; total: number; per_page: number };
  links: { prev: string | null; next: string | null };
};

export type ConflictDecision = "clear" | "conflict" | "waived";

export type ConflictHit = {
  contact_id: number;
  display_name: string;
  type: ContactType;
  archived: boolean;
  matched_on: "name" | "alias" | "email";
  matched_value: string;
  score: number;
  strength: "exact" | "strong" | "possible";
  matters?: MatterRole[];
};

export type ConflictParty = { name: string; email: string | null };

/** Shape of a conflict check from /api/conflict-checks */
export type ConflictCheck = {
  id: number;
  subject: string | null;
  parties: ConflictParty[];
  results?: { party: ConflictParty; hits: ConflictHit[] }[];
  hit_count: number;
  created_by?: string;
  created_at: string;
  decision: ConflictDecision | null;
  decision_note: string | null;
  decided_by?: string | null;
  decided_at: string | null;
};

export type PracticeArea = "estate_planning" | "probate" | "guardianship" | "mental_health" | "other";
export type PayerType = "private_flat_fee" | "private_hourly" | "private_flat_fee_hourly" | "court_appointed" | "pro_bono";
export type ParticipantRole =
  | "client"
  | "respondent"
  | "petitioner"
  | "personal_representative"
  | "decedent"
  | "guardian"
  | "family_member"
  | "opposing_party"
  | "opposing_counsel"
  | "clinician"
  | "court"
  | "other";

export type Participant = {
  id: number;
  role: ParticipantRole;
  role_label: string;
  notes: string | null;
  contact: { id: number; display_name: string; type: ContactType; email: string | null; phone: string | null; archived: boolean };
};

/** Shape of a matter from /api/matters */
export type Matter = {
  id: number;
  reference: string;
  title: string;
  practice_area: PracticeArea;
  practice_area_label: string;
  payer_type: PayerType;
  payer_type_label: string;
  /** Only sent to people who can see billing. */
  rate_tier?: { id: number; name: string; hourly_rate_cents: number } | null;
  /** Only sent to people who can see billing. */
  flat_fee_cents?: number | null;
  status: "open" | "closed";
  stage_id: number | null;
  stage?: { id: number; name: string } | null;
  stage_entered_at?: string | null;
  days_in_stage?: number | null;
  stage_history?: StageHistoryEntry[];
  docket_number: string | null;
  description: string | null;
  opened_on: string;
  closed_on: string | null;
  closing_reason: string | null;
  responsible_user?: { id: number; name: string } | null;
  conflict_check?: { id: number; decision: ConflictDecision | null } | null;
  clients?: string[];
  participants?: Participant[];
  updated_at: string;
};

/** A contact's role in one matter (on the contact page, and in conflict results). */
export type MatterRole = { matter_id?: number; reference: string; title: string; status: "open" | "closed"; role: string; role_label?: string };

export type Stage = { id: number; practice_area: PracticeArea; name: string; position: number; matter_count?: number };

export type StageHistoryEntry = { from: string | null; to: string; by: string | null; at: string };

/** Shape of GET /api/pipelines/{practice_area} */
export type Pipeline = { practice_area: PracticeArea; stages: Stage[]; matters: Matter[] };

export type DeadlineStatus = "needs_date" | "unconfirmed" | "confirmed" | "needs_review";

/** A deadline on a matter, with everything needed to check how it was worked out. */
export type Deadline = {
  id: number;
  title: string;
  status: DeadlineStatus;
  owner: "us" | "other_party";
  owner_label: string;
  due_on: string | null;
  computed_on: string | null;
  days_until: number | null;
  adjusted: boolean;
  adjustment_note: string | null;
  rule_summary: string | null;
  source_citation: string | null;
  /** Typed in by a person (a court-ordered date), not calculated from a rule. */
  manual: boolean;
  rule_verified?: boolean;
  trigger: string | null;
  trigger_label: string | null;
  trigger_date: string | null;
  skipped: { date: string; reason: string }[];
  error: string | null;
  confirmed_at: string | null;
  confirmed_by?: string | null;
};

export type KeyDate = { key: string; label: string; date: string | null };

/** Shape of GET /api/matters/{id}/deadlines (and PUT …/key-dates/{key}) */
export type MatterDeadlines = { key_dates: KeyDate[]; deadlines: Deadline[] };

/** A task on a matter, from /api/matters/{id}/tasks */
export type Task = {
  id: number;
  matter_id: number;
  title: string;
  due_on: string | null;
  days_until: number | null;
  done: boolean;
  assignee?: { id: number; name: string } | null;
  completed_at: string | null;
  completed_by?: string | null;
};

/** One row on the dashboard: a deadline or a task, in the same shape. */
export type DashboardItem = {
  type: "deadline" | "event" | "task";
  id: number;
  title: string;
  due_on: string | null;
  days_until: number | null;
  /** Deadline status, "open" for tasks, or the event kind for hearings and meetings. */
  status: DeadlineStatus | "open" | EventKind;
  starts_at: string | null;
  location: string | null;
  owner: "us" | "other_party" | null;
  assignee: string | null;
  matter: { id: number; reference: string; title: string; practice_area: PracticeArea };
};

/** Shape of GET /api/onboarding (owners only) */
export type Onboarding = {
  data: { rates: boolean; gmail: boolean; invoice_details: boolean; first_matter: boolean };
};

/** Shape of GET /api/dashboard */
export type DashboardSection = "pinned" | "overdue" | "today_items" | "upcoming";

export type Dashboard = {
  today: string;
  /** Real totals; each list below holds at most `limit` items unless ?all=<section>. */
  counts: Record<DashboardSection, number>;
  limit: number;
  pinned: DashboardItem[];
  overdue: DashboardItem[];
  today_items: DashboardItem[];
  upcoming: DashboardItem[];
};

/** One entry in the reminder bell, from GET /api/reminders */
export type Reminder = {
  id: number;
  kind: "deadline" | "task";
  title: string;
  when: string;
  due_on: string;
  read: boolean;
  created_at: string;
  matter: { id: number; reference: string; title: string };
};

export type ReminderFeed = { unread_count: number; data: Reminder[] };

export type EventKind = "hearing" | "meeting" | "other";

/** A hearing or meeting on a matter, from /api/matters/{id}/events. Times are local to the firm ("09:00"). */
export type MatterEvent = {
  id: number;
  matter_id: number;
  kind: EventKind;
  kind_label: string;
  title: string;
  date: string;
  starts_at: string | null;
  ends_at: string | null;
  location: string | null;
  cancelled: boolean;
};

/** One entry on the calendar: a deadline, a hearing/meeting, or a task. */
export type CalendarItem = {
  type: "deadline" | "event" | "task";
  id: number;
  title: string;
  date: string;
  starts_at: string | null;
  ends_at: string | null;
  status: DeadlineStatus | null;
  owner: "us" | "other_party" | null;
  kind: EventKind | null;
  location: string | null;
  assignee: string | null;
  matter: { id: number; reference: string; title: string; practice_area: PracticeArea };
};

/** Shape of GET /api/calendar */
export type CalendarData = { today: string; from: string; to: string; items: CalendarItem[] };

/** One uploaded file. Versions come newest first, so versions[0] is the current file. */
export type DocumentVersion = {
  id: number;
  version: number;
  original_name: string;
  mime_type: string;
  size: number; // bytes
  uploaded_by: string | null;
  uploaded_at: string; // ISO instant
};

/** A document on a matter, from /api/matters/{id}/documents. */
export type MatterDocument = {
  id: number;
  matter_id: number;
  name: string;
  folder: string | null;
  original_held_at: string | null;
  archived: boolean;
  versions: DocumentVersion[];
};

/** A time entry. Rates and amounts are only sent to people who can see billing. */
export type TimeEntry = {
  id: number;
  matter_id: number;
  matter?: { id: number; reference: string; title: string; payer_type: PayerType };
  user?: { id: number; name: string };
  worked_on: string;
  minutes: number;
  hours: string;
  description: string;
  billable: boolean;
  rate_cents?: number;
  amount_cents?: number;
  /** On an invoice (draft or sent): locked. `invoice` details only for billing people. */
  billed?: boolean;
  invoice?: InvoiceTag;
  can_edit: boolean;
};

export type TimeTotals = {
  minutes: number;
  hours: string;
  billable_minutes: number;
  billable_hours: string;
  billable_amount_cents?: number;
};

/** Shape of GET /api/matters/{id}/time-entries */
export type MatterTime = { data: TimeEntry[]; totals: TimeTotals; today: string };

/** Shape of GET /api/time-entries */
export type TimeSheet = MatterTime & { from: string; to: string };

/** Shape of GET /api/timer → data */
export type RunningTimer = {
  id: number;
  matter: { id: number; reference: string; title: string; payer_type: PayerType };
  description: string | null;
  started_at: string;
  elapsed_seconds: number;
  /** Paused: elapsed_seconds stays put until it's resumed. */
  paused: boolean;
  /** The firm's rule, so the stop panel can preview the logged hours. */
  rounding: TimeRounding;
};

export type RateTier = { id: number; name: string; hourly_rate_cents: number; is_default: boolean };

export type TimeRounding = "up" | "nearest" | "down";

/** Shape of GET /api/rate-tiers */
export type RateSettings = {
  data: RateTier[];
  rounding: TimeRounding;
  rounding_options: { value: TimeRounding; label: string }[];
};

export type InvoiceStatus = "draft" | "sent" | "partially_paid" | "paid" | "void";

/** Which invoice something is billed on. */
export type InvoiceTag = { id: number; label: string; status: InvoiceStatus };

export type Expense = {
  id: number;
  matter_id: number;
  incurred_on: string;
  description: string;
  amount_cents: number;
  pass_through: boolean;
  billable: boolean;
  invoice?: InvoiceTag | null;
  can_edit: boolean;
};

export type InvoiceLine = {
  id: number;
  kind: "flat_fee" | "time" | "expense" | "pass_through";
  section: "fees" | "expenses" | "pass_through";
  date: string | null;
  description: string;
  timekeeper: string | null;
  hours: string | null;
  rate_cents: number | null;
  amount_cents: number;
};

export type InvoiceFirm = { name: string; address: string | null; email: string | null; phone: string | null; footer: string | null };

/** Shape of an invoice from /api/invoices (lines, bill_to and firm only on the single-invoice endpoints). */
export type Invoice = {
  id: number;
  label: string;
  number: string | null;
  status: InvoiceStatus;
  status_label: string;
  matter?: { id: number; reference: string; title: string };
  issued_on: string | null;
  due_on: string | null;
  fees_cents: number;
  expenses_cents: number;
  pass_through_cents: number;
  total_cents: number;
  paid_cents: number;
  balance_cents: number;
  /** Days past the due date while unpaid (0 otherwise). */
  days_overdue: number;
  notes: string | null;
  bill_to?: string;
  firm?: InvoiceFirm;
  void_reason: string | null;
  voided_at: string | null;
  lines?: InvoiceLine[];
  payments?: Payment[];
};

export type PaymentMethod = "check" | "card" | "bank_transfer" | "cash" | "other";

export type Payment = {
  id: number;
  received_on: string;
  amount_cents: number;
  method: PaymentMethod;
  method_label: string;
  reference: string | null;
  note: string | null;
  recorded_by: string | null;
};

export type AgingBucket = "current" | "1_30" | "31_60" | "61_90" | "90_plus";

/** Shape of GET /api/receivables */
export type Receivables = {
  as_of: string;
  total_cents: number;
  buckets: { key: AgingBucket; label: string; balance_cents: number }[];
  data: {
    matter: { id: number; reference: string; title: string };
    clients: string[];
    balance_cents: number;
    oldest_days_overdue: number;
    invoices: { id: number; number: string; status: InvoiceStatus; issued_on: string; due_on: string; total_cents: number; balance_cents: number; days_overdue: number; bucket: AgingBucket }[];
  }[];
};

/** Shape of GET /api/matters/{id}/billing */
/** Shape of GET /api/matters/{id}/close-check → data: what's still open before closing. */
export type MatterCloseCheck = {
  upcoming_deadlines: number;
  open_tasks: number;
  upcoming_events: number;
  running_timers: number;
  unbilled_minutes: number;
  /** null for people who can't see billing. */
  unbilled_cents: number | null;
  draft_invoices: number | null;
};

export type MatterBilling = {
  can_invoice: boolean;
  why_not: string | null;
  unbilled_time: TimeTotals & { count: number };
  flat_fee: { total_cents: number | null; invoiced_cents: number; remaining_cents: number } | null;
  expenses: Expense[];
  invoices: Invoice[];
  today: string;
};

/** Shape of GET /api/settings/invoices */
export type InvoiceSettings = {
  name: string;
  invoice_address: string | null;
  invoice_email: string | null;
  invoice_phone: string | null;
  invoice_footer: string | null;
  invoice_due_days: number;
};

/** GET /api/gmail — the current member's own Gmail connection. */
export type GmailStatus = {
  /** False when the server has no Google OAuth client configured. */
  available: boolean;
  /** "fake" = the pretend demo mailbox (no Google needed). */
  driver: "google" | "fake";
  account: {
    email: string;
    connected_at: string;
    last_synced_at: string | null;
    /** Google stopped accepting our access (revoked in their Google account): reconnect. */
    needs_reconnect: boolean;
  } | null;
};

export type EmailAddress = { name: string | null; email: string };

export type EmailMessage = {
  id: number;
  from_name: string | null;
  from_email: string;
  to: EmailAddress[];
  cc: EmailAddress[];
  subject: string;
  sent_at: string;
  body_text: string;
  attachments: { filename: string; mime_type: string; size: number }[];
};

/** A Gmail thread on a matter. "suggested" ones are only ever sent to the mailbox owner. */
export type EmailFiling = {
  id: number;
  matter_id: number;
  status: "suggested" | "filed" | "dismissed";
  decided_by: string | null;
  decided_at: string | null;
  thread: {
    id: number;
    subject: string;
    mailbox: string;
    owner: string | null;
    last_message_at: string;
    message_count: number;
    snippet: string | null;
    from: string | null;
  };
  /** Only when one thread is opened (GET /api/email-filings/{id}). */
  messages?: EmailMessage[];
};

/** GET /api/matters/{id}/emails/search — a conversation in my Gmail (nothing is stored until filed). */
export type GmailSearchResult = {
  gmail_thread_id: string;
  subject: string;
  from: string;
  sent_at: string;
  snippet: string;
  filed_on_this_matter: boolean;
};

/** GET /api/search — a few of each, for jumping somewhere fast (F9). */
export type MatterSummary = { id: number; reference: string; title: string };
export type SearchResults = {
  query: string;
  contacts: { id: number; type: ContactType; name: string; email: string | null }[];
  matters: { id: number; reference: string; title: string; docket_number: string | null; status: "open" | "closed" }[];
  documents: { id: number; name: string; folder: string | null; matter: MatterSummary }[];
  tasks: { id: number; title: string; due_on: string | null; done: boolean; matter: MatterSummary }[];
};

/** GET /api/exports — Settings → Export (owners only). */
export type DataExport = {
  id: number;
  status: "queued" | "running" | "ready" | "failed" | "expired";
  requested_by: string | null;
  size: number | null;
  file_count: number | null;
  error: string | null;
  created_at: string;
  completed_at: string | null;
  expires_at: string | null;
  downloadable: boolean;
};
