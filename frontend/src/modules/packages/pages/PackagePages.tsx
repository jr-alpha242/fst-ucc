import { useCallback, useEffect, useState, type FormEvent } from "react";
import { AlertCircle, CheckCircle2 } from "lucide-react";
import { getCsrfToken, postAuth, getAuth } from "../../iam/services/authService";
import { notifications } from "../../../shared/toast";

export function DeliberationPage() {
  const [sessionId, setSessionId] = useState("");
  const [threshold, setThreshold] = useState("");
  const [casLimites, setCasLimites] = useState<Array<Record<string, unknown>>>([]);
  const [provisional, setProvisional] = useState<Array<Record<string, unknown>>>([]);
  const [deliberationId, setDeliberationId] = useState("");
  const [candidateId, setCandidateId] = useState("");
  const [oldSens, setOldSens] = useState("LISTE_ATTENTE");
  const [newSens, setNewSens] = useState("ADMIS");
  const [motif, setMotif] = useState("");
  const [error, setError] = useState("");
  const [success, setSuccess] = useState("");

  async function setThresholdValue() {
    setError("");
    setSuccess("");
    try {
      const csrfToken = await getCsrfToken();
      await postAuth("/p6/seuil", csrfToken, {
        id_session: Number(sessionId),
        seuil: Number(threshold),
      });
      setSuccess("Seuil de réussite enregistré.");
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Impossible d’enregistrer le seuil.");
    }
  }

  async function loadCases() {
    setError("");
    try {
      const result = await getAuth<{ cas_limites: Array<Record<string, unknown>> }>("/p6/cas-limites", {
        id_session: Number(sessionId),
      });
      setCasLimites(result.data?.cas_limites ?? []);
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Impossible de charger les cas limites.");
    }
  }

  async function loadProvisional() {
    setError("");
    try {
      const result = await getAuth<{ candidats: Array<Record<string, unknown>> }>(
        "/p6/liste-provisoire",
        { id_session: Number(sessionId) }
      );
      setProvisional(result.data?.candidats ?? []);
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Impossible de charger la liste provisoire.");
    }
  }

  async function arbitrate() {
    setError("");
    setSuccess("");
    try {
      const csrfToken = await getCsrfToken();
      await postAuth("/p6/arbitrage", csrfToken, {
        id_deliberation: Number(deliberationId),
        id_candidature: Number(candidateId),
        ancien_sens: oldSens,
        nouveau_sens: newSens,
        motif,
      });
      setSuccess("Arbitrage enregistré.");
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Impossible d’enregistrer l’arbitrage.");
    }
  }

  async function closeDeliberation() {
    setError("");
    setSuccess("");
    try {
      const csrfToken = await getCsrfToken();
      await postAuth("/p6/cloture", csrfToken, {
        id_session: Number(sessionId),
      });
      setSuccess("Délibération clôturée et levée d’anonymat exécutée.");
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Impossible de clôturer.");
    }
  }

  async function produceDecisions() {
    setError("");
    setSuccess("");
    try {
      const csrfToken = await getCsrfToken();
      await postAuth("/p6/decisions", csrfToken, {
        id_session: Number(sessionId),
        id_deliberation: Number(deliberationId),
      });
      setSuccess("Décisions produites.");
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Impossible de produire les décisions.");
    }
  }

  return (
    <main className="package-page">
      <header className="package-heading"><div><span>DÉLIBÉRATION · P6</span><h1>Délibération</h1><p>Seuil, arbitrages, clôture et décisions</p></div></header>
      {error && <p className="candidate-alert error"><AlertCircle size={18} /> {error}</p>}
      {success && <p className="candidate-alert success"><CheckCircle2 size={18} /> {success}</p>}
      <section className="candidate-card package-form">
        <label>Identifiant de session<input type="number" value={sessionId} onChange={(event) => setSessionId(event.target.value)} /></label>
        <label>Seuil de réussite<input type="number" step="0.25" value={threshold} onChange={(event) => setThreshold(event.target.value)} /></label>
        <button type="button" className="candidate-primary" onClick={() => void setThresholdValue()}>Fixer le seuil</button>
        <button type="button" className="candidate-secondary" onClick={() => void loadProvisional()}>Établir la liste provisoire</button>
        <button type="button" className="candidate-secondary" onClick={() => void loadCases()}>Voir les cas limites</button>
      </section>
      {provisional.length > 0 && (
        <section className="candidate-card package-table">
          <h2>Liste provisoire des candidats éligibles</h2>
          <table className="candidate-table"><thead><tr><th>Candidat</th><th>Référence</th><th>Filière</th><th>État</th></tr></thead><tbody>{provisional.map((row) => <tr key={String(row.id_candidature)}><td>{String(row.nom)} {String(row.prenom)}</td><td>{String(row.numero_candidature)}</td><td>{String(row.filiere)}</td><td>{String(row.etat_workflow)}</td></tr>)}</tbody></table>
        </section>
      )}
      {casLimites.length > 0 && (
        <section className="candidate-card package-table">
          <table className="candidate-table"><thead><tr><th>Candidat</th><th>Référence</th><th>Filière</th></tr></thead><tbody>{casLimites.map((row) => <tr key={String(row.id_candidature)}><td>{String(row.nom)} {String(row.prenom)}</td><td>{String(row.numero_candidature)}</td><td>{String(row.filiere)}</td></tr>)}</tbody></table>
        </section>
      )}
      <section className="candidate-card package-form">
        <label>Délibération<input type="number" value={deliberationId} onChange={(event) => setDeliberationId(event.target.value)} /></label>
        <label>Candidat<input type="number" value={candidateId} onChange={(event) => setCandidateId(event.target.value)} /></label>
        <label>Ancien sens<select value={oldSens} onChange={(event) => setOldSens(event.target.value)}><option>ADMIS</option><option>NON_ADMIS</option><option>LISTE_ATTENTE</option></select></label>
        <label>Nouveau sens<select value={newSens} onChange={(event) => setNewSens(event.target.value)}><option>ADMIS</option><option>NON_ADMIS</option><option>LISTE_ATTENTE</option></select></label>
        <label>Motif<input value={motif} onChange={(event) => setMotif(event.target.value)} /></label>
        <button type="button" className="candidate-secondary" onClick={() => void arbitrate()}>Enregistrer l’arbitrage</button>
        <button type="button" className="candidate-secondary" onClick={() => void produceDecisions()}>Produire les décisions</button>
        <button type="button" className="candidate-primary" onClick={() => void closeDeliberation()}>Clôturer la délibération</button>
      </section>
    </main>
  );
}

