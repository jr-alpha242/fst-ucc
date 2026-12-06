import {
  getAuth,
  getCsrfToken,
  postAuth,
  type ApiResponse,
} from "../../iam/services/authService";
import { notifications } from "../../../shared/toast";

export async function candidatureGet<T>(
  endpoint: string,
  query: Record<string, string | number> = {}
) {
  return getAuth<T>(endpoint, query);
}

export async function candidaturePost<T>(
  endpoint: string,
  body: Record<string, unknown>
) {
  const csrfToken = await getCsrfToken();
  return postAuth<T>(endpoint, csrfToken, body);
}

export async function uploadCandidaturePiece(
  candidatureId: number,
  typePiece: string,
  file: File
): Promise<ApiResponse<{ piece: unknown }>> {
  const csrfToken = await getCsrfToken();
  const body = new FormData();
  body.append("id_candidature", String(candidatureId));
  body.append("type_piece", typePiece);
  body.append("fichier", file);

  const response = await fetch("/api/candidatures/pieces/upload", {
    method: "POST",
    credentials: "include",
    headers: {
      Accept: "application/json",
      "X-CSRF-Token": csrfToken,
    },
    body,
  });

  const result = await response.json() as ApiResponse<{ piece: unknown }>;
  if (!response.ok || !result.success) {
    const error = new Error(result.message || "Impossible de téléverser la pièce.");
    notifications.error(error.message);
    throw error;
  }
  notifications.success(result.message);
  return result;
}
