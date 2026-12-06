import { useEffect, useState, type FormEvent } from "react";
import { useNavigate } from "react-router-dom";
import { AlertCircle, Building2, GraduationCap, LogOut, Plus, Search, Users } from "lucide-react";
import { getCsrfToken, postAuth } from "../../iam/services/authService";
import { candidatureGet, candidaturePost } from "../services/candidatureService";

type Dashboard = {
  total: number;
  brouillons: number;
  soumis: number;
  a_regulariser: number;
  derniers_depots: Array<Record<string, unknown>>;
};

export function AgentCentreSpacePage() {
  const navigate = useNavigate();
  const [dashboard, setDashboard] = useState<Dashboard | null>(null);
  const [references, setReferences] = useState<{ sessions: Array<Record<string, unknown>>; filieres: Array<Record<string, unknown>> } | null>(null);
  const [candidatures, setCandidatures] = useState<Array<Record<string, unknown>>>([]);
  const [search, setSearch] = useState("");
  const [searchResults, setSearchResults] = useState<Array<Record<string, unknown>>>([]);
  const [searching, setSearching] = useState(false);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [success, setSuccess] = useState("");
  const [form, setForm] = useState({
    nom: "", prenom: "", email: "", telephone: "", sexe: "MASCULIN",
    date_naissance: "", lieu_naissance: "", serie_bac: "C",
    statut_scolaire: "TITULAIRE_BAC", id_session: "", id_filiere: "",
  });

  async function load() {
    setLoading(true);
    setError("");
    try {
      const [dashboardResult, listResult, referenceResult] = await Promise.all([
        candidatureGet<Dashboard>("/agent-centre/dashboard"),
        candidatureGet<{ candidatures: Array<Record<string, unknown>> }>("/agent-centre/candidatures"),
        candidatureGet<{ sessions: Array<Record<string, unknown>>; filieres: Array<Record<string, unknown>> }>("/agent-centre/referentiels"),
      ]);
      setDashboard(dashboardResult.data ?? null);
      setCandidatures(listResult.data?.candidatures ?? []);
      setReferences(referenceResult.data ?? null);
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Impossible de charger l’espace agent.");
    } finally {
      setLoading(false);
    }
  }

  useEffect(() => {
    void Promise.resolve().then(() => load());
  }, []);

  async function searchCandidates(event: FormEvent) {
    event.preventDefault();
    await runSearch(search);
  }

  async function runSearch(value: string) {
    if (!value.trim()) {
      setSearchResults([]);
      return;
    }
    setSearching(true);
    try {
      const result = await candidatureGet<{ candidats: Array<Record<string, unknown>> }>(
        "/agent-centre/candidats/rechercher",
        { search: value.trim() }
      );
      setSearchResults(result.data?.candidats ?? []);
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Recherche impossible.");
    } finally {
      setSearching(false);
    }
  }

  useEffect(() => {
    const timeout = window.setTimeout(() => {
      if (search.trim()) void runSearch(search);
    }, 350);
    return () => window.clearTimeout(timeout);
  }, [search]);

  async function registerCandidate(event: FormEvent) {
    event.preventDefault();
    setBusy(true);
    setError("");
    setSuccess("");
    try {
      await candidaturePost("/candidatures/enregistrer-au-centre", {
        ...form,
        id_session: Number(form.id_session),
        id_filiere: Number(form.id_filiere),
      });
      setSuccess("La candidature physique a été enregistrée.");
      setForm({
        nom: "", prenom: "", email: "", telephone: "", sexe: "MASCULIN",
        date_naissance: "", lieu_naissance: "", serie_bac: "C",
        statut_scolaire: "TITULAIRE_BAC", id_session: "", id_filiere: "",
      });
      await load();
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Enregistrement impossible.");
    } finally {
      setBusy(false);
    }
  }

  async function logout() {
    try {
      const csrfToken = await getCsrfToken();
      await postAuth("/auth/logout", csrfToken, {});
    } finally {
      navigate("/connexion", { replace: true });
      window.location.replace("/connexion");
    }
  }

  return (
    <main className="agent-workspace">
      <header className="candidate-topbar">
        <button className="candidate-brand" type="button" onClick={() => navigate("/")}>
          <GraduationCap size={25} /><span><strong>FST-UCC</strong><small>Espace agent de centre</small></span>
        </button>
        <button className="candidate-logout" type="button" onClick={() => void logout()}>
          <LogOut size={17} /> Déconnexion
        </button>
      </header>
      <div className="candidate-content">
        <section className="candidate-heading">
          <div><span className="candidate-kicker">GESTION DU CENTRE DE COLLECTE</span><h1>Tableau de bord</h1><p>Enregistrement physique et suivi des dossiers du centre.</p></div>
        </section>
        {error && <p className="candidate-alert error" role="alert"><AlertCircle size={18} /> {error}</p>}
        {success && <p className="candidate-alert success" role="status">{success}</p>}
        {loading ? <div className="candidate-loading">Chargement du centre…</div> : (
          <>
            <section className="candidate-stats">
              <article><span><Building2 size={18} /></span><div><small>Dépôts du centre</small><strong>{dashboard?.total ?? 0}</strong></div></article>
              <article><span><Users size={18} /></span><div><small>Brouillons</small><strong>{dashboard?.brouillons ?? 0}</strong></div></article>
              <article><span><Plus size={18} /></span><div><small>Soumis</small><strong>{dashboard?.soumis ?? 0}</strong></div></article>
              <article><span><AlertCircle size={18} /></span><div><small>À régulariser</small><strong>{dashboard?.a_regulariser ?? 0}</strong></div></article>
            </section>

            <div className="candidate-grid">
              <section className="candidate-card">
                <div className="candidate-card-heading"><div><Search size={19} /><h2>Rechercher un candidat</h2></div></div>
                <form className="candidate-form" onSubmit={searchCandidates}>
                  <label>Nom, identifiant ou e-mail
                    <input value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Nom, référence, dossier, filière ou statut" />
                  </label>
                  <button className="candidate-secondary" type="submit">Rechercher</button>
                </form>
                {searching && <div className="candidate-loading compact">Recherche en cours…</div>}
                {!searching && search.trim() && searchResults.length === 0 && <div className="candidate-empty compact">Aucun dossier trouvé dans ce centre.</div>}
                {searchResults.length > 0 && <div className="agent-search-results">{searchResults.map((result) => (
                  <article key={String(result.id_candidature)}><strong>{String(result.numero_candidature)} — {String(result.nom)} {String(result.prenom)}</strong><small>{String(result.filiere)} · {String(result.session)} · {String(result.etat_workflow)}</small></article>
                ))}</div>}
              </section>

              <section className="candidate-card">
                <div className="candidate-card-heading"><div><Plus size={19} /><h2>Enregistrer une candidature</h2></div></div>
                <form className="candidate-form agent-register-form" onSubmit={registerCandidate}>
                  <label>Nom<input value={form.nom} onChange={(event) => setForm({ ...form, nom: event.target.value })} required /></label>
                  <label>Prénom<input value={form.prenom} onChange={(event) => setForm({ ...form, prenom: event.target.value })} required /></label>
                  <label>E-mail<input type="email" value={form.email} onChange={(event) => setForm({ ...form, email: event.target.value })} required /></label>
                  <label>Téléphone<input value={form.telephone} onChange={(event) => setForm({ ...form, telephone: event.target.value })} /></label>
                  <label>Sexe<select value={form.sexe} onChange={(event) => setForm({ ...form, sexe: event.target.value })}><option value="MASCULIN">Masculin</option><option value="FEMININ">Féminin</option></select></label>
                  <label>Date de naissance<input type="date" value={form.date_naissance} onChange={(event) => setForm({ ...form, date_naissance: event.target.value })} required /></label>
                  <label>Lieu de naissance<input value={form.lieu_naissance} onChange={(event) => setForm({ ...form, lieu_naissance: event.target.value })} required /></label>
                  <label>Série du Bac<select value={form.serie_bac} onChange={(event) => setForm({ ...form, serie_bac: event.target.value })}>{["C","D","E","F","S","H"].map((series) => <option key={series} value={series}>{series}</option>)}</select></label>
                  <label>Statut<select value={form.statut_scolaire} onChange={(event) => setForm({ ...form, statut_scolaire: event.target.value })}><option value="TITULAIRE_BAC">Titulaire du Bac</option><option value="ELEVE_TERMINALE">Élève en Terminale</option></select></label>
                  <label>Session<select value={form.id_session} onChange={(event) => setForm({ ...form, id_session: event.target.value })} required><option value="">Sélectionner</option>{references?.sessions.map((session) => <option key={String(session.id_session)} value={String(session.id_session)}>{String(session.libelle)}</option>)}</select></label>
                  <label>Filière<select value={form.id_filiere} onChange={(event) => setForm({ ...form, id_filiere: event.target.value })} required><option value="">Sélectionner</option>{references?.filieres.map((filiere) => <option key={String(filiere.id_filiere)} value={String(filiere.id_filiere)}>{String(filiere.libelle)}</option>)}</select></label>
                  <button className="candidate-primary" type="submit" disabled={busy}>Enregistrer au centre</button>
                </form>
              </section>
            </div>

            <section className="candidate-card candidate-table-card">
              <div className="candidate-card-heading"><div><Building2 size={19} /><h2>Candidatures du centre</h2></div></div>
              {candidatures.length === 0 ? <div className="candidate-empty">Aucun dossier enregistré dans ce centre.</div> : (
                <div className="candidate-table-wrap"><table className="candidate-table"><thead><tr><th>Numéro</th><th>Candidat</th><th>Filière</th><th>Statut</th><th>Dépôt</th></tr></thead><tbody>{candidatures.map((row) => (
                  <tr key={String(row.id_candidature)}><td><strong>{String(row.numero_candidature)}</strong></td><td>{String(row.nom)} {String(row.prenom)}</td><td>{String(row.filiere)}</td><td><span className="candidate-status">{String(row.etat_workflow)}</span></td><td>{String(row.mode_depot)}</td></tr>
                ))}</tbody></table></div>
              )}
            </section>
          </>
        )}
      </div>
    </main>
  );
}