export function PublicationPage() {
  const [sessionId, setSessionId] = useState("");
  const [datePublication, setDatePublication] = useState("");
  const [error, setError] = useState("");
  const [success, setSuccess] = useState("");

  async function post(endpoint: string, body: Record<string, unknown>) {
    setError("");
    setSuccess("");
    try {
      const csrfToken = await getCsrfToken();
      await postAuth(endpoint, csrfToken, body);
      setSuccess("Opération de publication effectuée.");
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Opération impossible.");
    }
  }

  return (
    <main className="package-page">
      <header className="package-heading"><div><span>PUBLICATION · P7</span><h1>Publication des résultats</h1><p>Production, programmation et publication</p></div></header>
      {error && <p className="candidate-alert error"><AlertCircle size={18} /> {error}</p>}
      {success && <p className="candidate-alert success"><CheckCircle2 size={18} /> {success}</p>}
      <section className="candidate-card package-form">
        <label>Identifiant de session<input type="number" value={sessionId} onChange={(event) => setSessionId(event.target.value)} /></label>
        <label>Date de publication<input type="datetime-local" value={datePublication} onChange={(event) => setDatePublication(event.target.value)} /></label>
        <button type="button" className="candidate-secondary" onClick={() => void post("/p7/resultats/produire",{ id_session:Number(sessionId) })}>Produire les résultats</button>
        <button type="button" className="candidate-secondary" onClick={() => void post("/p7/publication/programmer",{ id_session:Number(sessionId), date_publication:datePublication.replace("T"," ")+":00" })}>Programmer</button>
        <button type="button" className="candidate-primary" onClick={() => void post("/p7/publication",{ id_session:Number(sessionId) })}>Publier les résultats</button>
      </section>
    </main>
  );
}

