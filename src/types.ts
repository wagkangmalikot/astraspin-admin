export type Role = "admin" | "support" | "viewer";

export type Permission =
  | "dashboard.view"
  | "players.view"
  | "players.update"
  | "wallet.adjust"
  | "transactions.view"
  | "withdrawals.review"
  | "games.view"
  | "games.update"
  | "promos.view"
  | "promos.manage"
  | "staff.view"
  | "staff.manage"
  | "audit.view";

export type Staff = { id: number; name: string; email: string; role: Role; active: boolean; created_at: string; permissions: Permission[] };

export type PlayerStatus = "active" | "suspended" | "self_excluded";
export type KycStatus = "verified" | "pending" | "rejected";

export type Player = {
  id: number;
  username: string;
  full_name: string;
  email?: string;
  region: string;
  vip_level: number;
  status: PlayerStatus;
  kyc_status: KycStatus;
  balance: number;
  bonus: number;
  registered_at: string;
  last_login_at: string;
};

export type TxType = "deposit" | "withdrawal" | "bet" | "win" | "bonus" | "adjustment";
export type TxStatus = "completed" | "pending" | "failed" | "rejected";

export type Transaction = {
  id: number;
  player_id: number;
  username?: string;
  type: TxType;
  amount: number;
  method: string | null;
  game: string | null;
  status: TxStatus;
  note: string | null;
  created_at: string;
};

export type AuditEntry = {
  id: number;
  staff_id: number;
  staff_name: string;
  staff_role?: Role;
  action: string;
  target_type: "player" | "game" | "promo" | "staff";
  target_id: number | null;
  details: string;
  created_at: string;
};

export type PlayerDetail = Player & {
  totals: { deposits: number; withdrawals: number; bets: number; wins: number };
  recent_transactions: Transaction[];
  history: AuditEntry[];
};

export type Game = {
  id: number;
  slug: string;
  name: string;
  provider: string;
  category: string;
  rtp: number;
  enabled: boolean;
  featured: boolean;
  plays_30d: number;
  wagered_30d: number;
};

export type Promo = {
  id: number;
  code: string;
  name: string;
  type: "percent" | "fixed";
  value: number;
  max_bonus: number;
  min_deposit: number;
  uses: number;
  max_uses: number | null;
  starts_at: string;
  ends_at: string;
  active: boolean;
};

export type Dashboard = {
  kpi: {
    players: number;
    new_players_30d: number;
    active_24h: number;
    deposits_30d: number;
    withdrawals_30d: number;
    ggr_30d: number;
    pending_withdrawals: number;
    pending_kyc: number;
  };
  daily: { date: string; deposits: number; withdrawals: number }[];
  top_games: { name: string; plays: number; wagered: number }[];
  deposit_methods: { method: string; count: number; total: number }[];
  recent_activity: AuditEntry[];
};
