const API_BASE = "/api";

export interface ApiResponse<T = Record<string, unknown>> {
  success: boolean;
  message: string;
  data?: T;
  errors?: Record<string, string[]>;
}

export interface AuthUser {
  id: number;
  identifiant: string;
  role: string;
  roles?: Array<{
    role_code: string;
    libelle: string;
    est_principal: number;
  }>;
  permissions?: string[];
  id_centre: number | null;
}

export interface TwoFactorSetup {
  secret: string;
  qr_code_data_uri: string;
}

export interface LoginResult {
  next_step?: "TWO_FACTOR_SETUP" | "TWO_FACTOR_VERIFICATION";
  user?: AuthUser;
}

export interface SetupConfirmation {
  user: AuthUser;
  recovery_codes: string[];
}

async function readResponse<T>(
  response: Response
): Promise<ApiResponse<T>> {
  const result = await response.json() as ApiResponse<T>;

  if (!response.ok || !result.success) {
    throw new Error(
      result.message || "Une erreur est survenue."
    );
  }

  return result;
}

export async function getCsrfToken(): Promise<string> {
  const response = await fetch(`${API_BASE}/auth/csrf`, {
    method: "GET",
    credentials: "include",
    headers: {
      Accept: "application/json",
    },
  });

  const result = await readResponse<{
    csrf_token: string;
  }>(response);

  if (!result.data?.csrf_token) {
    throw new Error("Impossible de récupérer le jeton de sécurité.");
  }

  return result.data.csrf_token;
}

export async function postAuth<T>(
  endpoint: string,
  csrfToken: string,
  body: Record<string, unknown>
): Promise<ApiResponse<T>> {
  const response = await fetch(`${API_BASE}${endpoint}`, {
    method: "POST",
    credentials: "include",
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
      "X-CSRF-Token": csrfToken,
    },
    body: JSON.stringify(body),
  });

  return readResponse<T>(response);
}

export async function getAuth<T>(
  endpoint: string,
  query: Record<string, string | number> = {}
): Promise<ApiResponse<T>> {
  const params = new URLSearchParams();

  Object.entries(query).forEach(([key, value]) => {
    if (String(value).trim() !== "") {
      params.set(key, String(value));
    }
  });

  const suffix = params.toString();
  const response = await fetch(
    `${API_BASE}${endpoint}${suffix ? `?${suffix}` : ""}`,
    {
      method: "GET",
      credentials: "include",
      headers: {
        Accept: "application/json",
      },
    }
  );

  return readResponse<T>(response);
}