export function ParametragePage() {
  type Center = {
    id_centre: number;
    code: string;
    libelle: string;
    localisation: string | null;
    type_centre: string;
  };
  type Series = { code: string; libelle: string; eligible: number };
  const [parametres, setParametres] = useState<Record<string, unknown> | null>(null);
  const [error, setError] = useState("");
  const [success, setSuccess] = useState("");
  const [libelle, setLibelle] = useState("");
  const [annee, setAnnee] = useState("");
  const [debut, setDebut] = useState("");
  const [limite, setLimite] = useState("");
  const [test, setTest] = useState("");
  const [seuil, setSeuil] = useState("");
  const [delay, setDelay] = useState("15");
  const [centers, setCenters] = useState<Center[]>([]);
  const [series, setSeries] = useState<string[]>([]);
  const [centerForm, setCenterForm] = useState({
    id_centre: "",
    code: "",
    libelle: "",
    localisation: "",
    type_centre: "COLLECTE",
  });

  useEffect(() => {
    void Promise.resolve().then(async () => {
      try {
        const response = await getAuth<{
          centres: Center[];
          series_bac: Series[];
          delai_regularisation_jours: number;
        }>("/p8/parametrage");
        setParametres(response.data ?? null);
        setDelay(String(response.data?.delai_regularisation_jours ?? 15));
        setCenters(response.data?.centres ?? []);
        setSeries((response.data?.series_bac ?? [])
          .filter((entry) => Number(entry.eligible) === 1)
          .map((entry) => entry.code));
      } catch (cause) {
        setError(cause instanceof Error ? cause.message : "Impossible de charger les paramètres.");
      }
    });
  }, []);

  async function updateDelay() {
    try {
      const csrfToken = await getCsrfToken();
      await postAuth("/p8/delai", csrfToken, { delai_jours:Number(delay) });
      setSuccess("Délai de régularisation mis à jour.");
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Impossible de mettre à jour le délai.");
    }
  }

  async function createSession() {
    try {
      const csrfToken = await getCsrfToken();
      await postAuth("/p8/sessions", csrfToken, {
        libelle,
        annee_academique:annee,
        date_debut_depot:debut,
        date_limite_depot:limite,
        date_test:test,
        seuil_reussite:seuil ? Number(seuil) : null,
      });
      setSuccess("Session créée.");
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Impossible de créer la session.");
    }
  }

  async function saveSeries() {
    setError("");
    try {
      const csrfToken = await getCsrfToken();
      await postAuth("/p8/series", csrfToken, { series });
      setSuccess("Séries éligibles mises à jour.");
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Impossible de mettre à jour les séries.");
    }
  }

  async function saveCenter() {
    setError("");
    setSuccess("");
    try {
      const csrfToken = await getCsrfToken();
      await postAuth("/p8/centres", csrfToken, {
        ...centerForm,
        id_centre: centerForm.id_centre ? Number(centerForm.id_centre) : undefined,
      });
      const response = await getAuth<{ centres: Center[] }>("/p8/parametrage");
      setCenters(response.data?.centres ?? []);
      setCenterForm({
        id_centre: "",
        code: "",
        libelle: "",
        localisation: "",
        type_centre: "COLLECTE",
      });
      setSuccess("Centre enregistré.");
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Impossible d’enregistrer le centre.");
    }
  }

  async function deleteCenter(id: number) {
    if (!window.confirm("Supprimer ce centre de collecte ?")) return;
    setError("");
    setSuccess("");
    try {
      const csrfToken = await getCsrfToken();
      await postAuth("/p8/centres/supprimer", csrfToken, { id_centre: id });
      setCenters((current) => current.filter((center) => center.id_centre !== id));
      setSuccess("Centre supprimé.");
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Impossible de supprimer le centre.");
    }
  }

  return (
    <main className="package-page">
      <header className="package-heading"><div><span>PARAMÉTRAGE · P8</span><h1>Paramétrage et référentiels</h1><p>Sessions, centres, séries officielles et délais</p></div></header>
      {error && <p className="candidate-alert error"><AlertCircle size={18} /> {error}</p>}
      {success && <p className="candidate-alert success"><CheckCircle2 size={18} /> {success}</p>}
      <section className="candidate-card package-form">
        <label>Libellé<input value={libelle} onChange={(event) => setLibelle(event.target.value)} /></label>
        <label>Année académique<input value={annee} onChange={(event) => setAnnee(event.target.value)} placeholder="2026-2027" /></label>
        <label>Début des dépôts<input type="date" value={debut} onChange={(event) => setDebut(event.target.value)} /></label>
        <label>Limite des dépôts<input type="date" value={limite} onChange={(event) => setLimite(event.target.value)} /></label>
        <label>Date du test<input type="date" value={test} onChange={(event) => setTest(event.target.value)} /></label>
        <label>Seuil initial<input type="number" step="0.25" value={seuil} onChange={(event) => setSeuil(event.target.value)} /></label>
        <button type="button" className="candidate-primary" onClick={() => void createSession()}>Créer la session</button>
      </section>
      <section className="candidate-card package-form">
        <label>Délai de régularisation (jours)<input type="number" min="1" max="90" value={delay} onChange={(event) => setDelay(event.target.value)} /></label>
        <button type="button" className="candidate-secondary" onClick={() => void updateDelay()}>Mettre à jour le délai</button>
      </section>
      {parametres && (
        <section className="candidate-card package-table">
          <h2>Séries de Bac éligibles</h2>
          <div className="package-form">
            {["C", "D", "E", "F", "S", "H"].map((code) => (
              <label key={code} className="package-checkbox">
                <input
                  type="checkbox"
                  checked={series.includes(code)}
                  onChange={(event) => setSeries((current) => event.target.checked
                    ? [...current, code]
                    : current.filter((entry) => entry !== code))}
                />
                Série {code}
              </label>
            ))}
            <button type="button" className="candidate-secondary" onClick={() => void saveSeries()}>Enregistrer les séries</button>
          </div>
        </section>
      )}
      <section className="candidate-card">
        <h2>Centres de collecte</h2>
        <div className="package-form">
          <label>Code<input value={centerForm.code} onChange={(event) => setCenterForm({ ...centerForm, code: event.target.value })} maxLength={20} required /></label>
          <label>Libellé<input value={centerForm.libelle} onChange={(event) => setCenterForm({ ...centerForm, libelle: event.target.value })} maxLength={150} required /></label>
          <label>Localisation<input value={centerForm.localisation} onChange={(event) => setCenterForm({ ...centerForm, localisation: event.target.value })} maxLength={150} /></label>
          <label>Type de centre<input value={centerForm.type_centre} onChange={(event) => setCenterForm({ ...centerForm, type_centre: event.target.value })} maxLength={50} required /></label>
          <button type="button" className="candidate-primary" onClick={() => void saveCenter()}>
            {centerForm.id_centre ? "Mettre à jour le centre" : "Créer le centre"}
          </button>
          {centerForm.id_centre && <button type="button" className="candidate-secondary" onClick={() => setCenterForm({ id_centre: "", code: "", libelle: "", localisation: "", type_centre: "COLLECTE" })}>Annuler</button>}
        </div>
        <div className="package-table">
          <table className="candidate-table">
            <thead><tr><th>Code</th><th>Centre</th><th>Localisation</th><th>Type</th><th>Actions</th></tr></thead>
            <tbody>{centers.map((center) => (
              <tr key={center.id_centre}>
                <td>{center.code}</td><td>{center.libelle}</td><td>{center.localisation ?? "—"}</td><td>{center.type_centre}</td>
                <td>
                  <button type="button" className="candidate-modal-trigger" onClick={() => setCenterForm({
                    id_centre: String(center.id_centre),
                    code: center.code,
                    libelle: center.libelle,
                    localisation: center.localisation ?? "",
                    type_centre: center.type_centre,
                  })}>Modifier</button>
                  <button type="button" className="candidate-modal-trigger danger" onClick={() => void deleteCenter(center.id_centre)}>Supprimer</button>
                </td>
              </tr>
            ))}</tbody>
          </table>
        </div>
      </section>
    </main>
  );
}

