import { useEffect, useState, type FormEvent } from "react";
import { useNavigate } from "react-router-dom";
import {
  AlertCircle,
  CheckCircle2,
  ClipboardList,
  GraduationCap,
  LogOut,
  Plus,
  RefreshCw,
  Upload,
  UserRound,
} from "lucide-react";
import {
  getCsrfToken,
  postAuth,
} from "../../iam/services/authService";
import { candidatureGet, candidaturePost, uploadCandidaturePiece } from "../services/candidatureService";

type ReferenceData = {
  sessions: Array<{ id_session: number; libelle: string; annee_academique: string; date_limite_depot: string }>;
  filieres: Array<{ id_filiere: number; libelle: string }>;
  centres: Array<{ id_centre: number; libelle: string; localisation: string }>;
};

type Candidature = {
  id_candidature: number;
  numero_candidature: string;
  date_creation: string;
  etat_workflow: string;
  filiere: string;
  session: string;
  nombre_pieces?: number;
  pieces?: Array<{
    id_piece: number;
    type: string;
    nom_original: string;
    statut_validite: string;
    motif_non_conformite?: string;
  }>;
};

type Dashboard = {
  nombre_candidatures: number;
  brouillons: number;
  soumis: number;
  a_regulariser: number;
  pieces_attente: number;
  derniers_dossiers: Candidature[];
};

type IndividualResult = {
  id_resultat: number;
  mention: string | null;
  rang: number | null;
  sens: string;
  motif: string | null;
  numero_candidature: string;
  filiere: string;
  session: string;
};

