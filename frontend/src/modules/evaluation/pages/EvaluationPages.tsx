import { useCallback, useEffect, useState } from "react";
import { useNavigate } from "react-router-dom";
import { AlertCircle, CheckCircle2, ClipboardCheck, Search, ShieldCheck } from "lucide-react";
import { getCsrfToken, postAuth } from "../../iam/services/authService";
import { candidatureGet } from "../../candidature/services/candidatureService";

type Copy = {
  id_copie: number;
  numero_anonymat: string;
  id_matiere: number;
  statut_correction: string;
  valeur?: number | null;
  bareme?: number | null;
};

async function p5Post<T>(endpoint: string, body: Record<string, unknown>) {
  const csrfToken = await getCsrfToken();
  return postAuth<T>(endpoint, csrfToken, body);
}

export function SecretaryEvaluationPage() {
  const navigate = useNavigate();
  const [sessions, setSessions] = useState<Array<{ id_session: number; libelle: string }>>([]);
  const [sessionId, setSessionId] = useState("");
  const [coherence, setCoherence] = useState<Record<string, unknown> | null>(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState("");
  const [success, setSuccess] = useState("");

  useEffect(() => {
    void Promise.resolve().then(async () => {
      try {
        const result = await candidatureGet<{ sessions: Array<{ id_session: number; libelle: string }> }>("/p4/sessions");
        setSessions(result.data?.sessions ?? []);
      } catch (cause) {
        setError(cause instanceof Error ? cause.message : "Impossible de charger les sessions.");
      }
    });
  }, []);

  async function generate() {
    if (!sessionId) return;
    setLoading(true);
    setError("");
    setSuccess("");
    try {
      const result = await p5Post<{ nombre: number }>("/p5/anonymats/generate", {
        id_session: Number(sessionId),
      });
      setSuccess(`${result.data?.nombre ?? 0} numéro(s) d’anonymat généré(s).`);
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Impossible de générer les anonymats.");
    } finally {
      setLoading(false);
    }
  }

  async function check() {
    if (!sessionId) return;
    setLoading(true);
    setError("");
    try {
      const result = await candidatureGet<Record<string, unknown>>("/p5/coherence", {
        id_session: Number(sessionId),
      });
      setCoherence(result.data ?? null);
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Impossible de contrôler les notes.");
    } finally {
      setLoading(false);
    }
  }

  async function consolidate() {
    if (!sessionId) return;
    setLoading(true);
    setError("");
    setSuccess("");
    try {
      await p5Post("/p5/consolidate", { id_session: Number(sessionId) });
      setSuccess("Résultats consolidés.");
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Impossible de consolider les résultats.");
    } finally {
      setLoading(false);
    }
  }

  const anomalies = Array.isArray(coherence?.anomalies)
    ? coherence.anomalies as Array<Record<string, unknown>>
    : [];

  return (
    <main className="p5-page">
      <header className="p5-heading">
        <div><span>ÉVALUATION ANONYMISÉE · P5</span><h1>Administration des évaluations</h1><p>Génération, contrôle et consolidation sans exposition au correcteur.</p></div>
        <button type="button" onClick={() => navigate("/")}><ShieldCheck size={17} /> Accueil</button>
      </header>

      <section className="p5-toolbar">
        <select value={sessionId} onChange={(event) => setSessionId(event.target.value)} aria-label="Sélectionner une session">
          <option value="">Sélectionner une session</option>
          {sessions.map((session) => <option key={session.id_session} value={session.id_session}>{session.libelle}</option>)}
        </select>
        <button type="button" className="candidate-primary" disabled={!sessionId || loading} onClick={() => void generate()}>Générer les anonymats</button>
        <button type="button" className="candidate-secondary" disabled={!sessionId || loading} onClick={() => void check()}>Contrôler les notes</button>
        <button type="button" className="candidate-secondary" disabled={!sessionId || loading} onClick={() => void consolidate()}>Consolider</button>
      </section>

      {(error || success) && <p className={`candidate-alert ${error ? "error" : "success"}`}>{error ? <AlertCircle size={18} /> : <CheckCircle2 size={18} />} {error || success}</p>}

      {coherence && (
        <section className="p5-coherence">
          <article><span>Copies</span><strong>{String(coherence.nombre_copies ?? 0)}</strong></article>
          <article><span>Notes</span><strong>{String(coherence.nombre_notes ?? 0)}</strong></article>
          <article><span>Anomalies</span><strong>{anomalies.length}</strong></article>
          {anomalies.length > 0 && (
            <div className="p5-anomalies">
              {anomalies.map((anomaly, index) => (
                <p key={`${String(anomaly.numero_anonymat)}-${index}`}><strong>{String(anomaly.numero_anonymat)}</strong> · {String(anomaly.type)}</p>
              ))}
            </div>
          )}
        </section>
      )}
    </main>
  );
}

export function CorrectorEvaluationPage() {
  const navigate = useNavigate();
  const [copies, setCopies] = useState<Copy[]>([]);
  const [search, setSearch] = useState("");
  const [selected, setSelected] = useState<Copy | null>(null);
  const [value, setValue] = useState("");
  const [scale, setScale] = useState("20");
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [success, setSuccess] = useState("");

  const load = useCallback(async () => {
    setLoading(true);
    setError("");
    try {
      const result = await candidatureGet<{ copies: Copy[] }>("/p5/copies", search ? { search } : {});
      setCopies(result.data?.copies ?? []);
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Impossible de charger les copies.");
    } finally {
      setLoading(false);
    }
  }, [search]);

  useEffect(() => {
    const timeout = window.setTimeout(() => {
      void Promise.resolve().then(() => load());
    }, 350);
    return () => window.clearTimeout(timeout);
  }, [load]);

  async function saveNote() {
    if (!selected) return;
    setError("");
    setSuccess("");
    try {
      await p5Post("/p5/notes", {
        numero_anonymat: selected.numero_anonymat,
        valeur: Number(value),
        bareme: Number(scale),
      });
      setSuccess(`Note enregistrée pour ${selected.numero_anonymat}.`);
      await load();
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Impossible d’enregistrer la note.");
    }
  }

  return (
    <main className="p5-page p5-corrector">
      <header className="p5-heading">
        <div><span>CORRECTION ANONYME · P5</span><h1>Copies à corriger</h1><p>Aucune identité candidat n’est accessible dans cet espace.</p></div>
        <button type="button" onClick={() => navigate("/")}><ShieldCheck size={17} /> Accueil</button>
      </header>

      <section className="p5-toolbar">
        <label><Search size={16} /><input value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Rechercher par numéro d’anonymat" /></label>
      </section>

      {(error || success) && <p className={`candidate-alert ${error ? "error" : "success"}`}>{error ? <AlertCircle size={18} /> : <CheckCircle2 size={18} />} {error || success}</p>}

      {loading ? <div className="candidate-loading">Chargement des copies anonymisées…</div> : copies.length === 0 ? (
        <div className="candidate-empty">Aucune copie attribuée ou aucune copie ne correspond à cette recherche.</div>
      ) : (
        <section className="p5-layout">
          <div className="p5-copies">
            {copies.map((copy) => (
              <button type="button" key={copy.id_copie} className={selected?.id_copie === copy.id_copie ? "active" : ""} onClick={() => setSelected(copy)}>
                <ClipboardCheck size={19} />
                <span><strong>{copy.numero_anonymat}</strong><small>{copy.statut_correction}</small></span>
              </button>
            ))}
          </div>

          {selected && (
            <aside className="p5-note-card">
              <span>Copie {selected.numero_anonymat}</span>
              <h2>Numéro d’anonymat</h2>
              <p>Le correcteur ne reçoit aucune identité nominative.</p>
              <label>Note
                <input type="number" min="0" step="0.25" value={value} onChange={(event) => setValue(event.target.value)} />
              </label>
              <label>Barème
                <input type="number" min="0.25" step="0.25" value={scale} onChange={(event) => setScale(event.target.value)} />
              </label>
              <button type="button" className="candidate-primary" onClick={() => void saveNote()} disabled={!value}>Enregistrer la note</button>
            </aside>
          )}
        </section>
      )}
    </main>
  );
}