export function WorkflowPage() {
  const [candidateId, setCandidateId] = useState("");
  const [history, setHistory] = useState<Array<{
    ancien_etat: string | null;
    nouvel_etat: string;
    motif: string | null;
    date_transition: string;
  }>>([]);
  const [error, setError] = useState("");
  const [success, setSuccess] = useState("");

  async function loadHistory() {
    setError("");
    try {
      const response = await getAuth<{ historique: typeof history }>("/p9/historique", {
        id_candidature: Number(candidateId),
      });
      setHistory(response.data?.historique ?? []);
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Impossible de charger l’historique.");
    }
  }

  async function executeExpirations() {
    setError("");
    setSuccess("");
    try {
      const csrfToken = await getCsrfToken();
      const response = await postAuth<{ nombre: number }>(
        "/p9/expirer-regularisations",
        csrfToken,
        {}
      );
      setSuccess(`${response.data?.nombre ?? 0} transition(s) d’expiration exécutée(s).`);
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Impossible d’exécuter les transitions automatiques.");
    }
  }

  return (
    <main className="package-page">
      <header className="package-heading"><div><span>WORKFLOW · P9</span><h1>Transitions et historique</h1><p>Historique des états et expiration des délais de régularisation.</p></div></header>
      {error && <p className="candidate-alert error"><AlertCircle size={18} /> {error}</p>}
      {success && <p className="candidate-alert success"><CheckCircle2 size={18} /> {success}</p>}
      <section className="candidate-card package-form">
        <label>Identifiant de candidature<input type="number" min="1" value={candidateId} onChange={(event) => setCandidateId(event.target.value)} /></label>
        <button type="button" className="candidate-secondary" disabled={!candidateId} onClick={() => void loadHistory()}>Consulter l’historique</button>
        <button type="button" className="candidate-primary" onClick={() => void executeExpirations()}>Exécuter les transitions automatiques échues</button>
      </section>
      {candidateId && (
        <section className="candidate-card package-table">
          <h2>Historique de la candidature</h2>
          {history.length === 0 ? <div className="candidate-empty compact">Aucune transition enregistrée.</div> : (
            <table className="candidate-table">
              <thead><tr><th>Date</th><th>État précédent</th><th>Nouvel état</th><th>Motif</th></tr></thead>
              <tbody>{history.map((entry, index) => (
                <tr key={`${entry.date_transition}-${index}`}>
                  <td>{entry.date_transition}</td><td>{entry.ancien_etat ?? "Création"}</td><td><span className="candidate-status">{entry.nouvel_etat}</span></td><td>{entry.motif ?? "—"}</td>
                </tr>
              ))}</tbody>
            </table>
          )}
        </section>
      )}
    </main>
  );
}

