
import { useCallback, useEffect, useRef, useState } from "react";

import {
  Users,
  UserCheck,
  ShieldCheck,
  FileSearch,
  ArrowUpRight,
  Search,
  LockKeyhole,
  Clock,
  CheckCircle2,
  AlertCircle,
  GraduationCap,
  ChevronRight,
  ArrowLeft,
  Copy,
  Plus,
  Pencil,
  X,
  Eye,
  EyeOff,
  BookOpen,
  ShieldAlert,
  ChevronLeft,
} from "lucide-react";
import { notifications } from "../../../shared/toast";

function getPasswordStrength(password: string): {
  score: number;
  label: string;
  criteria: {
    length: boolean;
    uppercase: boolean;
    lowercase: boolean;
    number: boolean;
    symbol: boolean;
  };
} {
  const criteria = {
    length: password.length >= 12 && new TextEncoder().encode(password).length <= 72,
    uppercase: /[A-Z]/.test(password),
    lowercase: /[a-z]/.test(password),
    number: /[0-9]/.test(password),
    symbol: /[^A-Za-z0-9]/.test(password),
  };

  const score = Object.values(criteria).filter(Boolean).length;
  const label =
    password.length === 0
      ? "Non renseigné"
      : score <= 2
        ? "Faible"
        : score <= 4
          ? "Moyen"
          : "Fort";

  return { score, label, criteria };
}

function PasswordStrength({ password }: { password: string }) {
  const strength = getPasswordStrength(password);
  const activeSegments = strength.score;

  return (
    <div className="password-strength">
      <div className="password-strength-heading">
        <span>Complexité du mot de passe</span>
        <strong className={`strength-${strength.score}`}>
          {strength.label}
        </strong>
      </div>
      <div className="password-gauge" aria-label={`Complexité : ${strength.label}`}>
        {[1, 2, 3, 4, 5].map((segment) => (
          <span
            key={segment}
            className={segment <= activeSegments ? `active strength-level-${strength.score}` : ""}
          />
        ))}
      </div>
      <div className="password-criteria">
        <span className={strength.criteria.length ? "valid" : ""}>12 à 72 octets</span>
        <span className={strength.criteria.uppercase ? "valid" : ""}>Majuscule</span>
        <span className={strength.criteria.lowercase ? "valid" : ""}>Minuscule</span>
        <span className={strength.criteria.number ? "valid" : ""}>Chiffre</span>
        <span className={strength.criteria.symbol ? "valid" : ""}>Symbole</span>
      </div>
    </div>
  );
}

const BAC_SERIES = [
  ["C", "C"],
  ["D", "D"],
  ["E", "E"],
  ["F", "F"],
  ["S", "S"],
  ["H", "H"],
  ["EQUIVALENTE", "Autre série équivalente"],
];

const ACCOUNT_PAGE_SIZE = 25;

function localToday(): string {
  const parts = new Intl.DateTimeFormat("en-US", {
    timeZone: "Africa/Brazzaville",
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
  }).formatToParts(new Date());
  const value = (type: string) => parts.find((part) => part.type === type)?.value ?? "";
  return `${value("year")}-${value("month")}-${value("day")}`;
}

function roleLabel(code: string): string {
  return roles.find(([roleCode]) => roleCode === code)?.[1] ?? code;
}

function formatAuditDate(value: string): string {
  const parsed = new Date(`${value.replace(" ", "T")}Z`);
  return Number.isNaN(parsed.getTime())
    ? value
    : parsed.toLocaleString("fr-FR");
}

import { useNavigate, useParams } from "react-router-dom";

import {
  getCsrfToken,
  getAuth,
  getCurrentUser,
  postAuth,
  type AuthUser,
  type LoginResult,
  type SetupConfirmation,
  type TwoFactorSetup,
} from "../services/authService";
import { validateCandidateBirthDate } from "../utils/candidateBirthDate";

type DashboardActivity = {
  id_audit: number;
  horodatage: string;
  utilisateur: string;
  objet: string;
  action: string;
  resultat: string;
};

type DashboardData = {
  accounts_total?: number;
  accounts_active?: number;
  accounts_disabled?: number;
  accounts_pending?: number;
  roles?: Array<{ role_code: string; quantity: number }>;
  events_30_days?: number;
  sensitive_accesses_30_days?: number;
  failures_30_days?: number;
  recent_activity: DashboardActivity[];
};

