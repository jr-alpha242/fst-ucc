import { lazy, Suspense, useEffect, useState, type ReactNode } from "react";
import { BrowserRouter, Navigate, Route, Routes } from "react-router-dom";

import { getCurrentUser } from "../modules/iam/services/authService";

const AdminLayout = lazy(() => import("../shared/layouts/AdminLayout"));
const DashboardPage = lazy(() => import("../modules/iam/pages/IamPages")
  .then((module) => ({ default: module.DashboardPage })));
const AccountsPage = lazy(() => import("../modules/iam/pages/IamPages")
  .then((module) => ({ default: module.AccountsPage })));
const RolesPage = lazy(() => import("../modules/iam/pages/IamPages")
  .then((module) => ({ default: module.RolesPage })));
const AuditPage = lazy(() => import("../modules/iam/pages/IamPages")
  .then((module) => ({ default: module.AuditPage })));
const LoginPage = lazy(() => import("../modules/iam/pages/IamPages")
  .then((module) => ({ default: module.LoginPage })));
const LandingPage = lazy(() => import("../modules/iam/pages/IamPages")
  .then((module) => ({ default: module.LandingPage })));
const CandidateRegistrationPage = lazy(() => import("../modules/iam/pages/IamPages")
  .then((module) => ({ default: module.CandidateRegistrationPage })));
const AccountActivationPage = lazy(() => import("../modules/iam/pages/IamPages")
  .then((module) => ({ default: module.AccountActivationPage })));
const ForgotPasswordPage = lazy(() => import("../modules/iam/pages/IamPages")
  .then((module) => ({ default: module.ForgotPasswordPage })));
const ResetPasswordPage = lazy(() => import("../modules/iam/pages/IamPages")
  .then((module) => ({ default: module.ResetPasswordPage })));
const TwoFactorRecoveryPage = lazy(() => import("../modules/iam/pages/IamPages")
  .then((module) => ({ default: module.TwoFactorRecoveryPage })));
const ModulePlaceholderPage = lazy(() => import("../modules/iam/pages/IamPages")
  .then((module) => ({ default: module.ModulePlaceholderPage })));
const CandidateSpacePage = lazy(() => import("../modules/candidature/pages/CandidaturePages")
  .then((module) => ({ default: module.CandidateSpacePage })));
const AgentCentreSpacePage = lazy(() => import("../modules/candidature/pages/AgentCentrePages")
  .then((module) => ({ default: module.AgentCentreSpacePage })));
const AdministrativeVerificationPage = lazy(() => import("../modules/verification/pages/VerificationPages")
  .then((module) => ({ default: module.AdministrativeVerificationPage })));
const SecretaryVerificationPage = lazy(() => import("../modules/verification/pages/VerificationPages")
  .then((module) => ({ default: module.SecretaryVerificationPage })));
const CandidateConvocationPage = lazy(() => import("../modules/convocation/pages/ConvocationPages")
  .then((module) => ({ default: module.CandidateConvocationPage })));
const SecretaryConvocationPage = lazy(() => import("../modules/convocation/pages/ConvocationPages")
  .then((module) => ({ default: module.SecretaryConvocationPage })));
const CorrectorEvaluationPage = lazy(() => import("../modules/evaluation/pages/EvaluationPages")
  .then((module) => ({ default: module.CorrectorEvaluationPage })));
const SecretaryEvaluationPage = lazy(() => import("../modules/evaluation/pages/EvaluationPages")
  .then((module) => ({ default: module.SecretaryEvaluationPage })));
const DeliberationPage = lazy(() => import("../modules/packages/pages/PackagePages")
  .then((module) => ({ default: module.DeliberationPage })));
const InteropPage = lazy(() => import("../modules/packages/pages/PackagePages")
  .then((module) => ({ default: module.InteropPage })));
const NotificationPage = lazy(() => import("../modules/packages/pages/PackagePages")
  .then((module) => ({ default: module.NotificationPage })));
const ParametragePage = lazy(() => import("../modules/packages/pages/PackagePages")
  .then((module) => ({ default: module.ParametragePage })));
const PublicationPage = lazy(() => import("../modules/packages/pages/PackagePages")
  .then((module) => ({ default: module.PublicationPage })));