export function NotificationPage() {
  type NotificationRecord = Record<string, unknown>;
  type Template = {
    id_modele: number;
    code: string;
    libelle: string;
    objet: string;
    contenu: string;
    actif: number;
  };
  const [notifications, setNotifications] = useState<NotificationRecord[]>([]);
  const [templates, setTemplates] = useState<Template[]>([]);
  const [error, setError] = useState("");
  const [success, setSuccess] = useState("");
  const [recipient, setRecipient] = useState("");
  const [templateCode, setTemplateCode] = useState("");
  const [variables, setVariables] = useState<Record<string, string>>({});
  const [templateForm, setTemplateForm] = useState({
    code: "",
    libelle: "",
    objet: "",
    contenu: "",
  });

  const selectedTemplate = templates.find((template) => template.code === templateCode);
  const templateVariables = selectedTemplate
    ? Array.from(new Set(
      Array.from(
        `${selectedTemplate.objet}\n${selectedTemplate.contenu}`.matchAll(/\{\{([a-zA-Z0-9_]+)\}\}/g),
        (match) => match[1]
      )
    ))
    : [];

  const load = useCallback(async () => {
    const [notificationResponse, templateResponse] = await Promise.all([
      getAuth<{ notifications: NotificationRecord[] }>("/p11/notifications"),
      getAuth<{ modeles: Template[] }>("/p11/modeles"),
    ]);
    setNotifications(notificationResponse.data?.notifications ?? []);
    setTemplates(templateResponse.data?.modeles ?? []);
  }, []);

  useEffect(() => {
    void Promise.resolve().then(async () => {
      try {
        await load();
      } catch (cause) {
        setError(cause instanceof Error ? cause.message : "Impossible de charger les notifications.");
      }
    });
  }, [load]);

  async function sendFromTemplate(event: FormEvent) {
    event.preventDefault();
    setError("");
    setSuccess("");
    try {
      const csrfToken = await getCsrfToken();
      await postAuth("/p11/notifications", csrfToken, {
        destinataire: recipient,
        type_notification: "MANUELLE",
        modele: templateCode,
        variables,
      });
      setSuccess("Notification envoyée.");
      await load();
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Impossible d’envoyer la notification.");
    }
  }

  async function saveTemplate(event: FormEvent) {
    event.preventDefault();
    setError("");
    setSuccess("");
    try {
      const csrfToken = await getCsrfToken();
      await postAuth("/p11/modeles", csrfToken, templateForm);
      setSuccess("Modèle de message enregistré.");
      setTemplateForm({ code: "", libelle: "", objet: "", contenu: "" });
      await load();
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Impossible d’enregistrer le modèle.");
    }
  }

  async function retry(id: number) {
    setError("");
    setSuccess("");
    try {
      const csrfToken = await getCsrfToken();
      await postAuth("/p11/notifications/retry", csrfToken, { id_notification:id });
      setSuccess("Nouvelle tentative effectuée.");
      await load();
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Impossible de renvoyer.");
    }
  }
  return (
    <main className="package-page">
      <header className="package-heading"><div><span>NOTIFICATIONS</span><h1>Historique des e-mails</h1><p>Suivi des envois Brevo et des échecs</p></div></header>
      {error && <p className="candidate-alert error"><AlertCircle size={18} /> {error}</p>}
      {success && <p className="candidate-alert success"><CheckCircle2 size={18} /> {success}</p>}
      <section className="candidate-card package-form">
        <h2>Composer à partir d’un modèle</h2>
        <form className="package-form" onSubmit={(event) => void sendFromTemplate(event)}>
          <label>Modèle
            <select value={templateCode} onChange={(event) => {
              const nextCode = event.target.value;
              setTemplateCode(nextCode);
              setVariables({});
            }} required>
              <option value="">Sélectionner un modèle</option>
              {templates.filter((template) => Number(template.actif) === 1).map((template) => (
                <option key={template.id_modele} value={template.code}>{template.libelle}</option>
              ))}
            </select>
          </label>
          <label>Destinataire<input type="email" value={recipient} onChange={(event) => setRecipient(event.target.value)} required /></label>
          {templateVariables.map((key) => (
            <label key={key}>{key}
              <input value={variables[key] ?? ""} onChange={(event) => setVariables((current) => ({ ...current, [key]: event.target.value }))} required />
            </label>
          ))}
          {selectedTemplate && <p className="package-template-preview"><strong>{selectedTemplate.objet}</strong><br />{selectedTemplate.contenu}</p>}
          <button type="submit" className="candidate-primary" disabled={!selectedTemplate}>Envoyer la notification</button>
        </form>
      </section>
      <section className="candidate-card package-form">
        <h2>Créer ou modifier un modèle</h2>
        <form className="package-form" onSubmit={(event) => void saveTemplate(event)}>
          <label>Code<input value={templateForm.code} onChange={(event) => setTemplateForm({ ...templateForm, code: event.target.value })} required /></label>
          <label>Libellé<input value={templateForm.libelle} onChange={(event) => setTemplateForm({ ...templateForm, libelle: event.target.value })} required /></label>
          <label>Objet<input value={templateForm.objet} onChange={(event) => setTemplateForm({ ...templateForm, objet: event.target.value })} required /></label>
          <label>Contenu<textarea value={templateForm.contenu} onChange={(event) => setTemplateForm({ ...templateForm, contenu: event.target.value })} required /></label>
          <button type="submit" className="candidate-secondary">Enregistrer le modèle</button>
        </form>
        {templates.length > 0 && (
          <div className="package-table">
            <table className="candidate-table"><thead><tr><th>Code</th><th>Libellé</th><th>Objet</th><th>Actions</th></tr></thead><tbody>{templates.map((template) => (
              <tr key={template.id_modele}>
                <td>{template.code}</td><td>{template.libelle}</td><td>{template.objet}</td>
                <td><button type="button" className="candidate-modal-trigger" onClick={() => setTemplateForm({
                  code: template.code,
                  libelle: template.libelle,
                  objet: template.objet,
                  contenu: template.contenu,
                })}>Modifier</button></td>
              </tr>
            ))}</tbody></table>
          </div>
        )}
      </section>
      <section className="candidate-card package-table">
        <h2>Envois et échecs</h2>
        {notifications.length === 0 ? <div className="candidate-empty">Aucune notification enregistrée.</div> : (
          <table className="candidate-table"><thead><tr><th>Destinataire</th><th>Type</th><th>Statut</th><th>Tentatives</th><th>Action</th></tr></thead><tbody>{notifications.map((entry) => <tr key={String(entry.id_notification)}><td>{String(entry.destinataire)}</td><td>{String(entry.type_notification)}</td><td>{String(entry.statut)}</td><td>{String(entry.tentatives)}</td><td>{entry.statut==="ECHEC" ? <button type="button" className="candidate-modal-trigger" onClick={() => void retry(Number(entry.id_notification))}>Renvoyer</button> : "—"}</td></tr>)}</tbody></table>
        )}
      </section>
    </main>
  );
}

