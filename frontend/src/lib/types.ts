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