export function DashboardPage({
  variant,
}: {
  variant: "admin" | "security";
}) {
  const navigate = useNavigate();
  const [data, setData] = useState<DashboardData | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");

  useEffect(() => {
    let active = true;
    getAuth<DashboardData>(
      variant === "admin"
        ? "/iam/dashboard/admin"
        : "/iam/dashboard/security"
    )
      .then((response) => {
        if (active && response.data) setData(response.data);
      })
      .catch((cause) => {
        if (active) {
          setError(cause instanceof Error
            ? cause.message
            : "Impossible de charger les indicateurs.");
        }
      })
      .finally(() => {
        if (active) setLoading(false);
      });

    return () => {
      active = false;
    };
  }, [variant]);

  const adminStats = [
    { label: "Comptes utilisateurs", value: data?.accounts_total, detail: "Tous les comptes", icon: Users, color: "blue" },
    { label: "Comptes actifs", value: data?.accounts_active, detail: "Autorisés à se connecter", icon: UserCheck, color: "green" },
    { label: "Comptes désactivés", value: data?.accounts_disabled, detail: "Accès suspendus", icon: ShieldAlert, color: "orange" },
    { label: "À activer", value: data?.accounts_pending, detail: "Activation en attente", icon: Clock, color: "purple" },
  ];
  const securityStats = [
    { label: "Événements sécurité", value: data?.events_30_days, detail: "30 derniers jours", icon: ShieldCheck, color: "blue" },
    { label: "Accès sensibles", value: data?.sensitive_accesses_30_days, detail: "30 derniers jours", icon: FileSearch, color: "orange" },
    { label: "Échecs enregistrés", value: data?.failures_30_days, detail: "30 derniers jours", icon: AlertCircle, color: "purple" },
  ];
  const stats = variant === "admin" ? adminStats : securityStats;
  const activityTarget = variant === "admin"
    ? "/iam/audit"
    : "/iam/audit/acces-sensibles";
  const activityTitle = variant === "admin"
    ? "Activités récentes"
    : "Accès sensibles récents";

  return (
    <div className="dashboard-page">
      {variant === "admin" ? (
      <section className="welcome-banner">
        <div className="welcome-content">
          <span className="welcome-tag">ESPACE D'ADMINISTRATION</span>
          <h2>Administration FST-UCC</h2>
          <p>
            Vue opérationnelle des comptes et des habilitations de la faculté.
          </p>
          <button
            className="welcome-button"
            onClick={() => navigate("/iam/comptes")}
          >
            Gérer les utilisateurs <ArrowUpRight size={17} />
          </button>
        </div>

        <div className="welcome-illustration">
          <div className="illustration-circle">
            <GraduationCap size={78} strokeWidth={1.2} />
          </div>
        </div>
      </section>
      ) : (
      <section className="security-welcome">
        <div>
          <span className="welcome-tag">ESPACE DSI · SÉCURITÉ</span>
          <h2>Surveillance des accès et de la sécurité</h2>
          <p>Consultez les accès sensibles et les événements de sécurité autorisés.</p>
        </div>
        <div className="security-welcome-icon"><ShieldAlert size={36} /></div>
      </section>
      )}

      <div className="section-heading">
        <div>
          <h2>{variant === "admin" ? "Vue d’ensemble des comptes" : "Indicateurs de sécurité"}</h2>
          <p>{variant === "admin" ? "Données courantes provenant de la base métier" : "Événements enregistrés sur les 30 derniers jours"}</p>
        </div>
        {variant === "security" && <span className="date-label">Fenêtre : 30 jours</span>}
      </div>

      <section className="stats-grid">
        {stats.map((stat) => {
          const Icon = stat.icon;

          return (
            <article className="stat-card" key={stat.label}>
              <div className={`stat-icon ${stat.color}`}>
                <Icon size={22} />
              </div>
              <div className="stat-value">{loading ? "…" : stat.value ?? "0"}</div>
              <h3>{stat.label}</h3>
              <p>{stat.detail}</p>
            </article>
          );
        })}
      </section>

      {error && <p className="warning-banner" role="alert">{error}</p>}

      {variant === "admin" && (
        <section className="content-card dashboard-role-card">
          <div className="card-heading">
            <div>
              <h2>Répartition par rôle</h2>
              <p>Nombre de comptes attribués à chaque rôle</p>
            </div>
            <button className="text-button" onClick={() => navigate("/iam/roles")}>
              Habilitations <ChevronRight size={16} />
            </button>
          </div>
          {loading ? (
            <div className="role-distribution-loading">Chargement…</div>
          ) : (
            <div className="role-stat-grid">
              {(data?.roles ?? []).map((role) => {
                const maximum = Math.max(
                  1,
                  ...((data?.roles ?? []).map((entry) => entry.quantity))
                );
                const percent = Math.round((role.quantity / maximum) * 100);
                return (
                  <article className="role-stat-card" key={role.role_code}>
                    <div className="role-stat-heading">
                      <div className="role-stat-icon"><ShieldCheck size={18} /></div>
                      <span>{roleLabel(role.role_code)}</span>
                    </div>
                    <strong className="role-stat-value">{role.quantity}</strong>
                    <div
                      className="role-stat-bar"
                      aria-label={`${role.quantity} compte(s) pour ${roleLabel(role.role_code)}`}
                    >
                      <span style={{ width: `${percent}%` }} />
                    </div>
                    <small>{role.quantity} compte{role.quantity > 1 ? "s" : ""}</small>
                  </article>
                );
              })}
            </div>
          )}
        </section>
      )}

      {variant === "security" ? (
        <section className="content-card sensitive-access-card">
          <div className="card-heading">
            <div>
              <h2>Accès sensibles récents</h2>
              <p>Dernières opérations réellement journalisées</p>
            </div>
            <button
              className="text-button"
              onClick={() => navigate("/iam/audit/acces-sensibles")}
            >
              Consulter <ChevronRight size={16} />
            </button>
          </div>
          {loading ? (
            <div className="empty-state"><p>Chargement des accès sensibles…</p></div>
          ) : !data?.recent_activity.length ? (
            <div className="sensitive-empty-state">
              <div className="empty-icon"><ShieldCheck size={28} /></div>
              <h3>Aucun accès sensible récent</h3>
              <p>Le journal ne contient aucune opération à afficher sur cette période.</p>
            </div>
          ) : (
            <div className="sensitive-table-wrap">
              <table className="sensitive-table">
                <thead>
                  <tr>
                    <th>Date et heure</th>
                    <th>Utilisateur</th>
                    <th>Action effectuée</th>
                    <th>Ressource concernée</th>
                    <th>Résultat</th>
                  </tr>
                </thead>
                <tbody>
                  {data.recent_activity.map((activity) => {
                    const refused = /refus|echec|échec|interdit|invalid/i.test(
                      `${activity.action} ${activity.resultat}`
                    );
                    return (
                      <tr key={activity.id_audit}>
                        <td>{formatAuditDate(activity.horodatage)}</td>
                        <td>{activity.utilisateur}</td>
                        <td>{activity.action}</td>
                        <td>{activity.objet}</td>
                        <td>
                          <span className={`sensitive-status ${refused ? "refused" : "allowed"}`}>
                            {refused ? "Refusé" : "Autorisé"}
                          </span>
                          <small>{activity.resultat}</small>
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
          )}
        </section>
      ) : (
        <section className="content-card activity-card">
          <div className="card-heading">
            <div>
              <h2>{activityTitle}</h2>
              <p>Dernières opérations réellement journalisées</p>
            </div>
            <button className="text-button" onClick={() => navigate(activityTarget)}>
              Consulter <ChevronRight size={16} />
            </button>
          </div>
          {loading ? (
            <div className="empty-state"><p>Chargement des activités…</p></div>
          ) : !data?.recent_activity.length ? (
            <div className="empty-state"><p>Aucune activité enregistrée pour le moment.</p></div>
          ) : (
            <div className="activity-list">
              {data.recent_activity.map((activity) => (
                <div className="activity-item" key={activity.id_audit}>
                  <div className="activity-icon info"><LockKeyhole size={18} /></div>
                  <div className="activity-description">
                    <strong>{activity.objet} · {activity.action}</strong>
                    <span>{activity.resultat}</span>
                    <small><Clock size={13} /> {formatAuditDate(activity.horodatage)} · {activity.utilisateur}</small>
                  </div>
                </div>
              ))}
            </div>
          )}
        </section>
      )}
    </div>
  );
}

function PaginationBar({
  offset,
  pageSize,
  total,
  onPageChange,
}: {
  offset: number;
  pageSize: number;
  total: number;
  onPageChange: (offset: number) => void;
}) {
  if (total === 0) return null;
  const pages = Math.ceil(total / pageSize);
  const currentPage = Math.floor(offset / pageSize) + 1;
  const candidates = [...new Set([1, currentPage - 1, currentPage, currentPage + 1, pages])]
    .filter((page) => page >= 1 && page <= pages)
    .sort((left, right) => left - right);
  const pageItems: Array<number | "ellipsis"> = [];
  candidates.forEach((page, index) => {
    if (index > 0 && page - candidates[index - 1] > 1) pageItems.push("ellipsis");
    pageItems.push(page);
  });

  return (
    <div className="pagination-bar">
      <span>{offset + 1}–{Math.min(offset + pageSize, total)} sur {total}</span>
      <div className="pagination-controls">
        <button
          type="button"
          className="secondary-button"
          disabled={currentPage === 1}
          onClick={() => onPageChange(offset - pageSize)}
        >
          <ChevronLeft size={16} /> Précédent
        </button>
        {pageItems.map((page, index) => page === "ellipsis" ? (
          <span className="pagination-ellipsis" key={`ellipsis-${index}`}>…</span>
        ) : (
          <button
            type="button"
            className={`pagination-page ${currentPage === page ? "active" : ""}`}
            aria-current={currentPage === page ? "page" : undefined}
            aria-label={`Page ${page}`}
            key={page}
            onClick={() => onPageChange((page - 1) * pageSize)}
          >
            {page}
          </button>
        ))}
        <button
          type="button"
          className="secondary-button"
          disabled={currentPage === pages}
          onClick={() => onPageChange(offset + pageSize)}
        >
          Suivant <ChevronRight size={16} />
        </button>
      </div>
    </div>
  );
}

export function AccountsPage() {
  type StaffAccount = {
    id_utilisateur: number;
    identifiant_connexion: string;
    email: string;
    role: string;
    statut_compte: string;
    id_centre: number | null;
    centre_code?: string | null;
    centre_libelle?: string | null;
  };

  const [accounts, setAccounts] = useState<StaffAccount[]>([]);
  const [search, setSearch] = useState("");
  const [roleFilter, setRoleFilter] = useState("");
  const [statusFilter, setStatusFilter] = useState("");
  const [offset, setOffset] = useState(0);
  const [total, setTotal] = useState(0);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [success, setSuccess] = useState("");
  const [editing, setEditing] = useState<StaffAccount | null>(null);
  const [creating, setCreating] = useState(false);
  const [form, setForm] = useState({
    identifiant_connexion: "",
    email: "",
    role: "AGENT_ADMINISTRATIF",
    id_centre: "",
  });
  const [saving, setSaving] = useState(false);
  const [centerModal, setCenterModal] = useState(false);
  const [centerSearch, setCenterSearch] = useState("");
  const [detail, setDetail] = useState<Record<string, unknown> | null>(null);
  const [roleTarget, setRoleTarget] = useState<StaffAccount | null>(null);
  const [availableRoles, setAvailableRoles] = useState<Array<{
    role_code: string;
    libelle: string;
  }>>([]);
  const [assignedRoles, setAssignedRoles] = useState<string[]>([]);
  const [primaryRole, setPrimaryRole] = useState("");
  const [centers, setCenters] = useState<Array<{
    id_centre: number;
    code: string;
    libelle: string;
    localisation: string | null;
  }>>([]);

  const loadAccounts = useCallback(async () => {
    setLoading(true);
    setError("");

    try {
      const response = await getAuth<{
        accounts: StaffAccount[];
        pagination: { total: number };
      }>(
        "/staff/accounts",
        {
          search,
          role: roleFilter,
          statut: statusFilter,
          limit: ACCOUNT_PAGE_SIZE,
          offset,
        }
      );
      setAccounts(response.data?.accounts ?? []);
      setTotal(response.data?.pagination?.total ?? 0);
    } catch (err) {
      setError(err instanceof Error ? err.message : "Impossible de charger les comptes.");
    } finally {
      setLoading(false);
    }
  }, [search, roleFilter, statusFilter, offset]);

  useEffect(() => {
    const timeout = window.setTimeout(() => {
      void loadAccounts();
    }, 350);

    return () => window.clearTimeout(timeout);
  }, [loadAccounts]);

  const loadCenters = useCallback(async (searchValue: string) => {
    try {
      const response = await getAuth<{ centers: typeof centers }>(
        "/staff/centers",
        { search: searchValue, limit: 100 }
      );
      setCenters(response.data?.centers ?? []);
    } catch (err) {
      setError(err instanceof Error ? err.message : "Impossible de charger les centres.");
    }
  }, []);

  function openCenterModal() {
    setCenterModal(true);
    setCenterSearch("");
  }

  useEffect(() => {
    if (!centerModal) return;
    const timeout = window.setTimeout(() => {
      void loadCenters(centerSearch);
    }, 250);
    return () => window.clearTimeout(timeout);
  }, [centerSearch, centerModal, loadCenters]);

  async function changeStatus(account: StaffAccount, reactivate: boolean) {
    const action = reactivate ? "réactiver" : "désactiver";
    if (!window.confirm(`Confirmer la ${action} du compte ${account.identifiant_connexion} ?`)) {
      return;
    }
    setError("");
    setSuccess("");

    try {
      const csrfToken = await getCsrfToken();
      await postAuth(
        reactivate
          ? "/staff/accounts/reactivate"
          : "/staff/accounts/deactivate",
        csrfToken,
        { id_utilisateur: String(account.id_utilisateur) }
      );
      setSuccess(
        reactivate
          ? "Le compte a été réactivé."
          : "Le compte a été désactivé."
      );
      await loadAccounts();
    } catch (err) {
      setError(err instanceof Error ? err.message : "Modification impossible.");
    }
  }

  async function loadDetails(account: StaffAccount) {
    setError("");
    try {
      const response = await getAuth<{ account: Record<string, unknown> }>(
        "/staff/accounts/detail",
        { id_utilisateur: account.id_utilisateur }
      );
      setDetail(response.data?.account ?? null);
    } catch (cause) {
      setError(cause instanceof Error
        ? cause.message
        : "Impossible de charger le détail du compte.");
    }
  }

  async function openRoleAssignment(account: StaffAccount) {
    setError("");
    try {
      const [matrix, userRoleResponse] = await Promise.all([
        getAuth<{ roles: Array<{ role_code: string; libelle: string }> }>("/iam/roles"),
        getAuth<{ roles: Array<{ role_code: string; est_principal: number }> }>(
          "/iam/users/roles",
          { id_utilisateur: account.id_utilisateur }
        ),
      ]);
      const rolesForStaff = (matrix.data?.roles ?? [])
        .filter((role) => role.role_code !== "CANDIDAT");
      const assigned = userRoleResponse.data?.roles ?? [];
      setAvailableRoles(rolesForStaff);
      setAssignedRoles(assigned.map((role) => role.role_code));
      setPrimaryRole(
        assigned.find((role) => Number(role.est_principal) === 1)?.role_code
          ?? account.role
      );
      setRoleTarget(account);
    } catch (cause) {
      setError(cause instanceof Error
        ? cause.message
        : "Impossible de charger les rôles du compte.");
    }
  }

  async function saveRoleAssignment(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!roleTarget) return;
    setSaving(true);
    setError("");
    setSuccess("");
    try {
      const csrfToken = await getCsrfToken();
      await postAuth("/iam/users/roles", csrfToken, {
        id_utilisateur: String(roleTarget.id_utilisateur),
        roles: assignedRoles,
        role_principal: primaryRole,
      });
      setSuccess("Les rôles du compte ont été mis à jour.");
      setRoleTarget(null);
      await loadAccounts();
    } catch (cause) {
      setError(cause instanceof Error
        ? cause.message
        : "Impossible d’enregistrer les rôles.");
    } finally {
      setSaving(false);
    }
  }

  async function resendActivation(account: StaffAccount) {
    if (!window.confirm(`Envoyer un nouveau lien d’activation à ${account.email} ?`)) {
      return;
    }
    setError("");
    setSuccess("");

    try {
      const csrfToken = await getCsrfToken();
      const response = await postAuth<{ email_envoye: boolean }>(
        "/account/activation/resend",
        csrfToken,
        {
        email: account.email,
        }
      );

      setSuccess(
        response.data?.email_envoye === false
          ? "L’envoi a échoué. Aucun lien n’a été enregistré; vérifiez Brevo ou configurez Mailpit en local."
          : "Un nouveau lien d’activation a été demandé pour ce compte."
      );
    } catch (err) {
      setError(
        err instanceof Error
          ? err.message
          : "Impossible d’envoyer le lien d’activation."
      );
    }
  }

  function openCreate() {
    setEditing(null);
    setCreating(true);
    setForm({
      identifiant_connexion: "",
      email: "",
      role: "AGENT_ADMINISTRATIF",
      id_centre: "",
    });
  }

  function openEdit(account: StaffAccount) {
    setCreating(false);
    setEditing(account);
    setForm({
      identifiant_connexion: account.identifiant_connexion,
      email: account.email,
      role: account.role,
      id_centre: account.id_centre?.toString() ?? "",
    });
  }

  function closeForm() {
    setCreating(false);
    setEditing(null);
  }

  async function saveAccount(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setSaving(true);
    setError("");
    setSuccess("");

    try {
      const csrfToken = await getCsrfToken();
      const body: Record<string, string> = {
        identifiant_connexion: form.identifiant_connexion.trim(),
        email: form.email.trim(),
        role: form.role,
      };

      if (form.id_centre.trim()) {
        body.id_centre = form.id_centre.trim();
      }

      if (editing) {
        body.id_utilisateur = String(editing.id_utilisateur);
        await postAuth("/staff/accounts/update", csrfToken, body);
        setSuccess("Le compte a été modifié.");
      } else {
        const response = await postAuth<{ email_envoye: boolean }>(
          "/staff/accounts",
          csrfToken,
          body
        );
        setSuccess(
          response.data?.email_envoye === false
            ? "Le compte a été créé, mais l’e-mail n’a pas été livré. Aucun lien n’a été journalisé."
            : "Le compte a été créé et le lien d’activation a été envoyé."
        );
      }

      closeForm();
      await loadAccounts();
    } catch (err) {
      setError(err instanceof Error ? err.message : "Enregistrement impossible.");
    } finally {
      setSaving(false);
    }
  }

  return (
    <div className="module-page">
      <div className="page-intro">
        <div>
          <h2>Comptes utilisateurs</h2>
          <p>Administration des comptes du personnel de la FST-UCC.</p>
        </div>
        <button className="primary-button" onClick={openCreate}>
          <Plus size={18} /> Nouveau compte
        </button>
      </div>

      <div className="info-banner">
        <ShieldCheck size={20} />
        <span>
          La création, la modification et la désactivation sont réservées
          aux administrateurs.
        </span>
      </div>

      <section className="content-card table-card">
        <div className="table-toolbar">
          <div className="search-field">
            <Search size={18} />
            <input
              value={search}
              onChange={(event) => { setOffset(0); setSearch(event.target.value); }}
              placeholder="Rechercher un identifiant ou e-mail..."
            />
          </div>
          <div className="account-filters">
            <select
              value={roleFilter}
              onChange={(event) => { setOffset(0); setRoleFilter(event.target.value); }}
              aria-label="Filtrer par rôle"
            >
              <option value="">Tous les rôles</option>
              {roles.filter(([code]) => code !== "CANDIDAT").map(([code, label]) => (
                <option key={code} value={code}>{label}</option>
              ))}
            </select>
            <select
              value={statusFilter}
              onChange={(event) => { setOffset(0); setStatusFilter(event.target.value); }}
              aria-label="Filtrer par statut"
            >
              <option value="">Tous les statuts</option>
              <option value="ACTIF">Actifs</option>
              <option value="EN_ATTENTE_ACTIVATION">En attente</option>
              <option value="SUSPENDU">Suspendus</option>
              <option value="DESACTIVE">Désactivés</option>
            </select>
          </div>
        </div>

        {error && <p className="warning-banner">{error}</p>}
        {success && <p className="success-banner">{success}</p>}

        {loading ? (
          <div className="empty-state"><p>Chargement...</p></div>
        ) : accounts.length === 0 ? (
          <div className="empty-state">
            <div className="empty-icon"><Users size={30} /></div>
            <h3>Aucun compte trouvé</h3>
          </div>
        ) : (
          <div className="accounts-table">
            {accounts.map((account) => (
              <div className="role-row" key={account.id_utilisateur}>
                <div className="role-description">
                  <strong>{account.identifiant_connexion}</strong>
                  <span>{account.email} — {account.role}</span>
                  {account.id_centre !== null && (
                    <span>
                      Centre : {account.centre_libelle ?? `Centre ${account.id_centre}`}
                      {account.centre_code ? ` · ${account.centre_code}` : ""}
                    </span>
                  )}
                </div>
                <span className="role-status">{account.statut_compte}</span>
                <div className="account-actions">
                  <button
                    className="secondary-button"
                    onClick={() => void loadDetails(account)}
                  >
                    Détails
                  </button>
                  <button
                    className="secondary-button"
                    onClick={() => void openRoleAssignment(account)}
                  >
                    Rôles
                  </button>
                  <button
                    className="icon-button"
                    title="Modifier le compte"
                    onClick={() => openEdit(account)}
                  >
                    <Pencil size={16} />
                  </button>
                  {account.statut_compte === "EN_ATTENTE_ACTIVATION" && (
                    <button
                      className="secondary-button"
                      onClick={() => void resendActivation(account)}
                    >
                      Renvoyer le lien
                    </button>
                  )}
                  {account.statut_compte === "DESACTIVE" ? (
                    <button
                      className="secondary-button"
                      onClick={() => void changeStatus(account, true)}
                    >
                      Réactiver
                    </button>
                  ) : (
                    <button
                      className="secondary-button"
                      onClick={() => void changeStatus(account, false)}
                    >
                      Désactiver
                    </button>
                  )}
                </div>
              </div>
            ))}
          </div>
        )}
        {!loading && (
          <PaginationBar
            offset={offset}
            pageSize={ACCOUNT_PAGE_SIZE}
            total={total}
            onPageChange={(nextOffset) => setOffset(Math.max(0, nextOffset))}
          />
        )}
      </section>

      {(creating || editing) && (
        <div className="modal-backdrop" role="presentation">
          <section className="account-modal" role="dialog" aria-modal="true">
            <div className="modal-heading">
              <div>
                <h3>{editing ? "Modifier le compte" : "Nouveau compte"}</h3>
                <p>{editing ? "Mettez à jour les informations du personnel." : "Créez un compte professionnel et envoyez son activation."}</p>
              </div>
              <button className="icon-button" onClick={closeForm} aria-label="Fermer">
                <X size={18} />
              </button>
            </div>

            <form className="account-form" onSubmit={saveAccount}>
              <label>
                Identifiant de connexion
                <input
                  value={form.identifiant_connexion}
                  onChange={(event) => setForm({ ...form, identifiant_connexion: event.target.value })}
                  required
                />
              </label>
              <label>
                Adresse e-mail
                <input
                  type="email"
                  value={form.email}
                  onChange={(event) => setForm({ ...form, email: event.target.value })}
                  required
                />
              </label>
              <label>
                Rôle principal
                <select
                  value={form.role}
                  onChange={(event) => setForm({ ...form, role: event.target.value })}
                  required
                >
                  {roles.filter(([code]) => code !== "CANDIDAT").map(([code, label]) => (
                    <option key={code} value={code}>{label}</option>
                  ))}
                </select>
              </label>
              <small className="account-form-hint">
                Les rôles secondaires se gèrent avec l’action « Rôles » du compte.
              </small>
              {(form.role === "AGENT_CENTRE" || form.id_centre) && (
                <label>
                  Centre de rattachement
                  <button
                    type="button"
                    className="center-select-button"
                    onClick={openCenterModal}
                  >
                    {form.id_centre
                      ? centers.find((center) => String(center.id_centre) === form.id_centre)?.libelle ?? `Centre ${form.id_centre}`
                      : "Choisir un centre"}
                  </button>
                </label>
              )}

              <div className="modal-actions">
                <button type="button" className="secondary-button" onClick={closeForm}>
                  Annuler
                </button>
                <button type="submit" className="primary-button" disabled={saving}>
                  {saving ? "Enregistrement..." : editing ? "Modifier" : "Créer le compte"}
                </button>
              </div>
            </form>
          </section>
        </div>
      )}

      {centerModal && (
        <div className="modal-backdrop" role="presentation">
          <section className="center-modal" role="dialog" aria-modal="true">
            <div className="modal-heading">
              <div>
                <h3>Choisir un centre</h3>
                <p>Recherchez dynamiquement le centre de rattachement.</p>
              </div>
              <button
                type="button"
                className="icon-button"
                onClick={() => setCenterModal(false)}
                aria-label="Fermer"
              >
                <X size={18} />
              </button>
            </div>

            <div className="center-modal-body">
              <div className="search-field center-modal-search">
                <Search size={18} />
                <input
                  value={centerSearch}
                  onChange={(event) => setCenterSearch(event.target.value)}
                  placeholder="Code, nom ou localisation..."
                  autoFocus
                />
              </div>

              <div className="center-results">
                {centers.map((center) => (
                  <button
                    type="button"
                    className="center-result"
                    key={center.id_centre}
                    onClick={() => {
                      setForm({
                        ...form,
                        id_centre: String(center.id_centre),
                      });
                      setCenterModal(false);
                    }}
                  >
                    <span>
                      <strong>{center.libelle}</strong>
                      <small>{center.code} · {center.localisation ?? "Localisation non renseignée"}</small>
                    </span>
                    {String(center.id_centre) === form.id_centre && (
                      <CheckCircle2 size={18} />
                    )}
                  </button>
                ))}
                {centers.length === 0 && (
                  <div className="empty-state"><p>Aucun centre trouvé.</p></div>
                )}
              </div>
            </div>
          </section>
        </div>
      )}

      {detail && (
        <div className="modal-backdrop" role="presentation">
          <section className="account-modal" role="dialog" aria-modal="true" aria-labelledby="account-detail-title">
            <div className="modal-heading">
              <div>
                <h3 id="account-detail-title">Détail du compte</h3>
                <p>Informations du compte du personnel.</p>
              </div>
              <button type="button" className="icon-button" onClick={() => setDetail(null)} aria-label="Fermer">
                <X size={18} />
              </button>
            </div>
            <dl className="account-detail-list">
              <div><dt>Identifiant</dt><dd>{String(detail.identifiant_connexion ?? "—")}</dd></div>
              <div><dt>E-mail</dt><dd>{String(detail.email ?? "—")}</dd></div>
              <div><dt>Rôle principal</dt><dd>{roleLabel(String(detail.role ?? ""))}</dd></div>
              <div><dt>Statut</dt><dd>{String(detail.statut_compte ?? "—")}</dd></div>
              <div><dt>Centre</dt><dd>{String(detail.centre_libelle ?? "Non associé")}</dd></div>
              <div>
                <dt>Rôles attribués</dt>
                <dd>
                  {Array.isArray(detail.roles)
                    ? (detail.roles as Array<{ libelle: string }>).map((role) => role.libelle).join(", ")
                    : "—"}
                </dd>
              </div>
            </dl>
          </section>
        </div>
      )}

      {roleTarget && (
        <div className="modal-backdrop" role="presentation">
          <form className="account-modal role-assignment-modal" role="dialog" aria-modal="true" onSubmit={saveRoleAssignment}>
            <div className="modal-heading">
              <div>
                <h3>Rôles attribués</h3>
                <p>{roleTarget.identifiant_connexion} · cochez un ou plusieurs rôles.</p>
              </div>
              <button type="button" className="icon-button" onClick={() => setRoleTarget(null)} aria-label="Fermer">
                <X size={18} />
              </button>
            </div>
            <div className="role-assignment-list">
              {availableRoles.map((role) => (
                <label key={role.role_code} className="permission-option">
                  <input
                    type="checkbox"
                    checked={assignedRoles.includes(role.role_code)}
                    onChange={(event) => {
                      const next = event.target.checked
                        ? [...assignedRoles, role.role_code]
                        : assignedRoles.filter((code) => code !== role.role_code);
                      setAssignedRoles(next);
                      if (!next.includes(primaryRole)) setPrimaryRole(next[0] ?? "");
                    }}
                  />
                  <span><strong>{role.libelle}</strong><small>{role.role_code}</small></span>
                </label>
              ))}
            </div>
            <label className="primary-role-select">
              Rôle principal utilisé pour la connexion
              <select value={primaryRole} onChange={(event) => setPrimaryRole(event.target.value)} required>
                {assignedRoles.map((code) => (
                  <option key={code} value={code}>{roleLabel(code)}</option>
                ))}
              </select>
            </label>
            <div className="modal-actions">
              <button type="button" className="secondary-button" onClick={() => setRoleTarget(null)}>Annuler</button>
              <button type="submit" className="primary-button" disabled={saving || assignedRoles.length === 0 || !assignedRoles.includes(primaryRole)}>
                {saving ? "Enregistrement…" : "Enregistrer les rôles"}
              </button>
            </div>
          </form>
        </div>
      )}
    </div>
  );
}

const roles = [
  ["CANDIDAT", "Candidat"],
  ["AGENT_CENTRE", "Agent de centre"],
  ["AGENT_ADMINISTRATIF", "Agent administratif"],
  ["SECRETAIRE_ACADEMIQUE", "Secrétaire académique"],
  ["CORRECTEUR", "Correcteur"],
  ["MEMBRE_COMMISSION", "Membre de commission"],
  ["RESPONSABLE_FACULTE", "Responsable de faculté"],
  ["ADMINISTRATEUR", "Administrateur"],
  ["DSI", "Directeur des systèmes d'information"],
];

export function RolesPage() {
  type Permission = {
    permission_code: string;
    module: string;
    libelle: string;
  };
  type RoleRecord = {
    role_code: string;
    libelle: string;
    permissions: string[];
  };

  const [roleRecords, setRoleRecords] = useState<RoleRecord[]>([]);
  const [permissionCatalog, setPermissionCatalog] = useState<Permission[]>([]);
  const [selectedRole, setSelectedRole] = useState("");
  const [selectedPermissions, setSelectedPermissions] = useState<string[]>([]);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState("");
  const [success, setSuccess] = useState("");

  useEffect(() => {
    let active = true;
    getAuth<{
      roles: RoleRecord[];
      permissions: Permission[];
    }>("/iam/roles")
      .then((response) => {
        if (!active) return;
        const nextRoles = response.data?.roles ?? [];
        setRoleRecords(nextRoles);
        setPermissionCatalog(response.data?.permissions ?? []);
        const currentRole = nextRoles[0];
        if (currentRole) {
          setSelectedRole(currentRole.role_code);
          setSelectedPermissions(currentRole.permissions);
        }
      })
      .catch((cause) => {
        if (active) {
          setError(cause instanceof Error
            ? cause.message
            : "Impossible de charger les habilitations.");
        }
      })
      .finally(() => {
        if (active) setLoading(false);
      });

    return () => {
      active = false;
    };
  }, []);

  function chooseRole(roleCode: string) {
    const role = roleRecords.find((entry) => entry.role_code === roleCode);
    if (!role) return;
    setSelectedRole(roleCode);
    setSelectedPermissions(role.permissions);
    setSuccess("");
  }

  async function savePermissions(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setSaving(true);
    setError("");
    setSuccess("");
    try {
      const csrfToken = await getCsrfToken();
      await postAuth("/iam/roles/permissions", csrfToken, {
        role_code: selectedRole,
        permissions: selectedPermissions,
      });
      setSuccess(`Les habilitations de ${roleLabel(selectedRole)} ont été enregistrées.`);
      setRoleRecords((current) => current.map((role) => (
        role.role_code === selectedRole
          ? { ...role, permissions: [...selectedPermissions] }
          : role
      )));
    } catch (cause) {
      setError(cause instanceof Error
        ? cause.message
        : "Impossible d’enregistrer les habilitations.");
    } finally {
      setSaving(false);
    }
  }

  const selectedRecord = roleRecords.find((role) => role.role_code === selectedRole);
  const groupedPermissions = permissionCatalog.reduce<Record<string, Permission[]>>(
    (groups, permission) => {
      (groups[permission.module] ??= []).push(permission);
      return groups;
    },
    {}
  );

  return (
    <div className="module-page roles-management">
      <div className="page-intro">
        <div>
          <h2>Rôles et habilitations</h2>
          <p>Configurez les autorisations réellement vérifiées par l’API.</p>
        </div>
      </div>

      {error && <p className="warning-banner" role="alert">{error}</p>}
      {success && <p className="success-banner" role="status">{success}</p>}

      {loading ? (
        <div className="content-card empty-state"><p>Chargement des rôles…</p></div>
      ) : (
        <div className="role-management-grid">
          <section className="content-card role-picker">
            <h3>Rôles existants</h3>
            <p>Les codes des rôles historiques sont conservés.</p>
            {roleRecords.map((role, index) => (
              <button
                key={role.role_code}
                className={`role-picker-item ${selectedRole === role.role_code ? "selected" : ""}`}
                onClick={() => chooseRole(role.role_code)}
                type="button"
              >
                <span className="role-number">{String(index + 1).padStart(2, "0")}</span>
                <span className="role-description">
                  <strong>{role.libelle}</strong>
                  <span>{role.role_code}</span>
                </span>
                <span className="role-status">{role.permissions.length}</span>
              </button>
            ))}
          </section>

          <form className="content-card permission-editor" onSubmit={savePermissions}>
            <div className="card-heading">
              <div>
                <h3>{selectedRecord?.libelle ?? "Permissions"}</h3>
                <p>Sélectionnez les permissions de ce rôle.</p>
              </div>
              <span className="role-code">{selectedRole}</span>
            </div>
            {Object.entries(groupedPermissions).map(([module, permissions]) => (
              <fieldset className="permission-group" key={module}>
                <legend>{module}</legend>
                {permissions.map((permission) => (
                  <label className="permission-option" key={permission.permission_code}>
                    <input
                      type="checkbox"
                      checked={selectedPermissions.includes(permission.permission_code)}
                      onChange={(event) => {
                        setSelectedPermissions((current) => event.target.checked
                          ? [...current, permission.permission_code]
                          : current.filter((code) => code !== permission.permission_code));
                      }}
                    />
                    <span>
                      <strong>{permission.libelle}</strong>
                      <small>{permission.permission_code}</small>
                    </span>
                  </label>
                ))}
              </fieldset>
            ))}
            <div className="modal-actions">
              <button type="button" className="secondary-button" onClick={() => chooseRole(selectedRole)}>
                Annuler
              </button>
              <button className="primary-button" type="submit" disabled={saving || !selectedRole}>
                {saving ? "Enregistrement…" : "Enregistrer les permissions"}
              </button>
            </div>
          </form>
        </div>
      )}
      <div className="info-banner">
        <ShieldCheck size={20} />
        <span>Les permissions indispensables de l’Administrateur et de la DSI sont protégées côté serveur.</span>
      </div>
    </div>
  );
}

export function AuditPage({ sensitive }: { sensitive: boolean }) {
  type AuditEntry = {
    id_audit: number;
    horodatage: string;
    utilisateur: string;
    id_utilisateur: number | null;
    role_utilisateur: string | null;
    module: string;
    objet: string;
    action: string;
    resultat: string;
    adresse_ip?: string;
    ancienne_valeur?: string | null;
    nouvelle_valeur?: string | null;
  };

  const [entries, setEntries] = useState<AuditEntry[]>([]);
  const [search, setSearch] = useState("");
  const [userFilter, setUserFilter] = useState("");
  const [actionFilter, setActionFilter] = useState("");
  const [roleFilter, setRoleFilter] = useState("");
  const [moduleFilter, setModuleFilter] = useState("");
  const [from, setFrom] = useState("");
  const [to, setTo] = useState("");
  const [offset, setOffset] = useState(0);
  const snapshot = useRef<number | null>(null);
  const [total, setTotal] = useState(0);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [selectedEntry, setSelectedEntry] = useState<AuditEntry | null>(null);
  const [canExport, setCanExport] = useState(false);
  const pageSize = 25;

  const loadAudit = useCallback(async () => {
    setLoading(true);
    setError("");

    try {
      const response = await getAuth<{
        entries: AuditEntry[];
        pagination: { total: number; snapshot: number };
      }>(
        sensitive ? "/audit/sensitive" : "/audit",
        {
          search,
          utilisateur: userFilter,
          action: actionFilter,
          role: roleFilter,
          module: moduleFilter,
          from,
          to,
          limit: pageSize,
          offset,
          snapshot: snapshot.current ?? "",
        }
      );
      setEntries(response.data?.entries ?? []);
      setTotal(response.data?.pagination?.total ?? 0);
      if (snapshot.current === null && response.data?.pagination) {
        snapshot.current = response.data.pagination.snapshot;
      }
    } catch (err) {
      setError(err instanceof Error ? err.message : "Impossible de charger l'audit.");
    } finally {
      setLoading(false);
    }
  }, [actionFilter, from, moduleFilter, offset, pageSize, roleFilter, search, sensitive, to, userFilter]);

  function resetAuditPage() {
    setOffset(0);
    snapshot.current = null;
  }

  useEffect(() => {
    const timeout = window.setTimeout(() => void loadAudit(), 250);
    return () => window.clearTimeout(timeout);
  }, [loadAudit]);

  useEffect(() => {
    let active = true;
    getCurrentUser()
      .then(({ data }) => {
        if (active) {
          setCanExport(data?.user?.permissions?.includes("p10.audit.export") === true);
        }
      })
      .catch(() => {
        if (active) setCanExport(false);
      });
    return () => {
      active = false;
    };
  }, []);

  function exportAudit() {
    const params = new URLSearchParams();
    const filters: Record<string, string> = {
      search,
      user: userFilter,
      action: actionFilter,
      objet: "",
      role: roleFilter,
      module: moduleFilter,
      from,
      to,
    };
    Object.entries(filters).forEach(([key, value]) => {
      if (value) params.set(key, value);
    });
    window.location.assign(`/api/p10/audit/export?${params.toString()}`);
  }

  return (
    <div className="module-page">
      <div className="page-intro">
        <div>
          <h2>{sensitive ? "Accès aux données sensibles" : "Journal d’audit"}</h2>
          <p>{sensitive ? "Consultation détaillée des événements de sécurité autorisés." : "Historique des opérations sans exposer les détails sensibles."}</p>
        </div>
        {canExport && (
          <button type="button" className="primary-button" onClick={exportAudit}>
            Exporter l’extrait JSON
          </button>
        )}
      </div>

      <div className="info-banner">
        <ShieldCheck size={20} />
        <span>Les événements sont immuables. La pagination conserve un instantané afin que les nouvelles traces n’en déplacent pas le contenu.</span>
      </div>

      <section className="content-card table-card">
        <div className="table-toolbar">
          <div className="search-field">
            <Search size={18} />
            <input
              value={search}
              onChange={(event) => { resetAuditPage(); setSearch(event.target.value); }}
              placeholder="Utilisateur, objet, action, résultat..."
            />
          </div>
          <input aria-label="Filtrer par utilisateur" value={userFilter} onChange={(event) => { resetAuditPage(); setUserFilter(event.target.value); }} placeholder="Utilisateur" />
          <input aria-label="Filtrer par opération" value={actionFilter} onChange={(event) => { resetAuditPage(); setActionFilter(event.target.value); }} placeholder="Opération" />
          <select aria-label="Filtrer par rôle" value={roleFilter} onChange={(event) => { resetAuditPage(); setRoleFilter(event.target.value); }}>
            <option value="">Tous les rôles</option>
            {roles.map(([code, label]) => <option key={code} value={code}>{label}</option>)}
          </select>
          <select aria-label="Filtrer par module" value={moduleFilter} onChange={(event) => { resetAuditPage(); setModuleFilter(event.target.value); }}>
            <option value="">Tous les modules</option>
            {["AUTH", "IAM", "AUDIT", "CANDIDATURE", "WORKFLOW", "AUTRE"].map((module) => (
              <option key={module} value={module}>{module}</option>
            ))}
          </select>
          <label className="audit-date-filter">Du<input type="date" value={from} onChange={(event) => { resetAuditPage(); setFrom(event.target.value); }} /></label>
          <label className="audit-date-filter">Au<input type="date" value={to} onChange={(event) => { resetAuditPage(); setTo(event.target.value); }} /></label>
          <button className="secondary-button" onClick={() => {
            setSearch("");
            setUserFilter("");
            setActionFilter("");
            setRoleFilter("");
            setModuleFilter("");
            setFrom("");
            setTo("");
            resetAuditPage();
          }}>
            Effacer
          </button>
        </div>

        {error && <p className="warning-banner">{error}</p>}

        {loading ? (
          <div className="empty-state"><p>Chargement...</p></div>
        ) : entries.length === 0 ? (
          <div className="empty-state">
            <div className="empty-icon"><FileSearch size={30} /></div>
            <h3>Aucune trace trouvée</h3>
          </div>
        ) : (
          <div className="audit-table-wrap">
            <table className="audit-table">
              <thead>
                <tr>
                  <th>Date / heure</th>
                  <th>Utilisateur</th>
                  <th>Rôle au moment du fait</th>
                  <th>Module</th>
                  <th>Objet</th>
                  <th>Action</th>
                  <th>Résultat</th>
                  {sensitive && <th>Détail</th>}
                </tr>
              </thead>
              <tbody>
                {entries.map((entry) => (
                  <tr key={entry.id_audit}>
                    <td>{formatAuditDate(entry.horodatage)}</td>
                    <td>
                      {entry.utilisateur}
                      {entry.id_utilisateur !== null && <small>ID {entry.id_utilisateur}</small>}
                    </td>
                    <td>{entry.role_utilisateur ?? "Non renseigné (trace historique)"}</td>
                    <td><span className="audit-module">{entry.module}</span></td>
                    <td>{entry.objet}</td>
                    <td>{entry.action}</td>
                    <td>{entry.resultat}</td>
                    {sensitive && (
                      <td>
                        <button className="text-button" onClick={() => setSelectedEntry(entry)}>
                          Détails
                        </button>
                      </td>
                    )}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        {!loading && (
          <PaginationBar
            offset={offset}
            pageSize={pageSize}
            total={total}
            onPageChange={(nextOffset) => setOffset(Math.max(0, nextOffset))}
          />
        )}
      </section>
      {selectedEntry && (
        <div className="modal-backdrop" role="presentation" onMouseDown={(event) => {
          if (event.target === event.currentTarget) setSelectedEntry(null);
        }}>
          <section className="audit-detail-modal" role="dialog" aria-modal="true" aria-labelledby="audit-detail-title">
            <div className="modal-heading">
              <div>
                <h3 id="audit-detail-title">Détail de l’événement #{selectedEntry.id_audit}</h3>
                <p>{selectedEntry.objet} · {selectedEntry.action}</p>
              </div>
              <button className="icon-button" onClick={() => setSelectedEntry(null)} aria-label="Fermer">
                <X size={18} />
              </button>
            </div>
            <dl className="audit-detail-meta">
              <div><dt>Horodatage</dt><dd>{formatAuditDate(selectedEntry.horodatage)}</dd></div>
              <div><dt>Utilisateur / rôle</dt><dd>{selectedEntry.utilisateur} · {selectedEntry.role_utilisateur ?? "Historique non renseigné"}</dd></div>
              <div><dt>Adresse IP</dt><dd>{selectedEntry.adresse_ip ?? "Non disponible"}</dd></div>
              <div><dt>Résultat</dt><dd>{selectedEntry.resultat}</dd></div>
            </dl>
            <h4>Ancienne valeur</h4>
            <pre>{selectedEntry.ancienne_valeur ?? "Aucune donnée"}</pre>
            <h4>Nouvelle valeur</h4>
            <pre>{selectedEntry.nouvelle_valeur ?? "Aucune donnée"}</pre>
          </section>
        </div>
      )}
    </div>
  );
}

export function ModulePlaceholderPage() {
  const { moduleName } = useParams();

  const names: Record<string, string> = {
    candidature: "Gestion des candidatures",
    verification: "Vérification des dossiers",
    convocation: "Gestion des convocations",
    evaluation: "Évaluation et correction",
    deliberation: "Délibération",
    publication: "Publication des résultats",
    parametrage: "Paramétrage et référentiels",
    workflow: "Gestion du workflow",
    notification: "Notifications",
    interop: "Interopérabilité",
  };

  return (
    <div className="module-page">
      <section className="content-card coming-soon">
        <div className="coming-icon">
          <GraduationCap size={38} />
        </div>
        <span className="coming-label">MODULE FST-UCC</span>
        <h2>{names[moduleName ?? ""] ?? "Module"}</h2>
        <p>
          Ce module est prévu dans l'architecture de l'application.
          Son développement sera réalisé progressivement.
        </p>
      </section>
    </div>
  );
}

export function AccountActivationPage() {
  const navigate = useNavigate();
  const token = new URLSearchParams(window.location.search).get("token") ?? "";
  const [password, setPassword] = useState("");
  const [confirmation, setConfirmation] = useState("");
  const [error, setError] = useState("");
  const [loading, setLoading] = useState(false);
  const actionInProgress = useRef(false);

  async function submit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setError("");

    if (!token) {
      setError("Ce lien d’activation est incomplet ou invalide.");
      return;
    }

    if (password.length < 12) {
      setError("Le mot de passe doit contenir au moins 12 caractères.");
      return;
    }

    if (getPasswordStrength(password).score < 4) {
      setError(
        "Le mot de passe est trop faible. Mélangez au moins trois types de caractères."
      );
      return;
    }

    if (password !== confirmation) {
      setError("Les deux mots de passe ne correspondent pas.");
      return;
    }

    if (actionInProgress.current) return;
    actionInProgress.current = true;
    setLoading(true);
    try {
      const csrfToken = await getCsrfToken();
      await postAuth("/account/activation/complete", csrfToken, {
        token,
        password,
        password_confirmation: confirmation,
      }, { notify: false });
      notifications.success("Votre compte est activé.");
      navigate("/connexion", { replace: true });
    } catch (err) {
      setError(
        err instanceof Error
          ? err.message
          : "Impossible d’activer le compte."
      );
    } finally {
      actionInProgress.current = false;
      setLoading(false);
    }
  }

  return (
    <main className="public-entry registration-entry">
      <header className="public-header">
        <button type="button" className="public-brand" onClick={() => navigate("/")}>
          <span className="brand-logo"><GraduationCap size={27} /></span>
          <span><strong>FST-UCC</strong><small>Activation du compte</small></span>
        </button>
      </header>

      <section className="registration-card activation-card">
        <div className="registration-heading">
          <span className="public-tag">DERNIÈRE ÉTAPE</span>
          <h1>Activer votre compte</h1>
          <p>
            Définissez votre mot de passe personnel. Après la connexion,
            les rôles du personnel devront ensuite configurer ou saisir leur
            double authentification.
          </p>
        </div>

        <form className="activation-form" onSubmit={submit}>
          <label>
            Nouveau mot de passe
            <input
              type="password"
              autoComplete="new-password"
              value={password}
              onChange={(event) => setPassword(event.target.value)}
              disabled={loading}
              minLength={12}
              required
            />
          </label>
          <PasswordStrength password={password} />
          <label>
            Confirmation du mot de passe
            <input
              type="password"
              autoComplete="new-password"
              value={confirmation}
              onChange={(event) => setConfirmation(event.target.value)}
              disabled={loading}
              minLength={12}
              required
            />
          </label>

          <div className="password-rule">
            <LockKeyhole size={17} />
            Utilisez au moins 12 caractères.
          </div>

          {error && <p className="warning-banner">{error}</p>}
          <div className="registration-actions">
            <button type="submit" className="primary-button" disabled={loading}>
              {loading ? "Activation..." : "Activer mon compte"}
            </button>
          </div>
        </form>
      </section>
    </main>
  );
}

export function ForgotPasswordPage() {
  const navigate = useNavigate();
  const [email, setEmail] = useState("");
  const [error, setError] = useState("");
  const [success, setSuccess] = useState("");
  const [loading, setLoading] = useState(false);
  const actionInProgress = useRef(false);

  async function submit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (actionInProgress.current) return;
    actionInProgress.current = true;
    setLoading(true);
    setError("");
    setSuccess("");

    try {
      const csrfToken = await getCsrfToken();
      await postAuth("/account/password/forgot", csrfToken, { email }, { notify: false });
      setSuccess(
        "Si un compte actif correspond à cette adresse, un lien de réinitialisation a été envoyé."
      );
    } catch (err) {
      setError(err instanceof Error ? err.message : "Impossible d’envoyer la demande.");
    } finally {
      actionInProgress.current = false;
      setLoading(false);
    }
  }

  return (
    <main className="public-entry registration-entry">
      <header className="public-header">
        <button type="button" className="public-brand" onClick={() => navigate("/")}>
          <span className="brand-logo"><GraduationCap size={27} /></span>
          <span><strong>FST-UCC</strong><small>Mot de passe oublié</small></span>
        </button>
      </header>

      <section className="registration-card activation-card">
        <div className="registration-heading">
          <span className="public-tag">RÉINITIALISATION</span>
          <h1>Mot de passe oublié</h1>
          <p>Saisissez votre adresse e-mail pour recevoir un lien sécurisé.</p>
        </div>
        <form className="activation-form" onSubmit={submit}>
          <label>
            Adresse e-mail
            <input type="email" value={email} onChange={(event) => setEmail(event.target.value)} disabled={loading} required />
          </label>
          {error && <p className="warning-banner">{error}</p>}
          {success && <p className="success-banner">{success}</p>}
          <div className="registration-actions">
            <button type="button" className="secondary-button" onClick={() => navigate("/connexion")}>Retour</button>
            <button type="submit" className="primary-button" disabled={loading}>{loading ? "Envoi..." : "Envoyer le lien"}</button>
          </div>
        </form>
      </section>
    </main>
  );
}

export function ResetPasswordPage() {
  const navigate = useNavigate();
  const token = new URLSearchParams(window.location.search).get("token") ?? "";
  const [password, setPassword] = useState("");
  const [confirmation, setConfirmation] = useState("");
  const [error, setError] = useState("");
  const [loading, setLoading] = useState(false);
  const actionInProgress = useRef(false);

  async function submit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setError("");

    if (!token) {
      setError("Ce lien de réinitialisation est incomplet ou invalide.");
      return;
    }

    if (password.length < 12) {
      setError("Le mot de passe doit contenir au moins 12 caractères.");
      return;
    }
    if (getPasswordStrength(password).score < 4) {
      setError(
        "Le mot de passe est trop faible. Mélangez au moins trois types de caractères."
      );
      return;
    }
    if (password !== confirmation) {
      setError("Les deux mots de passe ne correspondent pas.");
      return;
    }

    if (actionInProgress.current) return;
    actionInProgress.current = true;
    setLoading(true);
    try {
      const csrfToken = await getCsrfToken();
      await postAuth("/account/password/reset", csrfToken, {
        token,
        password,
        password_confirmation: confirmation,
      }, { notify: false });
      notifications.success("Votre mot de passe a été réinitialisé.");
      navigate("/connexion", { replace: true });
    } catch (err) {
      setError(err instanceof Error ? err.message : "Impossible de réinitialiser le mot de passe.");
    } finally {
      actionInProgress.current = false;
      setLoading(false);
    }
  }

  return (
    <main className="public-entry registration-entry">
      <header className="public-header">
        <button type="button" className="public-brand" onClick={() => navigate("/")}>
          <span className="brand-logo"><GraduationCap size={27} /></span>
          <span><strong>FST-UCC</strong><small>Réinitialisation</small></span>
        </button>
      </header>

      <section className="registration-card activation-card">
        <div className="registration-heading">
          <span className="public-tag">NOUVEAU MOT DE PASSE</span>
          <h1>Choisissez votre nouveau mot de passe</h1>
        </div>
        <form className="activation-form" onSubmit={submit}>
          <label>Nouveau mot de passe<input type="password" minLength={12} value={password} onChange={(event) => setPassword(event.target.value)} disabled={loading} required /></label>
          <PasswordStrength password={password} />
          <label>Confirmation<input type="password" minLength={12} value={confirmation} onChange={(event) => setConfirmation(event.target.value)} disabled={loading} required /></label>
          {error && <p className="warning-banner">{error}</p>}
          <div className="registration-actions">
            <button type="submit" className="primary-button" disabled={loading}>{loading ? "Validation..." : "Réinitialiser"}</button>
          </div>
        </form>
      </section>
    </main>
  );
}

export function TwoFactorRecoveryPage() {
  const navigate = useNavigate();
  const token = new URLSearchParams(window.location.search).get("token") ?? "";
  const [status, setStatus] = useState<"loading" | "ready" | "confirmed" | "error">(
    token ? "loading" : "error"
  );
  const [error, setError] = useState(
    token ? "" : "Ce lien de récupération est incomplet ou invalide."
  );
  const [identity, setIdentity] = useState("");
  const actionInProgress = useRef(false);

  useEffect(() => {
    let active = true;
    if (!token) {
      return;
    }

    const timeout = window.setTimeout(async () => {
      try {
        const csrfToken = await getCsrfToken();
        const response = await postAuth<{ identifiant: string }>(
          "/account/2fa/recovery/validate",
          csrfToken,
          { token },
          { notify: false }
        );
        if (active) {
          setIdentity(response.data?.identifiant ?? "");
          setStatus("ready");
        }
      } catch (cause) {
        if (active) {
          setStatus("error");
          setError(cause instanceof Error
            ? cause.message
            : "Impossible de vérifier ce lien de récupération.");
        }
      }
    }, 150);

    return () => {
      active = false;
      window.clearTimeout(timeout);
    };
  }, [token]);

  async function confirmRecovery() {
    if (actionInProgress.current) return;
    actionInProgress.current = true;
    setStatus("loading");
    setError("");
    try {
      const csrfToken = await getCsrfToken();
      await postAuth(
        "/account/2fa/recovery/confirm",
        csrfToken,
        { token },
        { notify: false }
      );
      setStatus("confirmed");
    } catch (cause) {
      setStatus("error");
      setError(cause instanceof Error
        ? cause.message
        : "Impossible de confirmer la récupération.");
    } finally {
      actionInProgress.current = false;
    }
  }

  return (
    <main className="public-entry registration-entry auth-page">
      <header className="public-header">
        <button type="button" className="public-brand" onClick={() => navigate("/")}>
          <span className="brand-logo"><ShieldCheck size={27} /></span>
          <span><strong>FST-UCC</strong><small>Récupération 2FA</small></span>
        </button>
      </header>

      <section className="registration-card activation-card">
        <div className="registration-heading">
          <span className="public-tag">VÉRIFICATION DE SÉCURITÉ</span>
          <h1>Récupérer votre double authentification</h1>
          <p>
            Cette procédure invalide l’ancien dispositif et les anciens codes.
          </p>
        </div>
        <div className="activation-form">
          {status === "loading" && (
            <p className="info-banner">Vérification sécurisée du lien...</p>
          )}
          {status === "ready" && (
            <>
              <p className="info-banner">
                <ShieldCheck size={20} />
                <span>
                  Compte vérifié : {identity || "identifiant non affiché"}.
                  Confirmez pour invalider les anciens dispositifs et codes.
                </span>
              </p>
              <button
                type="button"
                className="primary-button"
                onClick={() => void confirmRecovery()}
              >
                Confirmer la récupération
              </button>
            </>
          )}
          {status === "confirmed" && (
            <>
              <p className="success-banner">
                La récupération est confirmée. Connectez-vous pour configurer
                obligatoirement un nouveau dispositif 2FA.
              </p>
              <button
                type="button"
                className="primary-button"
                onClick={() => navigate("/connexion", { replace: true })}
              >
                Continuer vers la connexion
              </button>
            </>
          )}
          {status === "error" && (
            <p className="warning-banner" role="alert">{error}</p>
          )}
        </div>
      </section>
    </main>
  );
}

export function LandingPage() {
  const navigate = useNavigate();

  return (
    <main className="public-entry public-home">
      <header className="public-header public-home-header">
        <button type="button" className="public-brand" onClick={() => navigate("/")}>
          <span className="brand-logo"><GraduationCap size={25} /></span>
          <span>
            <strong>FST-UCC</strong>
            <small>Université Catholique du Congo</small>
          </span>
        </button>
        <nav className="home-navigation" aria-label="Navigation principale">
          <a href="#etapes">Le parcours</a>
          <a href="#preparer">Préparer son accès</a>
          <button type="button" className="secondary-button" onClick={() => navigate("/connexion")}>
            Se connecter
          </button>
          <button type="button" className="primary-button" onClick={() => navigate("/inscription")}>
            Créer un compte
          </button>
        </nav>
      </header>

      <section className="home-hero">
        <div className="home-hero-copy">
          <span className="home-eyebrow">
            <span className="home-eyebrow-mark" />
            PORTAIL D’ADMISSION · FACULTÉ DES SCIENCES ET TECHNIQUES
          </span>
          <h1>
            Donnez une direction
            <span>à votre avenir scientifique.</span>
          </h1>
          <p>
            Retrouvez les accès officiels de la FST-UCC pour créer votre espace
            candidat et préparer vos démarches d’admission.
          </p>
          <div className="home-hero-actions">
            <button type="button" className="primary-button" onClick={() => navigate("/inscription")}>
              Créer mon compte <ArrowUpRight size={17} />
            </button>
            <button type="button" className="home-text-action" onClick={() => navigate("/connexion")}>
              J’ai déjà un compte <ChevronRight size={16} />
            </button>
          </div>
          <div className="home-trust-row">
            <span><ShieldCheck size={17} /> Accès sécurisé</span>
            <span><LockKeyhole size={16} /> Vérification de l’adresse e-mail</span>
          </div>
        </div>

        <div className="home-hero-art" aria-hidden="true">
          <div className="home-art-glow" />
          <div className="home-art-orbit home-art-orbit-outer" />
          <div className="home-art-orbit home-art-orbit-inner" />
          <div className="home-art-seal">
            <GraduationCap size={55} strokeWidth={1.2} />
            <span>UCC</span>
          </div>
          <div className="home-art-monogram">FST</div>
          <div className="home-art-caption">
            <span>UNIVERSITÉ CATHOLIQUE DU CONGO</span>
            <strong>Sciences & Techniques</strong>
          </div>
          <div className="home-art-card home-art-card-top">
            <span className="home-art-card-icon"><FileSearch size={17} /></span>
            <span><small>VOTRE ESPACE</small><strong>Candidat</strong></span>
          </div>
          <div className="home-art-card home-art-card-bottom">
            <span className="home-art-card-icon"><CheckCircle2 size={17} /></span>
            <span><small>PREMIÈRE ÉTAPE</small><strong>Créer un compte</strong></span>
          </div>
        </div>
      </section>

      <section className="home-steps-section" id="etapes">
        <div className="home-section-heading">
          <span className="home-section-kicker">COMMENCER SIMPLEMENT</span>
          <h2>Un accès clair, étape par étape.</h2>
          <p>Préparez vos informations avant de créer votre espace candidat.</p>
        </div>
        <div className="home-steps-grid">
          <article className="home-step-card">
            <span className="home-step-number">01</span>
            <div className="home-step-icon"><Users size={20} /></div>
            <h3>Renseignez votre compte</h3>
            <p>Choisissez un identifiant et une adresse e-mail à laquelle vous avez accès.</p>
          </article>
          <article className="home-step-card">
            <span className="home-step-number">02</span>
            <div className="home-step-icon"><ShieldCheck size={20} /></div>
            <h3>Vérifiez votre adresse</h3>
            <p>Un code à usage unique confirme que l’adresse e-mail vous appartient.</p>
          </article>
          <article className="home-step-card">
            <span className="home-step-number">03</span>
            <div className="home-step-icon"><BookOpen size={20} /></div>
            <h3>Complétez votre profil</h3>
            <p>Préparez vos informations personnelles et les renseignements liés au Bac.</p>
          </article>
        </div>
      </section>

      <section className="home-preparation" id="preparer">
        <div>
          <span className="home-section-kicker">AVANT DE COMMENCER</span>
          <h2>Gardez votre boîte e-mail à portée de main.</h2>
          <p>
            Le code de vérification est nécessaire à la création du compte.
            Votre mot de passe doit comporter au moins 12 caractères avec une
            majuscule, une minuscule, un chiffre et un symbole.
          </p>
        </div>
        <button type="button" className="primary-button" onClick={() => navigate("/inscription")}>
          Accéder à l’inscription <ArrowUpRight size={17} />
        </button>
      </section>

      <footer className="home-footer">
        <span><GraduationCap size={18} /> FST-UCC · Université Catholique du Congo</span>
        <button type="button" onClick={() => navigate("/connexion")}>Accès à mon compte</button>
      </footer>
    </main>
  );
}

export function CandidateSpacePage() {
  const navigate = useNavigate();

  async function logout() {
    try {
      const csrfToken = await getCsrfToken();
      await postAuth("/auth/logout", csrfToken, {});
    } finally {
      window.history.replaceState(null, "", "/connexion");
      navigate("/connexion", { replace: true });
      window.location.replace("/connexion");
    }
  }

  return (
    <main className="candidate-space">
      <header className="public-header">
        <button type="button" className="public-brand" onClick={() => navigate("/")}>
          <span className="brand-logo"><GraduationCap size={27} /></span>
          <span><strong>FST-UCC</strong><small>Espace candidat</small></span>
        </button>
        <button type="button" className="secondary-button" onClick={() => void logout()}>
          Se déconnecter
        </button>
      </header>
      <section className="candidate-space-card">
        <span className="public-tag">ESPACE CANDIDAT</span>
        <h1>Votre dossier d’admission</h1>
        <p>Les fonctionnalités de création, dépôt et suivi des candidatures seront disponibles dans cette espace.</p>
      </section>
    </main>
  );
}

function UniversityVisual({
  variant,
}: {
  variant: "login" | "registration";
}) {
  const isRegistration = variant === "registration";

  return (
    <aside className={`auth-visual auth-visual-${variant}`}>
      <div className="visual-orbit visual-orbit-one" />
      <div className="visual-orbit visual-orbit-two" />
      <div className="visual-campus-seal">
        <GraduationCap size={42} strokeWidth={1.4} />
      </div>
      <div className="visual-floating-card visual-book-card">
        <BookOpen size={22} />
        <span>Études & excellence</span>
      </div>
      <div className="visual-floating-card visual-document-card">
        <FileSearch size={20} />
        <span>{isRegistration ? "Votre dossier candidat" : "Accès sécurisé"}</span>
      </div>
      <div className="auth-visual-copy">
        <span>FACULTÉ DES SCIENCES ET TECHNIQUES</span>
        <h2>{isRegistration ? "Préparez votre admission" : "Votre avenir commence ici"}</h2>
        <p>
          {isRegistration
            ? "Créez votre espace candidat pour préparer votre parcours à la FST-UCC."
            : "Rejoignez la Faculté des Sciences et Techniques de l’Université Catholique du Congo."}
        </p>
        <div className="auth-visual-points">
          <span><CheckCircle2 size={15} /> Excellence académique</span>
          <span><CheckCircle2 size={15} /> Parcours d’admission accompagné</span>
        </div>
      </div>
    </aside>
  );
}

export function CandidateRegistrationPage() {
  const navigate = useNavigate();
  const [form, setForm] = useState({
    identifiant_connexion: "",
    email: "",
    password: "",
    password_confirmation: "",
    nom: "",
    prenom: "",
    telephone: "",
    date_naissance: "",
    lieu_naissance: "",
    serie_bac: "",
    serie_bac_equivalente: "",
    sexe: "",
    statut_scolaire: "TITULAIRE_BAC",
  });
  const [error, setError] = useState("");
  const [success, setSuccess] = useState("");
  const [loading, setLoading] = useState(false);
  const [birthPlaceSuggestions, setBirthPlaceSuggestions] = useState<string[]>([]);
  const [birthPlaceSearch, setBirthPlaceSearch] = useState("");
  const [birthPlaceError, setBirthPlaceError] = useState("");
  const [showPassword, setShowPassword] = useState(false);
  const [showConfirmation, setShowConfirmation] = useState(false);
  const [registrationStep, setRegistrationStep] = useState(1);
  const [challengeId, setChallengeId] = useState("");
  const [verificationCode, setVerificationCode] = useState("");
  const [emailVerified, setEmailVerified] = useState(false);
  const [codeCooldownSeconds, setCodeCooldownSeconds] = useState(0);
  const actionInProgress = useRef(false);
  const showBirthPlaceSuggestions = form.lieu_naissance.trim().length >= 2
    && birthPlaceSearch === form.lieu_naissance.trim();

  useEffect(() => {
    let active = true;
    void getCsrfToken().catch((cause) => {
      if (active) {
        setError(cause instanceof Error
          ? cause.message
          : "Impossible de préparer la session sécurisée.");
      }
    });
    return () => {
      active = false;
    };
  }, []);

  useEffect(() => {
    const search = form.lieu_naissance.trim();
    if (search.length < 2) return;

    let active = true;
    const timeout = window.setTimeout(async () => {
      try {
        const response = await getAuth<{ suggestions: string[] }>(
          "/account/birthplaces",
          { search }
        );
        if (active) {
          setBirthPlaceSuggestions(response.data?.suggestions ?? []);
          setBirthPlaceSearch(search);
          setBirthPlaceError("");
        }
      } catch (cause) {
        if (active) {
          setBirthPlaceSearch(search);
          setBirthPlaceError(cause instanceof Error
            ? cause.message
            : "Les suggestions de localité sont temporairement indisponibles.");
        }
      }
    }, 250);

    return () => {
      active = false;
      window.clearTimeout(timeout);
    };
  }, [form.lieu_naissance]);

  useEffect(() => {
    if (codeCooldownSeconds <= 0) return;
    const timer = window.setInterval(() => {
      setCodeCooldownSeconds((seconds) => Math.max(0, seconds - 1));
    }, 1000);
    return () => window.clearInterval(timer);
  }, [codeCooldownSeconds > 0]);

  async function requestEmailCode() {
    if (actionInProgress.current) return;
    if (codeCooldownSeconds > 0) {
      notifications.info(`Veuillez patienter ${codeCooldownSeconds} seconde(s) avant un nouvel envoi.`);
      return;
    }
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(form.email.trim())) {
      notifications.warning("Adresse e-mail invalide.");
      setError("Saisissez une adresse e-mail au format valide.");
      return;
    }
    actionInProgress.current = true;
    setError("");
    setSuccess("");
    setLoading(true);
    try {
      const csrfToken = await getCsrfToken();
      const response = await postAuth<{ challenge_id: string }>(
        "/account/register-candidate/email-code",
        csrfToken,
        { email: form.email },
        { notify: false }
      );
      if (!response.data?.challenge_id) {
        throw new Error("La demande de vérification est incomplète.");
      }
      setChallengeId(response.data.challenge_id);
      setEmailVerified(false);
      setCodeCooldownSeconds(60);
      setSuccess("Un code de vérification a été envoyé à cette adresse.");
      notifications.success("Un code de vérification a été envoyé à cette adresse.");
    } catch (cause) {
      const message = cause instanceof Error
        ? cause.message
        : "Impossible d’envoyer le code de vérification.";
      setError(message);
      if (/domaine|mx|messagerie/i.test(message)) {
        notifications.warning(message);
      } else {
        notifications.error(message);
      }
    } finally {
      actionInProgress.current = false;
      setLoading(false);
    }
  }

  async function verifyEmailCode() {
    if (actionInProgress.current) return;
    actionInProgress.current = true;
    setError("");
    setSuccess("");
    setLoading(true);
    try {
      const csrfToken = await getCsrfToken();
      await postAuth(
        "/account/register-candidate/email-verify",
        csrfToken,
        { challenge_id: challengeId, code: verificationCode },
        { notify: false }
      );
      setEmailVerified(true);
      setSuccess("Adresse e-mail vérifiée.");
      notifications.success("Adresse e-mail vérifiée.");
    } catch (cause) {
      const message = cause instanceof Error
        ? cause.message
        : "Le code de vérification est invalide.";
      setError(message);
      notifications.error(message);
    } finally {
      actionInProgress.current = false;
      setLoading(false);
    }
  }

  async function handleSubmit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setError("");
    setSuccess("");

    if (registrationStep === 1) {
      if (!emailVerified || !challengeId) {
        setError("Vérifiez votre adresse e-mail avant de continuer.");
        return;
      }
      setRegistrationStep(2);
      return;
    }
    if (registrationStep === 2) {
      if (getPasswordStrength(form.password).score < 5) {
        setError("Le mot de passe doit contenir au moins 12 caractères, une majuscule, une minuscule, un chiffre et un symbole.");
        return;
      }
      if (form.password !== form.password_confirmation) {
        setError("Les deux mots de passe ne correspondent pas.");
        return;
      }
      setRegistrationStep(3);
      return;
    }

    const birthDateError = validateCandidateBirthDate(
      form.date_naissance,
      localToday()
    );
    if (birthDateError === "date-range") {
      setError("La date de naissance doit être comprise entre le 1er janvier 1950 et aujourd’hui.");
      return;
    }
    if (birthDateError === "minimum-age") {
      setError("Vous devez avoir au moins 16 ans pour créer un compte.");
      return;
    }

    if (actionInProgress.current) return;
    actionInProgress.current = true;
    setLoading(true);
    try {
      const csrfToken = await getCsrfToken();
      const response = await postAuth(
        "/account/register-candidate",
        csrfToken,
        { ...form, email_verification_token: challengeId },
        { notify: false }
      );
      notifications.success(response.message);
      navigate("/connexion", { replace: true });
    } catch (cause) {
      setError(cause instanceof Error
        ? cause.message
        : "Impossible de créer le compte.");
    } finally {
      actionInProgress.current = false;
      setLoading(false);
    }
  }

  return (
    <main className="public-entry registration-entry registration-fullscreen auth-page auth-scene registration-scene">
      <div className="auth-background auth-background-registration" aria-hidden="true">
        <UniversityVisual variant="registration" />
      </div>
      <header className="public-header">
        <button type="button" className="public-brand" onClick={() => navigate("/")}>
          <span className="brand-logo"><GraduationCap size={27} /></span>
          <span><strong>FST-UCC</strong><small>Admissions</small></span>
        </button>
        <button type="button" className="secondary-button" onClick={() => navigate("/connexion")}>
          Se connecter
        </button>
      </header>

      <div className="auth-layout registration-layout">
      <section className="registration-card auth-card">
        <div className="registration-heading">
          <span className="public-tag">CRÉATION DU COMPTE CANDIDAT</span>
          <h1>Créer votre compte candidat</h1>
          <p>Un compte par candidat, avec vérification de l’adresse e-mail et du profil existant.</p>
        </div>

        <ol className="registration-progress" aria-label="Étapes d’inscription">
          {["Compte et e-mail", "Sécurité du compte", "Profil candidat"].map((label, index) => (
            <li
              key={label}
              className={registrationStep === index + 1 ? "active" : registrationStep > index + 1 ? "complete" : ""}
            >
              <button
                type="button"
                aria-current={registrationStep === index + 1 ? "step" : undefined}
                aria-label={`Étape 0${index + 1} : ${label}`}
                disabled={index + 1 >= registrationStep || loading}
                onClick={() => setRegistrationStep(index + 1)}
              >
                <span>{registrationStep > index + 1 ? <CheckCircle2 size={16} /> : `0${index + 1}`}</span>
                <strong>{label}</strong>
              </button>
            </li>
          ))}
        </ol>

        <form className="registration-form registration-step-form" onSubmit={handleSubmit}>
          <h3 className="registration-section-title">
            0{registrationStep}
            <span>
              {registrationStep === 1
                ? "Informations du compte et vérification"
                : registrationStep === 2
                  ? "Sécurité du compte"
                  : "Informations personnelles"}
            </span>
          </h3>

          {registrationStep === 1 && (
            <>
              <label>Identifiant de connexion
                <input
                  value={form.identifiant_connexion}
                  onChange={(event) => setForm({ ...form, identifiant_connexion: event.target.value })}
                  disabled={loading}
                  autoComplete="username"
                  required
                />
              </label>
              <label>Adresse e-mail
                <input
                  type="email"
                  value={form.email}
                  onChange={(event) => {
                    setForm({ ...form, email: event.target.value });
                    setEmailVerified(false);
                    setChallengeId("");
                    setVerificationCode("");
                    setCodeCooldownSeconds(0);
                  }}
                  disabled={loading}
                  autoComplete="email"
                  required
                />
              </label>
              <div className="registration-verification">
                {!emailVerified ? (
                  <>
                    <button
                      type="button"
                      className="secondary-button"
                      onClick={() => void requestEmailCode()}
                      disabled={loading || codeCooldownSeconds > 0 || !form.email}
                    >
                      {loading
                        ? "Envoi…"
                        : codeCooldownSeconds > 0
                          ? `Patientez ${codeCooldownSeconds}s`
                          : challengeId
                            ? "Renvoyer le code"
                            : "Envoyer un code"}
                    </button>
                    {challengeId && (
                      <div className="registration-code-entry">
                        <label htmlFor="registration-email-code">Code reçu par e-mail</label>
                        <input
                          id="registration-email-code"
                          inputMode="numeric"
                          autoComplete="one-time-code"
                          maxLength={6}
                          pattern="[0-9]{6}"
                          value={verificationCode}
                          disabled={loading}
                          onChange={(event) => setVerificationCode(event.target.value.replace(/\D/g, "").slice(0, 6))}
                        />
                        <button
                          type="button"
                          className="secondary-button"
                          onClick={() => void verifyEmailCode()}
                          disabled={loading || verificationCode.length !== 6}
                        >
                          Vérifier le code
                        </button>
                      </div>
                    )}
                  </>
                ) : (
                  <p className="registration-email-verified"><CheckCircle2 size={17} /> Adresse e-mail vérifiée</p>
                )}
              </div>
            </>
          )}

          {registrationStep === 2 && (
            <>
              <label>Mot de passe
                <span className="password-input-wrap">
                  <input
                    type={showPassword ? "text" : "password"}
                    autoComplete="new-password"
                    value={form.password}
                    onChange={(event) => setForm({ ...form, password: event.target.value })}
                    disabled={loading}
                    required
                  />
                  <button type="button" aria-label={showPassword ? "Masquer le mot de passe" : "Afficher le mot de passe"} onClick={() => setShowPassword((visible) => !visible)}>
                    {showPassword ? <EyeOff size={17} /> : <Eye size={17} />}
                  </button>
                </span>
              </label>
              <div className="registration-password-strength"><PasswordStrength password={form.password} /></div>
              <p className="registration-security-note">12 caractères minimum, majuscule, minuscule, chiffre et symbole.</p>
              <label>Confirmation du mot de passe
                <span className="password-input-wrap">
                  <input
                    type={showConfirmation ? "text" : "password"}
                    autoComplete="new-password"
                    value={form.password_confirmation}
                    onChange={(event) => setForm({ ...form, password_confirmation: event.target.value })}
                    disabled={loading}
                    required
                  />
                  <button type="button" aria-label={showConfirmation ? "Masquer la confirmation" : "Afficher la confirmation"} onClick={() => setShowConfirmation((visible) => !visible)}>
                    {showConfirmation ? <EyeOff size={17} /> : <Eye size={17} />}
                  </button>
                </span>
              </label>
            </>
          )}

          {registrationStep === 3 && (
            <>
              <label>Nom
                <input value={form.nom} onChange={(event) => setForm({ ...form, nom: event.target.value })} disabled={loading} autoComplete="family-name" required />
              </label>
              <label>Prénom
                <input value={form.prenom} onChange={(event) => setForm({ ...form, prenom: event.target.value })} disabled={loading} autoComplete="given-name" required />
              </label>
              <label>Téléphone
                <input value={form.telephone} onChange={(event) => setForm({ ...form, telephone: event.target.value })} disabled={loading} autoComplete="tel" />
              </label>
              <label>Sexe
                <select value={form.sexe} onChange={(event) => setForm({ ...form, sexe: event.target.value })} disabled={loading} required>
                  <option value="">Sélectionnez</option>
                  <option value="FEMININ">Féminin</option>
                  <option value="MASCULIN">Masculin</option>
                </select>
              </label>
              <label>Date de naissance
                <input
                  type="date"
                  min="1950-01-01"
                  max={localToday()}
                  value={form.date_naissance}
                  onChange={(event) => {
                    setForm({ ...form, date_naissance: event.target.value });
                    setError("");
                  }}
                  disabled={loading}
                  required
                />
                {form.date_naissance && (() => {
                  const birthDateError = validateCandidateBirthDate(
                    form.date_naissance,
                    localToday()
                  );
                  if (birthDateError === "date-range") {
                    return <small className="field-error" role="status">La date doit être comprise entre le 1er janvier 1950 et aujourd’hui.</small>;
                  }
                  if (birthDateError === "minimum-age") {
                    return <small className="field-error" role="status">Vous devez avoir au moins 16 ans pour créer un compte.</small>;
                  }
                  return null;
                })()}
              </label>
              <label>Lieu de naissance
                <input
                  list="candidate-birthplaces"
                  value={form.lieu_naissance}
                  onChange={(event) => setForm({ ...form, lieu_naissance: event.target.value })}
                  disabled={loading}
                  placeholder="Saisissez au moins 2 caractères"
                  autoComplete="address-level2"
                  required
                />
                <datalist id="candidate-birthplaces">
                  {showBirthPlaceSuggestions && birthPlaceSuggestions.map((place) => (
                    <option key={place} value={place} />
                  ))}
                </datalist>
                {showBirthPlaceSuggestions && birthPlaceError && <small className="field-error" role="status">{birthPlaceError}</small>}
              </label>
              <label>Série du Bac
                <select
                  value={form.serie_bac}
                  onChange={(event) => setForm({
                    ...form,
                    serie_bac: event.target.value,
                    serie_bac_equivalente: "",
                  })}
                  disabled={loading}
                  required
                >
                  <option value="">Sélectionnez une série</option>
                  {BAC_SERIES.map(([value, label]) => (
                    <option key={value} value={value}>{label}</option>
                  ))}
                </select>
              </label>
              {form.serie_bac === "EQUIVALENTE" && (
                <label>Intitulé de la série équivalente
                  <input
                    value={form.serie_bac_equivalente}
                    onChange={(event) => setForm({ ...form, serie_bac_equivalente: event.target.value })}
                    disabled={loading}
                    maxLength={50}
                    required
                  />
                </label>
              )}
              <label>Statut scolaire
                <select value={form.statut_scolaire} onChange={(event) => setForm({ ...form, statut_scolaire: event.target.value })} disabled={loading}>
                  <option value="TITULAIRE_BAC">Titulaire du Bac</option>
                  <option value="ELEVE_TERMINALE">Élève de Terminale</option>
                </select>
              </label>
            </>
          )}

          {error && <p className="warning-banner" role="alert">{error}</p>}
          {success && <p className="success-banner" role="status">{success}</p>}

          <div className="registration-actions">
            {registrationStep === 1 ? (
              <button type="button" className="secondary-button" onClick={() => navigate("/")}>Retour à l’accueil</button>
            ) : (
              <button type="button" className="secondary-button" onClick={() => setRegistrationStep((step) => step - 1)}>Précédent</button>
            )}
            <button type="submit" className="primary-button" disabled={loading || (registrationStep === 1 && !emailVerified)}>
              {registrationStep < 3 ? "Continuer" : loading ? "Création en cours…" : "Créer mon compte"}
            </button>
          </div>
          <p className="registration-login-link">Vous avez déjà un compte ? <button type="button" onClick={() => navigate("/connexion")}>Se connecter</button></p>
        </form>
      </section>
      </div>
    </main>
  );
}

type LoginStep =
  | "LOGIN"
  | "TWO_FACTOR_SETUP"
  | "TWO_FACTOR_VERIFICATION"
  | "RECOVERY_CODES";

function workspacePath(user: AuthUser): string {
  if (user.permissions?.includes("iam.dashboard.admin")) return "/admin";
  if (user.permissions?.includes("iam.dashboard.security")) return "/dsi";
  if (user.role === "CANDIDAT") return "/espace-candidat";
  if (user.role === "AGENT_CENTRE") return "/espace-agent-centre";
  if (user.role === "SECRETAIRE_ACADEMIQUE") return "/espace-secretariat";
  if (user.role === "AGENT_ADMINISTRATIF") return "/espace-agent-administratif";
  if (user.role === "CORRECTEUR") return "/espace-correcteur";
  if (user.role === "MEMBRE_COMMISSION") return "/modules/deliberation";
  if (user.role === "RESPONSABLE_FACULTE") return "/modules/publication";
  return "/tableau-de-bord";
}

export function LoginPage() {
  const navigate = useNavigate();

  const [step, setStep] = useState<LoginStep>("LOGIN");

  const [identifier, setIdentifier] = useState("");
  const [password, setPassword] = useState("");
  const [showPassword, setShowPassword] = useState(false);
  const [code, setCode] = useState("");

  const [setup, setSetup] = useState<TwoFactorSetup | null>(null);
  const [recoveryCodes, setRecoveryCodes] = useState<string[]>([]);

  const [error, setError] = useState("");
  const [successMessage, setSuccessMessage] = useState("");
  const [loading, setLoading] = useState(false);
  const [twoFactorSeconds, setTwoFactorSeconds] = useState(30);
  const [recoveryRequestVisible, setRecoveryRequestVisible] = useState(false);
  const [recoveryIdentity, setRecoveryIdentity] = useState("");
  const actionInProgress = useRef(false);

  useEffect(() => {
    let active = true;
    void getCsrfToken().catch((cause) => {
      if (active) {
        setError(cause instanceof Error
          ? cause.message
          : "Impossible de préparer la session sécurisée.");
      }
    });
    return () => {
      active = false;
    };
  }, []);

  async function handleRecoveryRequest(
    event: React.FormEvent<HTMLFormElement>
  ) {
    event.preventDefault();
    if (actionInProgress.current) return;
    actionInProgress.current = true;
    setLoading(true);
    setError("");
    setSuccessMessage("");
    try {
      const csrfToken = await getCsrfToken();
      await postAuth("/account/2fa/recovery/request", csrfToken, {
        identifiant_ou_email: recoveryIdentity.trim(),
      }, { notify: false });
      setSuccessMessage(
        "Si le compte est éligible, un lien de récupération a été envoyé."
      );
      setRecoveryRequestVisible(false);
    } catch (cause) {
      setError(cause instanceof Error
        ? cause.message
        : "Impossible d’envoyer la demande de récupération.");
    } finally {
      actionInProgress.current = false;
      setLoading(false);
    }
  }

  useEffect(() => {
    if (step !== "TWO_FACTOR_VERIFICATION") {
      return;
    }

    const interval = window.setInterval(() => {
      setTwoFactorSeconds((seconds) => (
        seconds > 0 ? seconds - 1 : 30
      ));
    }, 1000);

    return () => window.clearInterval(interval);
  }, [step]);

  async function handleLogin(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (actionInProgress.current) return;

    setError("");
    setSuccessMessage("");

    if (!identifier.trim() || !password) {
      setError("Veuillez renseigner votre identifiant et votre mot de passe.");
      return;
    }

    actionInProgress.current = true;
    setLoading(true);

    try {
      const csrfToken = await getCsrfToken();

      const response = await postAuth<LoginResult>(
        "/auth/login",
        csrfToken,
        {
          identifiant_connexion: identifier.trim(),
          password,
        },
        { notify: false }
      );

      const nextStep = response.data?.next_step;

      if (nextStep === "TWO_FACTOR_SETUP") {
        setStep("TWO_FACTOR_SETUP");
        setSuccessMessage(
          "Votre mot de passe est correct. Configurez maintenant la double authentification."
        );
        return;
      }

      if (nextStep === "TWO_FACTOR_VERIFICATION") {
        setTwoFactorSeconds(30);
        setStep("TWO_FACTOR_VERIFICATION");
        setSuccessMessage(
          "Votre mot de passe est correct. Saisissez votre code de vérification."
        );
        return;
      }

      if (response.data?.user) {
        notifications.success("Connexion réussie.");
        navigate(workspacePath(response.data.user), { replace: true });
        return;
      }

      throw new Error("La réponse du serveur est incomplète.");
    } catch (err) {
      setError(
        err instanceof Error
          ? err.message
          : "Impossible de se connecter au serveur."
      );
    } finally {
      actionInProgress.current = false;
      setLoading(false);
    }
  }

  async function handleStartSetup() {
    if (actionInProgress.current) return;
    actionInProgress.current = true;
    setError("");
    setSuccessMessage("");
    setLoading(true);

    try {
      const csrfToken = await getCsrfToken();

      const response = await postAuth<TwoFactorSetup>(
        "/auth/2fa/setup",
        csrfToken,
        {},
        { notify: false }
      );

      if (
        !response.data?.secret ||
        !response.data?.qr_code_data_uri
      ) {
        throw new Error(
          "Les informations de configuration 2FA sont incomplètes."
        );
      }

      setSetup(response.data);
      setStep("TWO_FACTOR_SETUP");
      setSuccessMessage(
        "Scannez le QR code avec votre application d'authentification."
      );
    } catch (err) {
      setError(
        err instanceof Error
          ? err.message
          : "Impossible de démarrer la configuration 2FA."
      );
    } finally {
      actionInProgress.current = false;
      setLoading(false);
    }
  }

  async function handleVerifyCode(
    event: React.FormEvent<HTMLFormElement>
  ) {
    event.preventDefault();
    if (actionInProgress.current) return;

    setError("");
    setSuccessMessage("");

    if (!code.trim()) {
      setError("Veuillez saisir votre code de vérification.");
      return;
    }

    actionInProgress.current = true;
    setLoading(true);

    try {
      const csrfToken = await getCsrfToken();

      if (step === "TWO_FACTOR_SETUP") {
        const response = await postAuth<SetupConfirmation>(
          "/auth/2fa/confirm",
          csrfToken,
          {
            code: code.trim(),
          },
          { notify: false }
        );

        if (!response.data?.user) {
          throw new Error("La confirmation de la configuration a échoué.");
        }

        setRecoveryCodes(response.data.recovery_codes ?? []);
        setCode("");
        setStep("RECOVERY_CODES");
        setSuccessMessage(
          "La double authentification est activée."
        );
        return;
      }

      const response = await postAuth<LoginResult>(
        "/auth/2fa/verify",
        csrfToken,
        {
          code: code.trim(),
        },
        { notify: false }
      );

      if (response.data?.user) {
        notifications.success("Connexion réussie.");
        navigate(workspacePath(response.data.user), { replace: true });
        return;
      }

      throw new Error("La vérification n'a pas abouti.");
    } catch (err) {
      setError(
        err instanceof Error
          ? err.message
          : "Code de vérification incorrect."
      );
    } finally {
      actionInProgress.current = false;
      setLoading(false);
    }
  }

  function handleCopyRecoveryCodes() {
    const content = recoveryCodes.join("\n");

    if (navigator.clipboard?.writeText) {
      navigator.clipboard.writeText(content)
        .then(() => {
          setSuccessMessage("Les codes ont été copiés.");
        })
        .catch(() => {
          setError("Impossible de copier les codes automatiquement.");
        });
    } else {
      setError(
        "La copie automatique n'est pas disponible sur ce navigateur."
      );
    }
  }

  function handleDownloadRecoveryCodes() {
    const content = [
      "FST-UCC - Codes de récupération 2FA",
      "",
      ...recoveryCodes,
      "",
      "Conservez ces codes dans un endroit sûr.",
    ].join("\n");
    const blob = new Blob([content], {
      type: "text/plain;charset=utf-8",
    });
    const url = window.URL.createObjectURL(blob);
    const anchor = document.createElement("a");
    anchor.href = url;
    anchor.download = "fst-ucc-codes-recupération-2fa.txt";
    document.body.appendChild(anchor);
    anchor.click();
    anchor.remove();
    window.URL.revokeObjectURL(url);
  }

  async function handleFinishSetup() {
    if (actionInProgress.current) return;
    actionInProgress.current = true;
    setLoading(true);
    try {
      const response = await getCurrentUser();
      if (response.data?.user) {
        navigate(workspacePath(response.data.user), { replace: true });
      }
    } catch (cause) {
      setError(cause instanceof Error
        ? cause.message
        : "Impossible d’ouvrir votre espace après la configuration 2FA.");
    } finally {
      actionInProgress.current = false;
      setLoading(false);
    }
  }

  function returnToLogin() {
    setStep("LOGIN");
    setSetup(null);
    setCode("");
    setError("");
    setSuccessMessage("");
  }

  return (
    <main className="login-page auth-page auth-scene login-scene">
      <div className="auth-background auth-background-login" aria-hidden="true">
        <UniversityVisual variant="login" />
      </div>
      <header className="public-header auth-login-header">
        <button type="button" className="public-brand" onClick={() => navigate("/")}>
          <span className="brand-logo"><GraduationCap size={27} /></span>
          <span><strong>FST-UCC</strong><small>Admissions</small></span>
        </button>
        <button type="button" className="secondary-button" onClick={() => navigate("/inscription")}>
          Inscription candidat
        </button>
      </header>
      <div className="auth-layout login-layout">
      <section className="login-card auth-card">
        <div className="login-brand">
          <div className="brand-logo">
            <GraduationCap size={30} />
          </div>
          <span>FST-UCC</span>
        </div>

        <span className="login-subtitle">ESPACE SÉCURISÉ</span>

        {step === "LOGIN" && (
          <>
            <h1>Bienvenue</h1>
            <p>Connectez-vous pour accéder à votre espace FST-UCC.</p>

            <form onSubmit={handleLogin}>
              <label htmlFor="identifier">
                Identifiant de connexion
              </label>
              <input
                id="identifier"
                type="text"
                placeholder="Votre identifiant"
                autoComplete="username"
                value={identifier}
                onChange={(event) => setIdentifier(event.target.value)}
                disabled={loading}
                required
              />

              <label htmlFor="password">Mot de passe</label>
              <span className="password-input-wrap">
                <input
                  id="password"
                  type={showPassword ? "text" : "password"}
                  placeholder="Votre mot de passe"
                  autoComplete="current-password"
                  value={password}
                  onChange={(event) => setPassword(event.target.value)}
                  disabled={loading}
                  required
                />
                <button type="button" aria-label={showPassword ? "Masquer le mot de passe" : "Afficher le mot de passe"} onClick={() => setShowPassword((visible) => !visible)}>
                  {showPassword ? <EyeOff size={17} /> : <Eye size={17} />}
                </button>
              </span>

              <button
                type="button"
                className="forgot-password-link"
                onClick={() => navigate("/mot-de-passe-oublie")}
              >
                Mot de passe oublié ?
              </button>

              <button
                type="submit"
                className="primary-button login-submit"
                disabled={loading}
              >
                {loading ? "Connexion en cours..." : "Se connecter"}
              </button>
            </form>
            <p className="login-registration-link">
              Vous êtes candidat et c’est votre première visite ?{" "}
              <button type="button" onClick={() => navigate("/inscription")}>Créer un compte</button>
            </p>
          </>
        )}

        {step === "TWO_FACTOR_SETUP" && (
          <>
            <h1>Configurer la 2FA</h1>
            <p>
              Renforcez la sécurité de votre compte en activant la
              double authentification.
            </p>

            {!setup ? (
              <div>
                <div className="info-banner">
                  <ShieldCheck size={20} />
                  <span>
                    Votre compte nécessite une configuration de la
                    double authentification avant de continuer.
                  </span>
                </div>

                <button
                  type="button"
                  className="primary-button login-submit"
                  onClick={handleStartSetup}
                  disabled={loading}
                >
                  {loading
                    ? "Préparation..."
                    : "Commencer la configuration"}
                </button>
              </div>
            ) : (
              <>
                <div style={{ textAlign: "center", margin: "20px 0" }}>
                  <p>
                    Scannez ce QR code avec Google Authenticator,
                    Microsoft Authenticator ou une application compatible.
                  </p>

                  <img
                    src={setup.qr_code_data_uri}
                    alt="QR code de configuration de la double authentification"
                    style={{
                      width: "190px",
                      height: "190px",
                      objectFit: "contain",
                      display: "block",
                      margin: "18px auto",
                      padding: "10px",
                      background: "#ffffff",
                      borderRadius: "10px",
                    }}
                  />
                </div>

                <div className="info-banner">
                  <LockKeyhole size={20} />
                  <span>
                    Vous pouvez aussi saisir manuellement cette clé
                    dans votre application :
                  </span>
                </div>

                <div
                  style={{
                    padding: "12px",
                    margin: "12px 0 20px",
                    border: "1px solid #dbe2ea",
                    borderRadius: "8px",
                    textAlign: "center",
                    overflowWrap: "anywhere",
                    fontWeight: 600,
                    letterSpacing: "1px",
                  }}
                >
                  {setup.secret}
                </div>

                <form onSubmit={handleVerifyCode}>
                  <label htmlFor="setup-code">
                    Code généré par votre application
                  </label>
                  <input
                    id="setup-code"
                    type="text"
                    inputMode="numeric"
                    autoComplete="one-time-code"
                    placeholder="Code de vérification"
                    value={code}
                    onChange={(event) => setCode(event.target.value)}
                    disabled={loading}
                    required
                  />

                  <button
                    type="submit"
                    className="primary-button login-submit"
                    disabled={loading}
                  >
                    {loading
                      ? "Vérification..."
                      : "Confirmer et activer la 2FA"}
                  </button>
                </form>
              </>
            )}
          </>
        )}

        {step === "TWO_FACTOR_VERIFICATION" && (
          <>
            <h1>Vérification 2FA</h1>
            <p>
              Saisissez le code temporaire affiché dans votre
              application d'authentification.
            </p>

            <div className="two-factor-wait">
              <div className="two-factor-wait-icon">
                <LockKeyhole size={20} />
              </div>
              <div>
                <strong>
                  Code temporaire : {twoFactorSeconds > 0
                    ? `nouveau code dans 0:${String(twoFactorSeconds).padStart(2, "0")}`
                    : "nouveau code disponible"}
                </strong>
                <span>
                  Le code change toutes les 30 secondes. Utilisez celui affiché
                  dans votre application d’authentification.
                </span>
              </div>
            </div>

            <form onSubmit={handleVerifyCode}>
              <label htmlFor="verification-code">
                Code de vérification
              </label>
              <input
                id="verification-code"
                type="text"
                inputMode="numeric"
                autoComplete="one-time-code"
                placeholder="Saisissez votre code"
                value={code}
                onChange={(event) => setCode(event.target.value)}
                disabled={loading}
                required
                autoFocus
              />

              <button
                type="submit"
                className="primary-button login-submit"
                disabled={loading}
              >
                {loading ? "Vérification..." : "Vérifier et continuer"}
              </button>
            </form>

            <p style={{ fontSize: "13px", marginTop: "14px" }}>
              Vous pouvez également utiliser un code de récupération
              si vous ne pouvez pas accéder à votre application.
            </p>
            <button
              type="button"
              className="two-factor-recovery-link"
              onClick={() => setRecoveryRequestVisible((visible) => !visible)}
            >
              Vous n'avez plus accès à votre téléphone ou à vos codes de récupération ?
            </button>
            {recoveryRequestVisible && (
              <form
                className="two-factor-recovery-request"
                onSubmit={handleRecoveryRequest}
              >
                <label htmlFor="recovery-identity">
                  Identifiant ou adresse e-mail
                </label>
                <input
                  id="recovery-identity"
                  type="text"
                  value={recoveryIdentity}
                  onChange={(event) => setRecoveryIdentity(event.target.value)}
                  placeholder="Votre identifiant ou e-mail"
                  autoComplete="username"
                  disabled={loading}
                  required
                />
                <button
                  type="submit"
                  className="secondary-button"
                  disabled={loading}
                >
                  {loading ? "Envoi..." : "Envoyer le lien de récupération"}
                </button>
              </form>
            )}
          </>
        )}

        {step === "RECOVERY_CODES" && (
          <>
            <h1>Codes de récupération</h1>
            <p>
              Votre double authentification est activée. Conservez
              ces codes dans un endroit sûr.
            </p>

            <div className="info-banner warning-banner">
              <AlertCircle size={20} />
              <span>
                Chaque code ne peut être utilisé qu'une seule fois.
                Ils ne seront plus affichés après cette étape.
              </span>
            </div>

            <div
              style={{
                border: "1px solid #dbe2ea",
                borderRadius: "10px",
                padding: "15px",
                margin: "18px 0",
                display: "grid",
                gridTemplateColumns: "1fr 1fr",
                gap: "12px",
                textAlign: "center",
              }}
            >
              {recoveryCodes.map((recoveryCode, index) => (
                <strong
                  key={`${recoveryCode}-${index}`}
                  style={{
                    padding: "8px",
                    background: "#f3f6fa",
                    borderRadius: "6px",
                    letterSpacing: "1px",
                  }}
                >
                  {recoveryCode}
                </strong>
              ))}
            </div>

            <button
              type="button"
              className="secondary-button"
              style={{ width: "100%", justifyContent: "center" }}
              onClick={handleCopyRecoveryCodes}
            >
              <Copy size={17} /> Copier les codes
            </button>
            <button
              type="button"
              className="secondary-button"
              style={{ width: "100%", justifyContent: "center" }}
              onClick={handleDownloadRecoveryCodes}
            >
              Télécharger les codes
            </button>

            <button
              type="button"
              className="primary-button login-submit"
              onClick={handleFinishSetup}
            >
              J'ai conservé mes codes, continuer
            </button>
          </>
        )}

        {error && (
          <div
            className="info-banner warning-banner"
            role="alert"
            style={{ marginTop: "18px" }}
          >
            <AlertCircle size={20} />
            <span>{error}</span>
          </div>
        )}

        {successMessage && !error && (
          <div
            className="info-banner"
            role="status"
            style={{ marginTop: "18px" }}
          >
            <CheckCircle2 size={20} />
            <span>{successMessage}</span>
          </div>
        )}

        {step !== "LOGIN" && step !== "RECOVERY_CODES" && (
          <button
            type="button"
            className="secondary-button"
            style={{
              width: "100%",
              justifyContent: "center",
              marginTop: "15px",
            }}
            onClick={returnToLogin}
            disabled={loading}
          >
            <ArrowLeft size={17} /> Retour à la connexion
          </button>
        )}

        <span className="login-security">
          <LockKeyhole size={14} /> Connexion sécurisée
        </span>
      </section>
      </div>
    </main>
  );
}
