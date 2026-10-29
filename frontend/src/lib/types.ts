export type Role = "owner" | "lawyer" | "paralegal";

export type Ability =
  | "view-billing"
  | "confirm-deadlines"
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
