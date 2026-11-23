import { useEffect, useState, type ReactNode } from "react";
import { BrowserRouter, Navigate, Route, Routes } from "react-router-dom";

import AdminLayout from "../shared/layouts/AdminLayout";

import {
  DashboardPage,
  AccountsPage,
  RolesPage,
  AuditPage,
  LoginPage,
  LandingPage,
  CandidateRegistrationPage,
  AccountActivationPage,
  ForgotPasswordPage,
  ResetPasswordPage,
  TwoFactorRecoveryPage,
  ModulePlaceholderPage,
  CandidateSpacePage,
} from "../modules/iam/pages/IamPages";
import { getAuth } from "../modules/iam/services/authService";

function ProtectedRoute({
  children,
  allowedRoles,
  requiredPermission,
}: {
  children: ReactNode;
  allowedRoles?: string[];
  requiredPermission?: string;
}) {
  const [status, setStatus] = useState<"loading" | "allowed" | "denied">("loading");
  const allowedRoleKey = allowedRoles?.join("|") ?? "";

  useEffect(() => {
    let mounted = true;

    getAuth<{
      user: {
        role?: string;
        roles?: Array<{ role_code: string }>;
        permissions?: string[];
      };
    }>("/auth/me")
      .then((response) => {
        const user = response.data?.user;
        const roles = user?.roles?.map((role) => role.role_code)
          ?? (user?.role ? [user.role] : []);
        const allowed = (!allowedRoleKey || roles.some((role) =>
          allowedRoleKey.split("|").includes(role)
        )) && (!requiredPermission
          || user?.permissions?.includes(requiredPermission) === true);
        if (
          mounted &&
          allowed
        ) {
          setStatus("allowed");
        } else if (mounted) {
          setStatus("denied");
        }
      })
      .catch(() => {
        if (mounted) setStatus("denied");
      });

    return () => {
      mounted = false;
    };
  }, [allowedRoleKey, requiredPermission]);

  if (status === "loading") {
    return (
      <div className="session-loading">
        Vérification de la session...
      </div>
    );
  }

  if (status === "denied") {
    return <Navigate to="/connexion" replace />;
  }

  return <>{children}</>;
}

function StaffHomeRedirect() {
  const [destination, setDestination] = useState<string | null>(null);

  useEffect(() => {
    let mounted = true;
    getAuth<{
      user: {
        role?: string;
        permissions?: string[];
      };
    }>("/auth/me")
      .then(({ data }) => {
        const user = data?.user;
        const permissions = user?.permissions ?? [];
        const path = permissions.includes("iam.dashboard.admin")
          ? "/admin"
          : permissions.includes("iam.dashboard.security")
            ? "/dsi"
            : user?.role === "CANDIDAT"
              ? "/espace-candidat"
              : "/modules/candidature";
        if (mounted) setDestination(path);
      })
      .catch(() => {
        if (mounted) setDestination("/connexion");
      });

    return () => {
      mounted = false;
    };
  }, []);

  return destination
    ? <Navigate to={destination} replace />
    : <div className="session-loading">Ouverture de votre espace...</div>;
}

export default function App() {
  return (
    <BrowserRouter>
      <Routes>
        <Route path="/" element={<LandingPage />} />

        <Route path="/connexion" element={<LoginPage />} />
        <Route path="/inscription" element={<CandidateRegistrationPage />} />
        <Route path="/activation-compte" element={<AccountActivationPage />} />
        <Route path="/mot-de-passe-oublie" element={<ForgotPasswordPage />} />
        <Route path="/reinitialiser-mot-de-passe" element={<ResetPasswordPage />} />
        <Route path="/recuperation-2fa" element={<TwoFactorRecoveryPage />} />
        <Route
          path="/espace-candidat"
          element={
            <ProtectedRoute allowedRoles={["CANDIDAT"]}>
              <CandidateSpacePage />
            </ProtectedRoute>
          }
        />

        <Route element={
          <ProtectedRoute allowedRoles={[
            "AGENT_CENTRE",
            "AGENT_ADMINISTRATIF",
            "SECRETAIRE_ACADEMIQUE",
            "CORRECTEUR",
            "MEMBRE_COMMISSION",
            "RESPONSABLE_FACULTE",
            "ADMINISTRATEUR",
            "DSI"
          ]}>
            <AdminLayout />
          </ProtectedRoute>
        }>
          <Route path="/tableau-de-bord" element={<StaffHomeRedirect />} />

          <Route
            path="/admin"
            element={
              <ProtectedRoute
                allowedRoles={["ADMINISTRATEUR"]}
                requiredPermission="iam.dashboard.admin"
              >
                <DashboardPage variant="admin" />
              </ProtectedRoute>
            }
          />
          <Route
            path="/dsi"
            element={
              <ProtectedRoute requiredPermission="iam.dashboard.security">
                <DashboardPage variant="security" />
              </ProtectedRoute>
            }
          />

          <Route
            path="/iam/comptes"
            element={
              <ProtectedRoute requiredPermission="iam.accounts.manage">
                <AccountsPage />
              </ProtectedRoute>
            }
          />

          <Route
            path="/iam/roles"
            element={
              <ProtectedRoute
                allowedRoles={["ADMINISTRATEUR"]}
                requiredPermission="iam.roles.manage"
              >
                <RolesPage />
              </ProtectedRoute>
            }
          />

          <Route
            path="/iam/audit"
            element={
              <ProtectedRoute requiredPermission="iam.audit.read">
                <AuditPage sensitive={false} />
              </ProtectedRoute>
            }
          />
          <Route
            path="/iam/audit/acces-sensibles"
            element={
              <ProtectedRoute requiredPermission="iam.audit.sensitive_read">
                <AuditPage sensitive />
              </ProtectedRoute>
            }
          />

          <Route
            path="/modules/:moduleName"
            element={<ModulePlaceholderPage />}
          />
        </Route>

        <Route path="*" element={<Navigate to="/connexion" replace />} />
      </Routes>
    </BrowserRouter>
  );
}
