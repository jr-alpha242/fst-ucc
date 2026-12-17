import { notifications } from "../../../shared/toast";
import { AsyncTtlCache } from "./asyncTtlCache";

const API_BASE = (
  import.meta.env.PROD
    ? "https://botandi.alwaysdata.net/api"
    : import.meta.env.VITE_API_BASE_URL?.trim() || "/api"
).replace(/\/+$/, "");
const API_REQUEST_TIMEOUT_MS = 20_000;
const CURRENT_USER_CACHE_TTL_MS = 5_000;
let cachedCsrfToken: string | null = null;
let csrfTokenRequest: Promise<string> | null = null;
const currentUserCache = new AsyncTtlCache<ApiResponse<{ user: AuthUser }>>(
  CURRENT_USER_CACHE_TTL_MS
);

export interface ApiResponse<T = Record<string, unknown>> {
  success: boolean;
  message: string;
  data?: T;
  errors?: Record<string, string[]>;
}

class ApiResponseError extends Error {
  readonly status: number;

  constructor(message: string, status: number) {
    super(message);
    this.name = "ApiResponseError";
    this.status = status;
  }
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

export function apiUrl(endpoint: string): string {
  return `${API_BASE}${endpoint.startsWith("/") ? endpoint : `/${endpoint}`}`;
}

export async function fetchApi(
  input: string,
  init: RequestInit
): Promise<Response> {
  const controller = new AbortController();
  const timeout = setTimeout(
    () => controller.abort(),
    API_REQUEST_TIMEOUT_MS
  );

  try {
    return await fetch(input, { ...init, signal: controller.signal });
  } catch (cause) {
    if (controller.signal.aborted) {
      throw new Error(
        "Le serveur met trop de temps à répondre. Réessayez.",
        { cause }
      );
    }
    throw new Error(
      "Impossible de contacter le serveur. Vérifiez votre connexion et réessayez.",
      { cause }
    );
  } finally {
    clearTimeout(timeout);
  }
}

function invalidateCurrentUser(): void {
  currentUserCache.invalidate();
}

export async function readResponse<T>(
  response: Response
): Promise<ApiResponse<T>> {
  let result: ApiResponse<T>;
  try {
    result = await response.json() as ApiResponse<T>;
  } catch {
    throw new ApiResponseError(
      response.ok
        ? "Le serveur a renvoyé une réponse invalide."
        : `La requête a échoué (HTTP ${response.status}).`,
      response.status
    );
  }

  if (!response.ok || !result.success) {
    throw new ApiResponseError(
      result.message || `La requête a échoué (HTTP ${response.status}).`,
      response.status
    );
  }

  return result;
}

export async function getCsrfToken(): Promise<string> {
  if (cachedCsrfToken) return cachedCsrfToken;
  if (!csrfTokenRequest) {
    csrfTokenRequest = (async () => {
      const response = await fetchApi(apiUrl("/auth/csrf"), {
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

      cachedCsrfToken = result.data.csrf_token;
      return cachedCsrfToken;
    })();
  }

  try {
    return await csrfTokenRequest;
  } finally {
    csrfTokenRequest = null;
  }
}

export async function postAuth<T>(
  endpoint: string,
  csrfToken: string,
  body: Record<string, unknown>,
  options: { notify?: boolean } = {}
): Promise<ApiResponse<T>> {
  const notify = options.notify !== false;
  invalidateCurrentUser();
  try {
    const response = await fetchApi(apiUrl(endpoint), {
      method: "POST",
      credentials: "include",
      headers: {
        Accept: "application/json",
        "Content-Type": "application/json",
        "X-CSRF-Token": csrfToken,
      },
      body: JSON.stringify(body),
    });

    const result = await readResponse<T>(response);
    if (notify) notifications.success(result.message);
    return result;
  } catch (cause) {
    if (cause instanceof ApiResponseError && cause.status === 403) {
      cachedCsrfToken = null;
      csrfTokenRequest = null;
    }
    if (notify) {
      notifications.error(
        cause instanceof Error ? cause.message : "Une erreur est survenue."
      );
    }
    throw cause;
  }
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
  const response = await fetchApi(
    `${apiUrl(endpoint)}${suffix ? `?${suffix}` : ""}`,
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

export function getCurrentUser(): Promise<ApiResponse<{ user: AuthUser }>> {
  return currentUserCache.get(
    () => getAuth<{ user: AuthUser }>("/auth/me"),
    (response) => response.data?.user !== undefined
  );
}