export function CandidateSpacePage() {
  const navigate = useNavigate();
  const [dashboard, setDashboard] = useState<Dashboard | null>(null);
  const [references, setReferences] = useState<ReferenceData | null>(null);
  const [candidatures, setCandidatures] = useState<Candidature[]>([]);
  const [resultat, setResultat] = useState<IndividualResult | null>(null);
  const [selectedId, setSelectedId] = useState("");
  const [sessionId, setSessionId] = useState("");
  const [filiereId, setFiliereId] = useState("");
  const [centerId, setCenterId] = useState("");
  const [pieceType, setPieceType] = useState("PHOTO_IDENTITE");
  const [pieceFile, setPieceFile] = useState<File | null>(null);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [success, setSuccess] = useState("");
  const [isDragging, setIsDragging] = useState(false);
  const [regularization, setRegularization] = useState<Candidature | null>(null);

  async function load() {
    setLoading(true);
    setError("");
    try {
      const [dashboardResult, referenceResult, candidaturesResult, resultResult] = await Promise.all([
        candidatureGet<Dashboard>("/candidat/dashboard"),
        candidatureGet<ReferenceData>("/candidatures/referentiels"),
        candidatureGet<{ candidatures: Candidature[] }>("/candidatures"),
        candidatureGet<{ resultat: IndividualResult | null }>("/p7/resultat"),
      ]);
      setDashboard(dashboardResult.data ?? null);
      setReferences(referenceResult.data ?? null);
      setCandidatures(candidaturesResult.data?.candidatures ?? []);
      setResultat(resultResult.data?.resultat ?? null);
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Impossible de charger votre espace.");
    } finally {
      setLoading(false);
    }
  }

  useEffect(() => {
    void Promise.resolve().then(() => load());
  }, []);

  async function logout() {
    try {
      const csrfToken = await getCsrfToken();
      await postAuth("/auth/logout", csrfToken, {});
    } finally {
      navigate("/connexion", { replace: true });
      window.location.replace("/connexion");
    }
  }

  async function createCandidature(event: FormEvent) {
    event.preventDefault();
    setBusy(true);
    setError("");
    setSuccess("");
    try {
      await candidaturePost<{ candidature: Candidature }>("/candidatures", {
        id_session: Number(sessionId),
        id_filiere: Number(filiereId),
      });
      setSessionId("");
      setFiliereId("");
      setSuccess("Votre candidature a été créée.");
      await load();
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Création impossible.");
    } finally {
      setBusy(false);
    }
  }

  async function submitCandidature(event: FormEvent) {
    event.preventDefault();
    setBusy(true);
    setError("");
    setSuccess("");
    try {
      await candidaturePost<{ candidature: Candidature }>("/candidatures/submit", {
        id_candidature: Number(selectedId),
        id_centre: Number(centerId),
      });
      setSuccess("Votre dossier a été soumis.");
      await load();
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Soumission impossible.");
    } finally {
      setBusy(false);
    }
  }

  function validatePieceFile(file: File): boolean {
    const allowed = ["application/pdf", "image/jpeg", "image/png"];
    const maxSize = 5 * 1024 * 1024;
    if (!allowed.includes(file.type)) {
      setError("Format non autorisé. Formats acceptés : PDF, JPG et PNG.");
      return false;
    }
    if (file.size <= 0 || file.size > maxSize) {
      setError("Le fichier doit avoir une taille comprise entre 1 octet et 5 Mo.");
      return false;
    }
    setError("");
    setPieceFile(file);
    return true;
  }

  function handleDrop(event: React.DragEvent<HTMLDivElement>) {
    event.preventDefault();
    setIsDragging(false);
    const file = event.dataTransfer.files[0];
    if (file) validatePieceFile(file);
  }

  async function openRegularization(candidature: Candidature) {
    try {
      const result = await candidatureGet<{ candidature: Candidature }>(
        "/candidatures/detail",
        { id_candidature: candidature.id_candidature }
      );
      setRegularization(result.data?.candidature ?? candidature);
    } catch (cause) {
      setError(cause instanceof Error
        ? cause.message
        : "Impossible d’ouvrir la régularisation.");
    }
  }

  async function uploadPiece(event: FormEvent) {
    event.preventDefault();
    if (!pieceFile || !selectedId) {
      setError("Sélectionnez une candidature et un fichier.");
      return;
    }
    setBusy(true);
    setError("");
    setSuccess("");
    try {
      await uploadCandidaturePiece(Number(selectedId), pieceType, pieceFile);
      setPieceFile(null);
      setRegularization(null);
      setSuccess("La pièce justificative a été déposée.");
      await load();
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Téléversement impossible.");
    } finally {
      setBusy(false);
    }
  }

  return (
    <main className="candidate-workspace">
      <header className="candidate-topbar">
        <button className="candidate-brand" type="button" onClick={() => navigate("/")}>
          <GraduationCap size={25} />
          <span><strong>FST-UCC</strong><small>Espace candidat</small></span>
        </button>
        <button className="candidate-logout" type="button" onClick={() => void logout()}>
          <LogOut size={17} /> Déconnexion
        </button>
      </header>

      <div className="candidate-content">
        <section className="candidate-heading">
          <div>
            <span className="candidate-kicker">MON DOSSIER D’ADMISSION</span>
            <h1>Bonjour candidat</h1>
            <p>Créez, complétez et suivez vos candidatures.</p>
          </div>
          <button type="button" className="candidate-action" onClick={() => document.getElementById("candidate-create")?.scrollIntoView({ behavior: "smooth" })}>
            <Plus size={18} /> Nouvelle candidature
          </button>
        </section>

        {error && <p className="candidate-alert error" role="alert"><AlertCircle size={18} /> {error}</p>}
        {success && <p className="candidate-alert success" role="status"><CheckCircle2 size={18} /> {success}</p>}

        {loading ? (
          <div className="candidate-loading">Chargement de votre dossier…</div>
        ) : (
          <>
            <section className="candidate-stats">
              <article><span><ClipboardList size={18} /></span><div><small>Candidatures</small><strong>{dashboard?.nombre_candidatures ?? 0}</strong></div></article>
              <article><span><RefreshCw size={18} /></span><div><small>Brouillons</small><strong>{dashboard?.brouillons ?? 0}</strong></div></article>
              <article><span><CheckCircle2 size={18} /></span><div><small>Soumis</small><strong>{dashboard?.soumis ?? 0}</strong></div></article>
              <article><span><AlertCircle size={18} /></span><div><small>À régulariser</small><strong>{dashboard?.a_regulariser ?? 0}</strong></div></article>
            </section>

            {resultat && (
              <section className="candidate-card candidate-result-card">
                <div className="candidate-card-heading">
                  <div><CheckCircle2 size={19} /><h2>Mon résultat publié</h2></div>
                  <span className={`candidate-status status-${resultat.sens.toLowerCase()}`}>{resultat.sens}</span>
                </div>
                <dl className="candidate-modal-summary">
                  <div><dt>Session</dt><dd>{resultat.session}</dd></div>
                  <div><dt>Référence</dt><dd>{resultat.numero_candidature}</dd></div>
                  <div><dt>Filière</dt><dd>{resultat.filiere}</dd></div>
                  <div><dt>Mention</dt><dd>{resultat.mention ?? "—"}</dd></div>
                  <div><dt>Rang</dt><dd>{resultat.rang ?? "—"}</dd></div>
                  <div><dt>Décision</dt><dd>{resultat.motif ?? "—"}</dd></div>
                </dl>
              </section>
            )}

            <div className="candidate-grid">
              <section className="candidate-card" id="candidate-create">
                <div className="candidate-card-heading"><div><UserRound size={19} /><h2>Créer une candidature</h2></div></div>
                <form className="candidate-form" onSubmit={createCandidature}>
                  <label>Session d’admission
                    <select value={sessionId} onChange={(event) => setSessionId(event.target.value)} required>
                      <option value="">Sélectionner</option>
                      {references?.sessions.map((session) => (
                        <option key={session.id_session} value={session.id_session}>{session.libelle} — {session.annee_academique}</option>
                      ))}
                    </select>
                  </label>
                  <label>Filière
                    <select value={filiereId} onChange={(event) => setFiliereId(event.target.value)} required>
                      <option value="">Sélectionner</option>
                      {references?.filieres.map((filiere) => (
                        <option key={filiere.id_filiere} value={filiere.id_filiere}>{filiere.libelle}</option>
                      ))}
                    </select>
                  </label>
                  <button className="candidate-primary" type="submit" disabled={busy}>Créer le dossier</button>
                </form>
              </section>

              <section className="candidate-card">
                <div className="candidate-card-heading"><div><Upload size={19} /><h2>Compléter le dossier</h2></div></div>
                <form className="candidate-form" onSubmit={uploadPiece}>
                  <label>Candidature
                    <select value={selectedId} onChange={(event) => setSelectedId(event.target.value)} required>
                      <option value="">Sélectionner</option>
                      {candidatures.map((candidature) => (
                        <option key={candidature.id_candidature} value={candidature.id_candidature}>{candidature.numero_candidature}</option>
                      ))}
                    </select>
                  </label>
                  <label>Pièce
                    <select value={pieceType} onChange={(event) => setPieceType(event.target.value)}>
                      <option value="PHOTO_IDENTITE">Photo d’identité</option>
                      <option value="ACTE_NAISSANCE">Acte de naissance</option>
                      <option value="ATTESTATION_TERMINALE">Attestation terminale</option>
                      <option value="RELEVE_BAC">Relevé du Bac</option>
                      <option value="DIPLOME_BAC">Diplôme du Bac</option>
                    </select>
                  </label>
                  <div className="piece-upload-field">
                    <span>Fichier justificatif</span>
                    <div
                      className={`piece-dropzone ${isDragging ? "dragging" : ""}`}
                      onDragEnter={(event) => {
                        event.preventDefault();
                        setIsDragging(true);
                      }}
                      onDragOver={(event) => event.preventDefault()}
                      onDragLeave={() => setIsDragging(false)}
                      onDrop={handleDrop}
                    >
                      <Upload size={23} />
                      <strong>{pieceFile ? pieceFile.name : "Glissez-déposez votre fichier ici"}</strong>
                      {pieceFile ? (
                        <small>
                          {pieceFile.name.split(".").pop()?.toUpperCase()} · {(pieceFile.size / 1024).toFixed(1)} Ko
                          <button type="button" onClick={() => setPieceFile(null)}>Retirer</button>
                        </small>
                      ) : (
                        <small>PDF, JPG ou PNG · 5 Mo maximum</small>
                      )}
                      <label className="piece-file-button">
                        Choisir un fichier
                        <input
                          type="file"
                          accept=".pdf,.jpg,.jpeg,.png"
                          onChange={(event) => {
                            const file = event.target.files?.[0];
                            if (file) validatePieceFile(file);
                          }}
                        />
                      </label>
                    </div>
                  </div>
                  <button className="candidate-secondary" type="submit" disabled={busy}>Téléverser la pièce</button>
                </form>
              </section>
            </div>

            <section className="candidate-card candidate-table-card">
              <div className="candidate-card-heading">
                <div><ClipboardList size={19} /><h2>Mes candidatures</h2></div>
              </div>
              {candidatures.length === 0 ? (
                <div className="candidate-empty">Aucune candidature enregistrée.</div>
              ) : (
                <div className="candidate-table-wrap">
                  <table className="candidate-table">
                    <thead><tr><th>Numéro</th><th>Session</th><th>Filière</th><th>Statut</th><th>Pièces</th><th>Action</th></tr></thead>
                    <tbody>{candidatures.map((candidature) => (
                      <tr key={candidature.id_candidature}>
                        <td><strong>{candidature.numero_candidature}</strong></td>
                        <td>{candidature.session}</td>
                        <td>{candidature.filiere}</td>
                        <td><span className={`candidate-status status-${candidature.etat_workflow.toLowerCase()}`}>{candidature.etat_workflow}</span></td>
                        <td>{candidature.nombre_pieces ?? 0}</td>
                        <td>
                          {candidature.etat_workflow === "A_CORRIGER" ? (
                            <button type="button" className="candidate-modal-trigger" onClick={() => void openRegularization(candidature)}>
                              Régulariser
                            </button>
                          ) : (
                            <span>—</span>
                          )}
                        </td>
                      </tr>
                    ))}</tbody>
                  </table>
                </div>
              )}
            </section>

            {candidatures.length > 0 && (
              <section className="candidate-card">
                <div className="candidate-card-heading"><div><CheckCircle2 size={19} /><h2>Soumettre le dossier</h2></div></div>
                <form className="candidate-form candidate-submit-form" onSubmit={submitCandidature}>
                  <label>Candidature
                    <select value={selectedId} onChange={(event) => setSelectedId(event.target.value)} required>
                      <option value="">Sélectionner</option>
                      {candidatures.filter((item) => item.etat_workflow === "BROUILLON").map((candidature) => (
                        <option key={candidature.id_candidature} value={candidature.id_candidature}>{candidature.numero_candidature}</option>
                      ))}
                    </select>
                  </label>
                  <label>Centre de dépôt
                    <select value={centerId} onChange={(event) => setCenterId(event.target.value)} required>
                      <option value="">Sélectionner</option>
                      {references?.centres.map((center) => (
                        <option key={center.id_centre} value={center.id_centre}>{center.libelle}</option>
                      ))}
                    </select>
                  </label>
                  <button className="candidate-primary" type="submit" disabled={busy}>Confirmer la soumission</button>
                </form>
              </section>
            )}
          </>
        )}
      </div>
      {regularization && (
        <div className="candidate-modal-backdrop" role="presentation" onMouseDown={(event) => {
          if (event.target === event.currentTarget) setRegularization(null);
        }}>
          <section className="candidate-modal" role="dialog" aria-modal="true" aria-labelledby="regularization-title">
            <div className="candidate-modal-header">
              <div>
                <span className="candidate-kicker">RÉGULARISATION DU DOSSIER</span>
                <h2 id="regularization-title">{regularization.numero_candidature}</h2>
              </div>
              <button type="button" onClick={() => setRegularization(null)}>Fermer</button>
            </div>
            <div className="candidate-modal-body">
              <dl className="candidate-modal-summary">
                <div><dt>Session</dt><dd>{regularization.session}</dd></div>
                <div><dt>Filière</dt><dd>{regularization.filiere}</dd></div>
                <div><dt>Statut</dt><dd>{regularization.etat_workflow}</dd></div>
              </dl>
              <h3>Pièces à corriger</h3>
              {(regularization.pieces ?? []).filter((piece) => piece.statut_validite === "NON_CONFORME").length === 0 ? (
                <div className="candidate-empty compact">Aucune pièce non conforme n’est actuellement identifiée.</div>
              ) : (
                <div className="regularization-piece-list">
                  {(regularization.pieces ?? []).filter((piece) => piece.statut_validite === "NON_CONFORME").map((piece) => (
                    <article key={piece.id_piece}>
                      <div>
                        <strong>{piece.type}</strong>
                        <span>{piece.nom_original}</span>
                      </div>
                      <p>{piece.motif_non_conformite || "Motif de régularisation non renseigné."}</p>
                      <button type="button" onClick={() => {
                        setSelectedId(String(regularization.id_candidature));
                        setPieceType(piece.type);
                        setPieceFile(null);
                        setRegularization({ ...regularization, pieces: (regularization.pieces ?? []).map((entry) =>
                          entry.id_piece === piece.id_piece
                            ? entry
                            : entry
                        ) });
                      }}>Préparer le remplacement</button>
                    </article>
                  ))}
                </div>
              )}
              <h3>Remplacement de la pièce</h3>
              <div
                className={`piece-dropzone ${isDragging ? "dragging" : ""}`}
                onDragEnter={(event) => {
                  event.preventDefault();
                  setIsDragging(true);
                }}
                onDragOver={(event) => event.preventDefault()}
                onDragLeave={() => setIsDragging(false)}
                onDrop={handleDrop}
              >
                <Upload size={21} />
                <strong>{pieceFile ? pieceFile.name : "Glissez-déposez la pièce corrigée"}</strong>
                {pieceFile && (
                  <small>{pieceFile.name.split(".").pop()?.toUpperCase()} · {(pieceFile.size / 1024).toFixed(1)} Ko</small>
                )}
                <label className="piece-file-button">
                  Choisir un fichier
                  <input
                    type="file"
                    accept=".pdf,.jpg,.jpeg,.png"
                    onChange={(event) => {
                      const file = event.target.files?.[0];
                      if (file) validatePieceFile(file);
                    }}
                  />
                </label>
              </div>
              <div className="regularization-modal-actions">
                <button type="button" className="candidate-primary" disabled={busy || !pieceFile} onClick={() => void uploadPiece(new Event("submit") as unknown as FormEvent)}>
                  Enregistrer les corrections
                </button>
                <button type="button" className="candidate-secondary" disabled={busy} onClick={() => setRegularization(null)}>
                  Fermer
                </button>
              </div>
            </div>
          </section>
        </div>
      )}
    </main>
  );
}
