import {
  LayoutDashboard,
  Users,
  ShieldCheck,
  FileSearch,
  GraduationCap,
  ClipboardCheck,
  CalendarDays,
  BookOpenCheck,
  Scale,
  Megaphone,
  Settings,
  GitBranch,
  Bell,
  Plug,
  LogOut,
  Menu,
  Search,
  ChevronDown,
  PanelLeftClose,
  PanelLeftOpen,
} from "lucide-react";

import { NavLink, Outlet, useLocation, useNavigate } from "react-router-dom";
import { useEffect, useState } from "react";
import { getCurrentUser, getCsrfToken, postAuth } from "../../modules/iam/services/authService";

type SessionUser = {
  identifiant?: string;
  role?: string;
  roles?: Array<{ role_code: string; libelle: string; est_principal: number }>;
  permissions?: string[];
};

const modules = [
  { label: "Candidatures", path: "/modules/candidature", icon: GraduationCap },
  { label: "Vérification", path: "/modules/verification", icon: ClipboardCheck },
  { label: "Convocations", path: "/modules/convocation", icon: CalendarDays },
  { label: "Évaluation", path: "/modules/evaluation", icon: BookOpenCheck },
  { label: "Délibération", path: "/modules/deliberation", icon: Scale },
  { label: "Publication", path: "/modules/publication", icon: Megaphone },
  { label: "Paramétrage", path: "/modules/parametrage", icon: Settings },
  { label: "Workflow", path: "/modules/workflow", icon: GitBranch },
  { label: "Audit", path: "/iam/audit", icon: FileSearch },
  { label: "Notifications", path: "/modules/notification", icon: Bell },
  { label: "Interopérabilité", path: "/modules/interop", icon: Plug },
];

