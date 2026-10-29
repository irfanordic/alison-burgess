export type Role = "owner" | "lawyer" | "paralegal";

export type Ability =
  | "view-billing"
  | "confirm-deadlines"
  | "decide-conflicts"
  | "manage-members"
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