const WorkflowPage = lazy(() => import("../modules/packages/pages/PackagePages")
  .then((module) => ({ default: module.WorkflowPage })));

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

    getCurrentUser()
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
    getCurrentUser()
      .then(({ data }) => {
        const user = data?.user;
        const permissions = user?.permissions ?? [];
        const path = permissions.includes("iam.dashboard.admin")
          ? "/admin"
          : permissions.includes("iam.dashboard.security")
            ? "/dsi"
            : user?.role === "CANDIDAT"
              ? "/espace-candidat"
              : user?.role === "AGENT_CENTRE"
                ? "/espace-agent-centre"
                : user?.role === "SECRETAIRE_ACADEMIQUE"
                  ? "/espace-secretariat"
                  : user?.role === "AGENT_ADMINISTRATIF"
                    ? "/espace-agent-administratif"
                    : user?.role === "CORRECTEUR"
                      ? "/espace-correcteur"
                      : user?.role === "MEMBRE_COMMISSION"
                        ? "/modules/deliberation"
                        : user?.role === "RESPONSABLE_FACULTE"
                          ? "/modules/publication"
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
      <Suspense fallback={<div className="session-loading">Chargement de la page…</div>}>
      <Routes>
        <Route path="/" element={<LandingPage />} />

        <Route path="/connexion" element={<LoginPage />} />
        <Route path="/inscription" element={<CandidateRegistrationPage />} />
        <Route path="/activation-compte" element={<AccountActivationPage />} />
        <Route path="/mot-de-passe-oublie" element={<ForgotPasswordPage />} />
        <Route path="/reinitialiser-mot-de-passe" element={<ResetPasswordPage />} />
        <Route path="/recuperation-2fa" element={<TwoFactorRecoveryPage />} />
        <Route
          element={
          <ProtectedRoute allowedRoles={[
            "AGENT_CENTRE",
            "AGENT_ADMINISTRATIF",
            "SECRETAIRE_ACADEMIQUE",
            "CORRECTEUR",
            "CANDIDAT",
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
            path="/espace-candidat"
            element={
              <ProtectedRoute allowedRoles={["CANDIDAT"]}>
                <CandidateSpacePage />
              </ProtectedRoute>
            }
          />
          <Route
            path="/espace-agent-centre"
            element={
              <ProtectedRoute allowedRoles={["AGENT_CENTRE"]}>
                <AgentCentreSpacePage />
              </ProtectedRoute>
            }
          />
          <Route
            path="/espace-secretariat"
            element={
              <ProtectedRoute allowedRoles={["SECRETAIRE_ACADEMIQUE"]} requiredPermission="p3.dossiers.list">
                <SecretaryVerificationPage />
              </ProtectedRoute>
            }
          />
          <Route
            path="/espace-agent-administratif"
            element={
              <ProtectedRoute allowedRoles={["AGENT_ADMINISTRATIF"]} requiredPermission="p3.dossiers.list">
                <AdministrativeVerificationPage />
              </ProtectedRoute>
            }
          />
          <Route
            path="/espace-convocation"
            element={
              <ProtectedRoute allowedRoles={["SECRETAIRE_ACADEMIQUE"]} requiredPermission="p4.convocation.manage">
                <SecretaryConvocationPage />
              </ProtectedRoute>
            }
          />
          <Route
            path="/espace-ma-convocation"
            element={
              <ProtectedRoute allowedRoles={["CANDIDAT"]} requiredPermission="p4.convocation.read">
                <CandidateConvocationPage />
              </ProtectedRoute>
            }
          />
          <Route
            path="/espace-evaluation-secretaire"
            element={
              <ProtectedRoute allowedRoles={["SECRETAIRE_ACADEMIQUE"]} requiredPermission="p5.results.control">
                <SecretaryEvaluationPage />
              </ProtectedRoute>
            }
          />
          <Route
            path="/espace-correcteur"
            element={
              <ProtectedRoute allowedRoles={["CORRECTEUR"]}>
                <CorrectorEvaluationPage />
              </ProtectedRoute>
            }
          />
          <Route
            path="/modules/deliberation"
            element={<ProtectedRoute><DeliberationPage /></ProtectedRoute>}
          />
          <Route
            path="/modules/publication"
            element={<ProtectedRoute><PublicationPage /></ProtectedRoute>}
          />
          <Route
            path="/modules/parametrage"
            element={<ProtectedRoute><ParametragePage /></ProtectedRoute>}
          />
          <Route
            path="/modules/workflow"
            element={<ProtectedRoute><WorkflowPage /></ProtectedRoute>}
          />
          <Route
            path="/modules/notification"
            element={<ProtectedRoute allowedRoles={["ADMINISTRATEUR"]}><NotificationPage /></ProtectedRoute>}
          />
          <Route
            path="/modules/interop"
            element={<ProtectedRoute allowedRoles={["DSI"]}><InteropPage /></ProtectedRoute>}
          />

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
      </Suspense>
    </BrowserRouter>
  );
}