export default function AdminLayout() {
  const [collapsed, setCollapsed] = useState(false);
  const [mobileOpen, setMobileOpen] = useState(false);
  const [user, setUser] = useState<SessionUser | null>(null);
  const [userError, setUserError] = useState("");

  const location = useLocation();
  const navigate = useNavigate();
  const permissions = user?.permissions ?? [];
  const hasPermission = (permission: string) => permissions.includes(permission);
  const roleCodes = user?.roles?.map((role) => role.role_code)
    ?? (user?.role ? [user.role] : []);
  const isDsiSpace = location.pathname.startsWith("/dsi");
  const isAdminSpace = hasPermission("iam.dashboard.admin");
  const isSecuritySpace = isDsiSpace || hasPermission("iam.dashboard.security");
  const homePath = hasPermission("iam.dashboard.admin")
    ? "/admin"
    : hasPermission("iam.dashboard.security")
      ? "/dsi"
      : "/tableau-de-bord";

  useEffect(() => {
    let mounted = true;
    getCurrentUser()
      .then(({ data }) => {
        if (mounted && data?.user) setUser(data.user);
      })
      .catch((cause) => {
        if (mounted) {
          setUserError(cause instanceof Error
            ? cause.message
            : "Impossible de charger l’identité du compte.");
        }
      });

    return () => {
      mounted = false;
    };
  }, []);

  async function logout() {
    try {
      const csrfToken = await getCsrfToken();
      await postAuth("/auth/logout", csrfToken, {});
    } catch {
      // La redirection remplace toujours la session côté navigateur même en cas d’échec réseau.
    } finally {
      window.history.replaceState(null, "", "/connexion");
      navigate("/connexion", { replace: true });
      window.location.replace("/connexion");
    }
  }

  const workspaceModules: Array<{
    label: string;
    path: string;
    icon: typeof LayoutDashboard;
  }> = [];

  if (roleCodes.includes("CANDIDAT")) {
    workspaceModules.push(
      { label: "Mon dossier", path: "/espace-candidat", icon: GraduationCap },
      { label: "Ma convocation", path: "/espace-ma-convocation", icon: CalendarDays },
    );
  }
  if (roleCodes.includes("AGENT_CENTRE")) {
    workspaceModules.push(
      { label: "Centre de collecte", path: "/espace-agent-centre", icon: GraduationCap },
    );
  }
  if (hasPermission("p3.dossiers.list")) {
    workspaceModules.push(
      roleCodes.includes("AGENT_ADMINISTRATIF")
        ? { label: "Instruction P3", path: "/espace-agent-administratif", icon: ClipboardCheck }
        : { label: "Instruction P3", path: "/espace-secretariat", icon: ClipboardCheck },
    );
  }
  if (hasPermission("p4.convocation.manage")) {
    workspaceModules.push(
      { label: "Convocations", path: "/espace-convocation", icon: CalendarDays },
    );
  }
  if (hasPermission("p5.results.control")) {
    workspaceModules.push(
      { label: "Évaluation académique", path: "/espace-evaluation-secretaire", icon: BookOpenCheck },
    );
  }
  if (hasPermission("p5.copies.correct")) {
    workspaceModules.push(
      { label: "Copies anonymisées", path: "/espace-correcteur", icon: ClipboardCheck },
    );
  }
  if (hasPermission("p6.deliberation.manage") || hasPermission("p6.deliberation.close")) {
    workspaceModules.push(
      { label: "Délibération", path: "/modules/deliberation", icon: Scale },
    );
  }
  if (hasPermission("p7.publication.manage")) {
    workspaceModules.push(
      { label: "Publication", path: "/modules/publication", icon: Megaphone },
    );
  }
  if (hasPermission("p8.param.manage")) {
    workspaceModules.push(
      { label: "Paramétrage", path: "/modules/parametrage", icon: Settings },
    );
  }
  if (hasPermission("p9.workflow.manage")) {
    workspaceModules.push(
      { label: "Workflow", path: "/modules/workflow", icon: GitBranch },
    );
  }
  if (hasPermission("p11.notification.manage")) {
    workspaceModules.push(
      { label: "Notifications", path: "/modules/notification", icon: Bell },
    );
  }
  if (hasPermission("p12.integration.manage")) {
    workspaceModules.push(
      { label: "Interopérabilité", path: "/modules/interop", icon: Plug },
    );
  }

  const visibleModules = workspaceModules.length > 0
    ? workspaceModules
    : (isSecuritySpace || isAdminSpace
      ? []
      : modules.filter((module) =>
          module.path !== "/iam/audit" || hasPermission("iam.audit.read")
        ));
  const currentModule = visibleModules.find((module) =>
    location.pathname.startsWith(module.path),
  );

  const pageTitle =
    location.pathname === "/admin"
      ? "Tableau de bord administrateur"
      : location.pathname === "/dsi"
      ? "Espace sécurité DSI"
      : location.pathname === "/iam/comptes"
        ? "Comptes utilisateurs"
        : location.pathname === "/iam/roles"
          ? "Rôles et habilitations"
          : location.pathname === "/iam/audit"
            ? "Journal d'audit"
            : currentModule?.label ?? (isDsiSpace ? "Espace DSI" : "Administration");
  const primaryRole = user?.roles?.find((role) => role.est_principal === 1);
  const identity = user?.identifiant ?? "Compte connecté";
  const roleLabel = primaryRole?.libelle ?? primaryRole?.role_code ?? user?.role ?? "Personnel";
  const workspaceLabel = isDsiSpace
    ? "Direction des systèmes d’information"
    : hasPermission("iam.dashboard.admin")
      ? "Administration"
      : roleLabel;

  return (
    <div className={`admin-layout ${collapsed ? "sidebar-collapsed" : ""}`}>
      {mobileOpen && (
        <div
          className="mobile-overlay"
          onClick={() => setMobileOpen(false)}
        />
      )}

      <aside className={`sidebar ${mobileOpen ? "mobile-open" : ""}`}>
        <div className="sidebar-brand">
          <div className="brand-logo">
            <GraduationCap size={27} />
          </div>

          {!collapsed && (
            <div className="brand-text">
              <strong>FST-UCC</strong>
              <span>{workspaceLabel}</span>
            </div>
          )}

          <button
            className="sidebar-toggle"
            onClick={() => setCollapsed(!collapsed)}
            title={collapsed ? "Agrandir le menu" : "Réduire le menu"}
          >
            {collapsed ? (
              <PanelLeftOpen size={19} />
            ) : (
              <PanelLeftClose size={19} />
            )}
          </button>
        </div>

        <div className="sidebar-content">
          <span className="nav-section-label">
            {isDsiSpace
              ? "ESPACE DSI"
              : hasPermission("iam.dashboard.admin")
                ? "ESPACE ADMINISTRATEUR"
                : "ESPACE MÉTIER"}
          </span>

          {(hasPermission("iam.dashboard.admin") || hasPermission("iam.dashboard.security")) && (
            <NavLink
              to={isDsiSpace && hasPermission("iam.dashboard.security") ? "/dsi" : homePath}
              end
              className={({ isActive }) => `nav-link ${isActive ? "active" : ""}`}
              onClick={() => setMobileOpen(false)}
            >
              <LayoutDashboard size={19} />
              {!collapsed && <span>{isDsiSpace ? "Tableau de bord DSI" : "Tableau de bord"}</span>}
            </NavLink>
          )}

          {!isDsiSpace && hasPermission("iam.dashboard.admin") && hasPermission("iam.dashboard.security") && (
            <NavLink
              to="/dsi"
              className={({ isActive }) => `nav-link ${isActive ? "active" : ""}`}
              onClick={() => setMobileOpen(false)}
            >
              <ShieldCheck size={19} />
              {!collapsed && <span>Espace DSI</span>}
            </NavLink>
          )}
          {isDsiSpace && hasPermission("iam.dashboard.admin") && (
            <NavLink
              to="/admin"
              className={({ isActive }) => `nav-link ${isActive ? "active" : ""}`}
              onClick={() => setMobileOpen(false)}
            >
              <LayoutDashboard size={19} />
              {!collapsed && <span>Espace administrateur</span>}
            </NavLink>
          )}

          <span className="nav-section-label module-label">
            {isSecuritySpace || isAdminSpace ? "GESTION DES ACCÈS" : "MODULES MÉTIER"}
          </span>

          {hasPermission("iam.accounts.manage") && (
            <NavLink
              to="/iam/comptes"
              className={({ isActive }) => `nav-link ${isActive ? "active" : ""}`}
              onClick={() => setMobileOpen(false)}
            >
              <Users size={19} />
              {!collapsed && <span>Identité et accès</span>}
            </NavLink>
          )}
          {hasPermission("iam.roles.manage") && (
            <NavLink
              to="/iam/roles"
              className={({ isActive }) => `nav-link ${isActive ? "active" : ""}`}
              onClick={() => setMobileOpen(false)}
            >
              <ShieldCheck size={19} />
              {!collapsed && <span>Rôles et habilitations</span>}
            </NavLink>
          )}

          {(isSecuritySpace || isAdminSpace) && hasPermission("iam.audit.read") && (
            <NavLink
              to="/iam/audit"
              className={({ isActive }) => `nav-link ${isActive && !location.pathname.includes("acces-sensibles") ? "active" : ""}`}
              onClick={() => setMobileOpen(false)}
            >
              <FileSearch size={19} />
              {!collapsed && <span>Journal d’audit</span>}
            </NavLink>
          )}
          {(isSecuritySpace || isAdminSpace) && hasPermission("iam.audit.sensitive_read") && (
            <NavLink
              to="/iam/audit/acces-sensibles"
              className={({ isActive }) => `nav-link ${isActive ? "active" : ""}`}
              onClick={() => setMobileOpen(false)}
            >
              <ShieldCheck size={19} />
              {!collapsed && <span>Accès sensibles</span>}
            </NavLink>
          )}

          {visibleModules.map((module) => {
            const Icon = module.icon;

            return (
              <NavLink
                key={module.path}
                to={module.path}
                className={({ isActive }) =>
                  `nav-link ${isActive ? "active" : ""}`
                }
                onClick={() => setMobileOpen(false)}
              >
                <Icon size={19} />
                {!collapsed && <span>{module.label}</span>}
              </NavLink>
            );
          })}
        </div>

        <div className="sidebar-bottom">
          <div className="sidebar-user">
            <div className="user-avatar" translate="no">
              <ShieldCheck size={19} />
            </div>

            {!collapsed && (
              <div className="user-info">
                <strong>{identity}</strong>
                <span>{userError || roleLabel}</span>
              </div>
            )}
          </div>
        </div>
      </aside>

      <main className="main-area">
        <header className="topbar">
          <div className="topbar-left">
            <button
              className="mobile-menu-button"
              onClick={() => setMobileOpen(true)}
              title="Ouvrir le menu"
            >
              <Menu size={22} />
            </button>

            <div>
              <span className="breadcrumb">FST-UCC / {workspaceLabel}</span>
              <h1>{pageTitle}</h1>
            </div>
          </div>

          <div className="topbar-actions">
            <button className="icon-button" title="Rechercher">
              <Search size={19} />
            </button>

            <button
              className="icon-button notification-button"
              title="Notifications"
            >
              <Bell size={19} />
              <span className="notification-dot" />
            </button>

            <div className="topbar-divider" />

            <button className="profile-button">
              <div className="user-avatar" translate="no">
                <ShieldCheck size={19} />
              </div>

              <div className="profile-text">
                <strong>{identity}</strong>
                <span>{roleLabel}</span>
              </div>

              <ChevronDown size={16} />
            </button>

            <button
              className="icon-button logout-button"
              title="Se déconnecter"
              onClick={() => void logout()}
            >
              <LogOut size={19} />
            </button>
          </div>
        </header>

        <div className="page-content">
          <Outlet />
        </div>

        <footer className="app-footer">
          <span>
            © 2026 FST-UCC — Faculté des Sciences et Techniques
          </span>
          <span>Plateforme de gestion des admissions</span>
        </footer>
      </main>
    </div>
  );
}