export function InteropPage() {
  const [error, setError] = useState("");
  const [success, setSuccess] = useState("");
  const [form, setForm] = useState({ identifiant: "", secret: "", systeme: "" });
  const [accesses, setAccesses] = useState<Array<Record<string, unknown>>>([]);
  const [sessionId, setSessionId] = useState("");
  const [results, setResults] = useState<Array<Record<string, unknown>>>([]);
  const [resultsError, setResultsError] = useState("");

  useEffect(() => {
    void Promise.resolve().then(async () => {
      try {
        const response = await getAuth<{ acces: Array<Record<string, unknown>> }>("/p12/acces");
        setAccesses(response.data?.acces ?? []);
      } catch (cause) {
        setError(cause instanceof Error ? cause.message : "Impossible de charger les accès.");
      }
    });
  }, []);

  async function createAccess() {
    setError("");
    setSuccess("");
    try {
      const csrfToken = await getCsrfToken();
      await postAuth("/p12/acces", csrfToken, form);
      setSuccess("Accès d’intégration créé.");
      setForm({ identifiant: "", secret: "", systeme: "" });
      const response = await getAuth<{ acces: Array<Record<string, unknown>> }>("/p12/acces");
      setAccesses(response.data?.acces ?? []);
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Création impossible.");
    }
  }

  async function revoke(id: number) {
    setError("");
    setSuccess("");
    try {
      const csrfToken = await getCsrfToken();
      await postAuth("/p12/acces/revoquer", csrfToken, { id_acces:id });
      setSuccess("Accès révoqué.");
      const response = await getAuth<{ acces: Array<Record<string, unknown>> }>("/p12/acces");
      setAccesses(response.data?.acces ?? []);
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Révocation impossible.");
    }
  }

  async function loadPublishedResults() {
    setResultsError("");
    try {
      const response = await getAuth<{ resultats: Array<Record<string, unknown>> }>(
        "/p12/resultats-publies",
        { id_session: Number(sessionId) }
      );
      const nextResults = response.data?.resultats ?? [];
      setResults(nextResults);
      if (nextResults.length === 0) {
        notifications.info("Aucun résultat publié pour cette session.");
      }
    } catch (cause) {
      setResultsError(cause instanceof Error ? cause.message : "Impossible de charger les résultats publiés.");
    }
  }

  function exportPublishedResults() {
    if (!sessionId) return;
    window.location.assign(`/api/p12/export?id_session=${encodeURIComponent(sessionId)}`);
  }

  return (
    <main className="package-page">
      <header className="package-heading"><div><span>INTEROPÉRABILITÉ</span><h1>Accès externes</h1><p>Administration des systèmes autorisés</p></div></header>
      {error && <p className="candidate-alert error"><AlertCircle size={18} /> {error}</p>}
      {success && <p className="candidate-alert success"><CheckCircle2 size={18} /> {success}</p>}
      <section className="candidate-card package-form">
        <h2>Résultats publiés via l’API</h2>
        <label>Identifiant de session<input type="number" min="1" value={sessionId} onChange={(event) => setSessionId(event.target.value)} /></label>
        <div className="package-actions">
          <button type="button" className="candidate-secondary" disabled={!sessionId} onClick={() => void loadPublishedResults()}>Consulter les résultats</button>
          <button type="button" className="candidate-primary" disabled={!sessionId} onClick={exportPublishedResults}>Télécharger l’export JSON</button>
        </div>
        {resultsError && <p className="candidate-alert error"><AlertCircle size={18} /> {resultsError}</p>}
        {results.length > 0 && (
          <div className="package-table">
            <table className="candidate-table"><thead><tr><th>Décision</th><th>Date</th><th>Motif</th></tr></thead><tbody>{results.map((row, index) => (
              <tr key={`${String(row.date_decision)}-${index}`}><td>{String(row.sens)}</td><td>{String(row.date_decision)}</td><td>{String(row.motif)}</td></tr>
            ))}</tbody></table>
          </div>
        )}
      </section>
      <section className="candidate-card package-form">
        <label>Identifiant<input value={form.identifiant} onChange={(event) => setForm({ ...form, identifiant: event.target.value })} /></label>
        <label>Secret<input type="password" value={form.secret} onChange={(event) => setForm({ ...form, secret: event.target.value })} /></label>
        <label>Système<input value={form.systeme} onChange={(event) => setForm({ ...form, systeme: event.target.value })} /></label>
        <button type="button" className="candidate-primary" onClick={() => void createAccess()}>Créer l’accès</button>
      </section>
      {accesses.length > 0 && (
        <section className="candidate-card package-table">
          <table className="candidate-table"><thead><tr><th>Système</th><th>Identifiant</th><th>Actif</th><th>Action</th></tr></thead><tbody>{accesses.map((entry) => <tr key={String(entry.id_acces)}><td>{String(entry.systeme)}</td><td>{String(entry.identifiant)}</td><td>{entry.actif===1?"Actif":"Révoqué"}</td><td>{entry.actif===1 ? <button type="button" className="candidate-modal-trigger" onClick={() => void revoke(Number(entry.id_acces))}>Révoquer</button> : "—"}</td></tr>)}</tbody></table>
        </section>
      )}
    </main>
  );
}
