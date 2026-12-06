import { useCallback, useEffect, useState, type FormEvent } from "react";
import { useNavigate } from "react-router-dom";
import { AlertCircle, ArrowRightLeft, CheckCircle2, ClipboardCheck, Search, ShieldCheck } from "lucide-react";
import { getCsrfToken, postAuth } from "../../iam/services/authService";
import { candidatureGet } from "../../candidature/services/candidatureService";

type Dossier = {
  id_candidature: number;
  numero_candidature: string;
  numero_dossier: string;
  date_creation: string;
  etat_workflow: string;
  nom: string;
  prenom: string;
  email: string;
  filiere: string;
  session: string;
  id_centre: number;
  pieces?: Array<{
    id_piece: number;
    type: string;
    nom_original: string;
    statut_validite: string;
    motif_non_conformite?: string;
  }>;
  historique_instruction?: Array<Record<string, unknown>>;
  historique_etats?: Array<{
    ancien_etat: string | null;
    nouvel_etat: string;
    motif: string | null;
    date_transition: string;
  }>;
  [key: string]: unknown;
};

function useDossiers() {
  const [dossiers, setDossiers] = useState<Dossier[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [search, setSearch] = useState("");
  const [status, setStatus] = useState("");

  const load = useCallback(async () => {
    setLoading(true);
    setError("");
    try {
      const result = await candidatureGet<{ dossiers: Dossier[] }>("/p3/dossiers", {
        search,
        statut: status,
      });
      setDossiers(result.data?.dossiers ?? []);
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Impossible de charger les dossiers.");
    } finally {
      setLoading(false);
    }
  }, [search, status]);

  useEffect(() => {
    const timeout = window.setTimeout(() => {
      void Promise.resolve().then(() => load());
    }, 350);
    return () => window.clearTimeout(timeout);
  }, [load]);

  return { dossiers, loading, error, search, setSearch, status, setStatus, reload: load };
}

async function p3Post<T>(endpoint: string, body: Record<string, unknown>) {
  const csrfToken = await getCsrfToken();
  return postAuth<T>(endpoint, csrfToken, body);
}

export function SecretaryVerificationPage() {
  const navigate = useNavigate();
  const { dossiers, loading, error, search, setSearch, status, setStatus, reload } = useDossiers();
  const [selected, setSelected] = useState<Dossier | null>(null);
  const [message, setMessage] = useState("");
  const [busy, setBusy] = useState(false);
  const [completeness, setCompleteness] = useState<{
    complet: boolean;
    pieces_manquantes: string[];
  } | null>(null);

  async function openDetail(id: number) {
    setBusy(true);
    setMessage("");
    try {
      const result = await candidatureGet<{ dossier: Dossier }>("/p3/dossiers/detail", {
        id_candidature: id,
      });
      setSelected(result.data?.dossier ?? null);
      setCompleteness(null);
    } catch (cause) {
      setMessage(cause instanceof Error ? cause.message : "Impossible d’ouvrir le dossier.");
    } finally {
      setBusy(false);
    }
  }

  async function checkCompleteness() {
    if (!selected) return;
    setBusy(true);
    setMessage("");
    try {
      const result = await candidatureGet<{
        complet: boolean;
        pieces_manquantes: string[];
      }>("/p3/dossiers/completude", {
        id_candidature: selected.id_candidature,
      });
      setCompleteness(result.data ?? null);
      setMessage(result.data?.complet
        ? "Le dossier contient toutes les pièces obligatoires."
        : "Des pièces obligatoires sont manquantes.");
    } catch (cause) {
      setMessage(cause instanceof Error ? cause.message : "Contrôle de complétude impossible.");
    } finally {
      setBusy(false);
    }
  }

  async function startInstruction() {
    if (!selected) return;
    setBusy(true);
    setMessage("");
    try {
      await p3Post("/p3/instruction/start", { id_candidature: selected.id_candidature });
      setMessage("Instruction commencée.");
      await openDetail(selected.id_candidature);
      await reload();
    } catch (cause) {
      setMessage(cause instanceof Error ? cause.message : "Impossible de commencer l’instruction.");
    } finally {
      setBusy(false);
    }
  }

  async function controlPiece(pieceId: number, pieceStatus: "CONFORME" | "NON_CONFORME") {
    if (!selected) return;
    const motif = pieceStatus === "NON_CONFORME"
      ? window.prompt("Motif de non-conformité")
      : null;
    if (pieceStatus === "NON_CONFORME" && !motif?.trim()) return;
    setBusy(true);
    setMessage("");
    try {
      await p3Post("/p3/pieces/control", { id_piece: pieceId, statut: pieceStatus, motif });
      setMessage("Contrôle de pièce enregistré.");
      await openDetail(selected.id_candidature);
    } catch (cause) {
      setMessage(cause instanceof Error ? cause.message : "Impossible d’enregistrer le contrôle.");
    } finally {
      setBusy(false);
    }
  }

  async function controlProfile(eligible: boolean) {
    if (!selected) return;
    const motif = !eligible ? window.prompt("Justification du profil non éligible") : "";
    if (!eligible && !motif?.trim()) return;
    setBusy(true);
    try {
      await p3Post("/p3/profil/control", {
        id_candidature: selected.id_candidature,
        eligible,
        motif,
      });
      setMessage("Contrôle d’éligibilité du profil enregistré.");
      await openDetail(selected.id_candidature);
    } catch (cause) {
      setMessage(cause instanceof Error ? cause.message : "Impossible d’enregistrer le contrôle.");
    } finally {
      setBusy(false);
    }
  }

  async function correction(event: FormEvent) {
    event.preventDefault();
    if (!selected) return;
    const motif = window.prompt("Motifs et observations de régularisation");
    if (!motif?.trim()) return;
    setBusy(true);
    try {
      await p3Post("/p3/correction", {
        id_candidature: selected.id_candidature,
        motif,
        delai_jours: 15,
      });
      setMessage("Demande de correction enregistrée.");
      await openDetail(selected.id_candidature);
      await reload();
    } catch (cause) {
      setMessage(cause instanceof Error ? cause.message : "Impossible d’émettre la correction.");
    } finally {
      setBusy(false);
    }
  }

  async function reject() {
    if (!selected) return;
    const motif = window.prompt("Motif explicite du rejet");
    if (!motif?.trim()) return;
    setBusy(true);
    try {
      await p3Post("/p3/rejet", { id_candidature: selected.id_candidature, motif });
      setMessage("Candidature rejetée.");
      await openDetail(selected.id_candidature);
      await reload();
    } catch (cause) {
      setMessage(cause instanceof Error ? cause.message : "Impossible d’enregistrer le rejet.");
    } finally {
      setBusy(false);
    }
  }

  async function eligible() {
    if (!selected) return;
    setBusy(true);
    try {
      await p3Post("/p3/eligible", {
        id_candidature: selected.id_candidature,
        motif: "Contrôles de complétude, conformité et éligibilité satisfaits.",
      });
      setMessage("Dossier déclaré éligible.");
      await openDetail(selected.id_candidature);
      await reload();
    } catch (cause) {
      setMessage(cause instanceof Error ? cause.message : "Impossible de déclarer le dossier éligible.");
    } finally {
      setBusy(false);
    }
  }

  return (
    <main className="p3-page">
      <header className="p3-heading">
        <div>
          <span>SECRÉTARIAT ACADÉMIQUE · P3</span>
          <h1>Instruction des dossiers</h1>
          <p>Complétude, conformité des pièces et éligibilité du profil.</p>
        </div>
        <button type="button" onClick={() => navigate("/")}><ShieldCheck size={17} /> Accueil</button>
      </header>

      <section className="p3-toolbar">
        <label><Search size={16} /><input value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Référence, nom, filière…" /></label>
        <select value={status} onChange={(event) => setStatus(event.target.value)} aria-label="Filtrer par statut">
          <option value="">Tous les statuts</option>
          <option value="SOUMIS">Soumis</option>
          <option value="EN_VERIFICATION">En vérification</option>
          <option value="A_CORRIGER">À régulariser</option>
          <option value="ELIGIBLE">Éligible</option>
          <option value="REJETE">Rejeté</option>
        </select>
      </section>

      {(error || message) && (
        <p className={`candidate-alert ${error ? "error" : "success"}`}>
          {error ? <AlertCircle size={18} /> : <CheckCircle2 size={18} />} {error || message}
        </p>
      )}

      {loading ? <div className="candidate-loading">Chargement des dossiers…</div> : dossiers.length === 0 ? (
        <div className="candidate-empty">Aucun dossier à instruire dans votre périmètre.</div>
      ) : (
        <section className="p3-layout">
          <div className="p3-table-card">
            <table className="candidate-table">
              <thead><tr><th>Référence</th><th>Candidat</th><th>Filière</th><th>Statut</th><th>Action</th></tr></thead>
              <tbody>{dossiers.map((dossier) => (
                <tr key={dossier.id_candidature}>
                  <td><strong>{dossier.numero_candidature}</strong></td>
                  <td>{dossier.nom} {dossier.prenom}</td>
                  <td>{dossier.filiere}</td>
                  <td><span className="candidate-status">{dossier.etat_workflow}</span></td>
                  <td><button type="button" className="candidate-modal-trigger" onClick={() => void openDetail(dossier.id_candidature)}>Ouvrir</button></td>
                </tr>
              ))}</tbody>
            </table>
          </div>

          {selected && (
            <aside className="p3-detail">
              <div className="p3-detail-heading">
                <div><span>Dossier {selected.numero_dossier}</span><h2>{selected.numero_candidature}</h2></div>
                <button type="button" onClick={() => setSelected(null)}>Fermer</button>
              </div>
              <div className="p3-detail-meta">
                <span>{selected.nom} {selected.prenom}</span>
                <span>{selected.filiere}</span>
                <strong>{selected.etat_workflow}</strong>
              </div>
              <div className="p3-actions">
                <button type="button" onClick={() => void startInstruction()} disabled={busy}><ClipboardCheck size={16} /> Commencer l’instruction</button>
                <button type="button" onClick={() => void checkCompleteness()} disabled={busy}>Contrôler la complétude</button>
              </div>
              {completeness && (
                <p className={`candidate-alert ${completeness.complet ? "success" : "error"}`}>
                  {completeness.complet
                    ? "Toutes les pièces obligatoires sont présentes."
                    : `Pièces manquantes : ${completeness.pieces_manquantes.join(", ")}`}
                </p>
              )}
              <h3>Pièces justificatives</h3>
              <div className="p3-piece-list">
                {(selected.pieces ?? []).map((piece) => (
                  <article key={piece.id_piece}>
                    <div><strong>{piece.type}</strong><span>{piece.nom_original}</span></div>
                    <span className={`candidate-status status-${piece.statut_validite.toLowerCase()}`}>{piece.statut_validite}</span>
                    {piece.motif_non_conformite && <small>{piece.motif_non_conformite}</small>}
                    <div className="p3-piece-actions">
                      <button type="button" onClick={() => window.open(`/api/p3/pieces/download?id_piece=${piece.id_piece}`, "_blank")}>Consulter</button>
                      <button type="button" onClick={() => void controlPiece(piece.id_piece, "CONFORME")} disabled={busy}>Conforme</button>
                      <button type="button" className="danger" onClick={() => void controlPiece(piece.id_piece, "NON_CONFORME")} disabled={busy}>Non conforme</button>
                    </div>
                  </article>
                ))}
              </div>
              <h3>Décisions</h3>
              <div className="p3-actions p3-actions-grid">
                <button type="button" onClick={() => void controlProfile(true)} disabled={busy}>Profil éligible</button>
                <button type="button" onClick={() => void controlProfile(false)} disabled={busy}>Profil non éligible</button>
                <button type="button" onClick={(event) => void correction(event)} disabled={busy}>Demander une correction</button>
                <button type="button" className="danger" onClick={() => void reject()} disabled={busy}>Rejeter motivé</button>
                <button type="button" className="success" onClick={() => void eligible()} disabled={busy}>Déclarer éligible</button>
              </div>
              <h3>Historique des états</h3>
              {(selected.historique_etats ?? []).length === 0 ? (
                <p className="candidate-empty compact">Aucune transition enregistrée.</p>
              ) : (
                <ol className="p3-state-history">
                  {(selected.historique_etats ?? []).map((entry, index) => (
                    <li key={`${entry.date_transition}-${index}`}>
                      <strong>{entry.ancien_etat ?? "Création"} → {entry.nouvel_etat}</strong>
                      <time>{entry.date_transition}</time>
                      {entry.motif && <p>{entry.motif}</p>}
                    </li>
                  ))}
                </ol>
              )}
            </aside>
          )}
        </section>
      )}
    </main>
  );
}

export function AdministrativeVerificationPage() {
  const navigate = useNavigate();
  const { dossiers, loading, error, search, setSearch, status, setStatus, reload } = useDossiers();
  const [selected, setSelected] = useState<Dossier | null>(null);
  const [centers, setCenters] = useState<Array<{ id_centre: number; libelle: string }>>([]);
  const [destination, setDestination] = useState("");
  const [message, setMessage] = useState("");

  useEffect(() => {
    void candidatureGet<{ centres: Array<{ id_centre: number; libelle: string }> }>("/p3/centres")
      .then((result) => setCenters(result.data?.centres ?? []))
      .catch(() => setCenters([]));
  }, []);

  async function openDetail(id: number) {
    try {
      const result = await candidatureGet<{ dossier: Dossier }>("/p3/dossiers/detail", {
        id_candidature: id,
      });
      setSelected(result.data?.dossier ?? null);
    } catch (cause) {
      setMessage(cause instanceof Error ? cause.message : "Impossible d’ouvrir le dossier.");
    }
  }

  async function transfer() {
    if (!selected || !destination) return;
    const motif = window.prompt("Justification du transfert") ?? "";
    try {
      await p3Post("/p3/transfert", {
        id_candidature: selected.id_candidature,
        id_centre_destination: Number(destination),
        motif,
      });
      setMessage("Dossier transféré.");
      setSelected(null);
      await reload();
    } catch (cause) {
      setMessage(cause instanceof Error ? cause.message : "Transfert impossible.");
    }
  }

  return (
    <main className="p3-page">
      <header className="p3-heading">
        <div><span>AGENT ADMINISTRATIF · P3</span><h1>Dossiers à instruire</h1><p>Suivi du périmètre de votre centre et transferts autorisés.</p></div>
        <button type="button" onClick={() => navigate("/")}><ShieldCheck size={17} /> Accueil</button>
      </header>
      <section className="p3-toolbar">
        <label><Search size={16} /><input value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Référence, dossier, candidat…" /></label>
        <select value={status} onChange={(event) => setStatus(event.target.value)}><option value="">Tous les statuts</option><option value="SOUMIS">Soumis</option><option value="EN_VERIFICATION">En vérification</option><option value="A_CORRIGER">À régulariser</option><option value="ELIGIBLE">Éligible</option></select>
      </section>
      {(error || message) && <p className={`candidate-alert ${error ? "error" : "success"}`}><AlertCircle size={18} /> {error || message}</p>}
      {loading ? <div className="candidate-loading">Chargement des dossiers…</div> : dossiers.length === 0 ? (
        <div className="candidate-empty">Aucun dossier reçu dans votre centre.</div>
      ) : (
        <section className="p3-layout">
          <div className="p3-table-card">
            <table className="candidate-table"><thead><tr><th>Référence</th><th>Candidat</th><th>Filière</th><th>Statut</th><th>Action</th></tr></thead><tbody>{dossiers.map((dossier) => (
              <tr key={dossier.id_candidature}><td><strong>{dossier.numero_candidature}</strong></td><td>{dossier.nom} {dossier.prenom}</td><td>{dossier.filiere}</td><td><span className="candidate-status">{dossier.etat_workflow}</span></td><td><button type="button" className="candidate-modal-trigger" onClick={() => void openDetail(dossier.id_candidature)}>Consulter</button></td></tr>
            ))}</tbody></table>
          </div>
          {selected && (
            <aside className="p3-detail">
              <div className="p3-detail-heading"><div><span>Dossier</span><h2>{selected.numero_candidature}</h2></div><button type="button" onClick={() => setSelected(null)}>Fermer</button></div>
              <div className="p3-detail-meta"><span>{selected.nom} {selected.prenom}</span><span>{selected.filiere}</span><strong>{selected.etat_workflow}</strong></div>
              <h3>Transférer vers un autre centre</h3>
              <div className="p3-transfer">
                <select value={destination} onChange={(event) => setDestination(event.target.value)}><option value="">Sélectionner un centre</option>{centers.filter((center) => center.id_centre !== selected.id_centre).map((center) => <option key={center.id_centre} value={center.id_centre}>{center.libelle}</option>)}</select>
                <button type="button" onClick={() => void transfer()}><ArrowRightLeft size={16} /> Confirmer le transfert</button>
              </div>
            </aside>
          )}
        </section>
      )}
    </main>
  );
}
