import { useEffect, useState, type FormEvent } from "react";
import { useNavigate } from "react-router-dom";
import { AlertCircle, Building2, CalendarDays, Download, GraduationCap, Search, Users } from "lucide-react";
import { getCsrfToken, postAuth } from "../../iam/services/authService";
import { candidatureGet } from "../../candidature/services/candidatureService";
import { notifications } from "../../../shared/toast";

type Session = {
  id_session: number;
  libelle: string;
  annee_academique: string;
  date_test: string;
};

type Eligible = {
  id_candidature: number;
  numero_candidature: string;
  nom: string;
  prenom: string;
  filiere: string;
  id_dossier: number;
};

type Room = {
  id_salle: number;
  code: string;
  libelle: string;
  localisation: string;
  capacite: number;
  places_occupees: number;
  places_disponibles: number;
};

async function p4Post<T>(endpoint: string, body: Record<string, unknown>) {
  const csrfToken = await getCsrfToken();
  return postAuth<T>(endpoint, csrfToken, body);
}

export function SecretaryConvocationPage() {
  const navigate = useNavigate();
  const [sessions, setSessions] = useState<Session[]>([]);
  const [sessionId, setSessionId] = useState("");
  const [eligible, setEligible] = useState<Eligible[]>([]);
  const [rooms, setRooms] = useState<Room[]>([]);
  const [roomId, setRoomId] = useState("");
  const [search, setSearch] = useState("");
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [success, setSuccess] = useState("");
  const [editingRoomId, setEditingRoomId] = useState("");
  const [roomForm, setRoomForm] = useState({
    code: "",
    libelle: "",
    localisation: "",
    capacite: "",
  });

  useEffect(() => {
    void Promise.resolve().then(async () => {
      setLoading(true);
      try {
        const result = await candidatureGet<{ sessions: Session[] }>("/p4/sessions");
        setSessions(result.data?.sessions ?? []);
      } catch (cause) {
        setError(cause instanceof Error ? cause.message : "Impossible de charger les sessions.");
      } finally {
        setLoading(false);
      }
    });
  }, []);

  useEffect(() => {
    if (!sessionId) {
      void Promise.resolve().then(() => {
        setEligible([]);
        setRooms([]);
      });
      return;
    }
    void Promise.resolve().then(async () => {
      setBusy(true);
      setError("");
      try {
        const [eligibleResult, roomsResult] = await Promise.all([
          candidatureGet<{ candidats: Eligible[] }>("/p4/eligible", { id_session: Number(sessionId) }),
          candidatureGet<{ salles: Room[] }>("/p4/salles", { id_session: Number(sessionId) }),
        ]);
        setEligible(eligibleResult.data?.candidats ?? []);
        setRooms(roomsResult.data?.salles ?? []);
      } catch (cause) {
        setError(cause instanceof Error ? cause.message : "Impossible de charger la session.");
      } finally {
        setBusy(false);
      }
    });
  }, [sessionId]);

  async function assign(candidate: Eligible) {
    if (!sessionId || !roomId) {
      setError("Sélectionnez une salle avant l’attribution.");
      notifications.warning("Sélectionnez une session et une salle avant l’attribution.");
      return;
    }
    const selectedRoom = rooms.find((room) => String(room.id_salle) === roomId);
    if (selectedRoom && selectedRoom.places_disponibles <= 0) {
      setError("La salle sélectionnée est complète.");
      notifications.warning("La capacité de cette salle est atteinte.");
      return;
    }
    setBusy(true);
    setError("");
    setSuccess("");
    try {
      await p4Post("/p4/table", {
        id_session: Number(sessionId),
        id_candidature: candidate.id_candidature,
        id_salle: Number(roomId),
      });
      setSuccess(`Numéro de table attribué à ${candidate.prenom} ${candidate.nom}.`);
      const result = await candidatureGet<{ salles: Room[] }>("/p4/salles", {
        id_session: Number(sessionId),
      });
      setRooms(result.data?.salles ?? []);
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Impossible d’attribuer le numéro.");
    } finally {
      setBusy(false);
    }
  }

  async function saveRoom(event: FormEvent) {
    event.preventDefault();
    if (!sessionId) return;
    setBusy(true);
    setError("");
    setSuccess("");
    try {
      await p4Post("/p4/salles", {
        id_session: Number(sessionId),
        id_salle: editingRoomId ? Number(editingRoomId) : undefined,
        ...roomForm,
        capacite: Number(roomForm.capacite),
      });
      const result = await candidatureGet<{ salles: Room[] }>("/p4/salles", {
        id_session: Number(sessionId),
      });
      setRooms(result.data?.salles ?? []);
      setRoomId((current) => current || editingRoomId);
      setRoomForm({ code: "", libelle: "", localisation: "", capacite: "" });
      setEditingRoomId("");
      setSuccess("Salle enregistrée.");
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Impossible d’enregistrer la salle.");
    } finally {
      setBusy(false);
    }
  }

  async function generate(event: FormEvent) {
    event.preventDefault();
    if (!sessionId) return;
    setBusy(true);
    setError("");
    setSuccess("");
    try {
      const result = await p4Post<{ nombre: number }>("/p4/generate", {
        id_session: Number(sessionId),
      });
      setSuccess(`${result.data?.nombre ?? 0} convocation(s) générée(s).`);
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Impossible de générer les convocations.");
    } finally {
      setBusy(false);
    }
  }

  const filtered = eligible.filter((candidate) => {
    const text = `${candidate.nom} ${candidate.prenom} ${candidate.numero_candidature}`.toLowerCase();
    return text.includes(search.toLowerCase());
  });

  return (
    <main className="p4-page">
      <header className="p4-heading">
        <div><span>CONVOCATION · P4</span><h1>Convocations et salles</h1><p>Attribution des tables et génération des convocations.</p></div>
        <button type="button" onClick={() => navigate("/")}><GraduationCap size={17} /> Accueil</button>
      </header>

      <section className="p4-toolbar">
        <label><CalendarDays size={16} /><select value={sessionId} onChange={(event) => setSessionId(event.target.value)}><option value="">Sélectionner une session</option>{sessions.map((session) => <option key={session.id_session} value={session.id_session}>{session.libelle} · {session.annee_academique}</option>)}</select></label>
        <label><Building2 size={16} /><select value={roomId} onChange={(event) => setRoomId(event.target.value)}><option value="">Sélectionner une salle</option>{rooms.map((room) => <option key={room.id_salle} value={room.id_salle}>{room.code} — {room.libelle} ({room.places_disponibles} places disponibles)</option>)}</select></label>
        <label><Search size={16} /><input value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Rechercher un candidat" /></label>
      </section>

      {(error || success) && <p className={`candidate-alert ${error ? "error" : "success"}`}>{error ? <AlertCircle size={18} /> : <Users size={18} />} {error || success}</p>}

      {loading ? <div className="candidate-loading">Chargement des sessions…</div> : !sessionId ? (
        <div className="candidate-empty">Sélectionnez une session pour consulter les candidats éligibles et les salles.</div>
      ) : (
        <section className="p4-layout">
          <div className="p4-card">
            <div className="p4-card-heading"><div><Users size={18} /><h2>Candidats éligibles</h2></div><strong>{filtered.length}</strong></div>
            {filtered.length === 0 ? <div className="candidate-empty compact">Aucun candidat éligible trouvé.</div> : (
              <table className="candidate-table"><thead><tr><th>Candidat</th><th>Référence</th><th>Filière</th><th>Action</th></tr></thead><tbody>{filtered.map((candidate) => (
                <tr key={candidate.id_candidature}><td><strong>{candidate.nom} {candidate.prenom}</strong></td><td>{candidate.numero_candidature}</td><td>{candidate.filiere}</td><td><button type="button" className="candidate-modal-trigger" disabled={busy} onClick={() => void assign(candidate)}>Attribuer</button></td></tr>
              ))}</tbody></table>
            )}
          </div>

          <aside className="p4-card p4-generate">
            <div className="p4-card-heading"><div><CalendarDays size={18} /><h2>Génération</h2></div></div>
            <div className="p4-summary">
              <div><span>Candidats éligibles</span><strong>{eligible.length}</strong></div>
              <div><span>Salles disponibles</span><strong>{rooms.length}</strong></div>
            </div>
            {rooms.length === 0 && <p className="candidate-alert error"><AlertCircle size={18} /> Aucune salle configurée pour cette session.</p>}
            <form onSubmit={generate}>
              <button type="submit" className="candidate-primary" disabled={busy || rooms.length === 0 || eligible.length === 0}>Générer les convocations</button>
            </form>
            <section className="p4-room-management">
              <h2>Gestion des salles</h2>
              <form className="candidate-form" onSubmit={(event) => void saveRoom(event)}>
                <label>Code<input value={roomForm.code} onChange={(event) => setRoomForm({ ...roomForm, code: event.target.value })} maxLength={30} required /></label>
                <label>Libellé<input value={roomForm.libelle} onChange={(event) => setRoomForm({ ...roomForm, libelle: event.target.value })} maxLength={150} required /></label>
                <label>Localisation<input value={roomForm.localisation} onChange={(event) => setRoomForm({ ...roomForm, localisation: event.target.value })} maxLength={200} /></label>
                <label>Capacité<input type="number" min="1" value={roomForm.capacite} onChange={(event) => setRoomForm({ ...roomForm, capacite: event.target.value })} required /></label>
                <button type="submit" className="candidate-secondary" disabled={busy}>
                  {editingRoomId ? "Mettre à jour la salle" : "Créer une salle"}
                </button>
                {editingRoomId && (
                  <button type="button" className="candidate-secondary" onClick={() => {
                    setEditingRoomId("");
                    setRoomForm({ code: "", libelle: "", localisation: "", capacite: "" });
                  }}>Annuler la modification</button>
                )}
              </form>
              {rooms.length > 0 && (
                <div className="package-table">
                  <table className="candidate-table">
                    <thead><tr><th>Salle</th><th>Occupation</th><th>Disponibilité</th><th>Action</th></tr></thead>
                    <tbody>{rooms.map((room) => (
                      <tr key={room.id_salle}>
                        <td><strong>{room.code}</strong><small>{room.libelle}</small></td>
                        <td>{room.places_occupees}/{room.capacite}</td>
                        <td>{room.places_disponibles > 0 ? `${room.places_disponibles} place(s)` : "Complète"}</td>
                        <td><button type="button" className="candidate-modal-trigger" onClick={() => {
                          setEditingRoomId(String(room.id_salle));
                          setRoomForm({
                            code: room.code,
                            libelle: room.libelle,
                            localisation: room.localisation ?? "",
                            capacite: String(room.capacite),
                          });
                        }}>Modifier</button></td>
                      </tr>
                    ))}</tbody>
                  </table>
                </div>
              )}
            </section>
          </aside>
        </section>
      )}
    </main>
  );
}

export function CandidateConvocationPage() {
  const navigate = useNavigate();
  const [convocation, setConvocation] = useState<Record<string, unknown> | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");

  useEffect(() => {
    void Promise.resolve().then(async () => {
      setLoading(true);
      try {
        const result = await candidatureGet<{ convocation: Record<string, unknown> | null }>("/p4/mine");
        setConvocation(result.data?.convocation ?? null);
      } catch (cause) {
        setError(cause instanceof Error ? cause.message : "Impossible de charger votre convocation.");
      } finally {
        setLoading(false);
      }
    });
  }, []);

  return (
    <main className="p4-candidate-page">
      <header className="candidate-topbar">
        <button className="candidate-brand" type="button" onClick={() => navigate("/")}><GraduationCap size={25} /><span><strong>FST-UCC</strong><small>Ma convocation</small></span></button>
      </header>
      <section className="p4-convocation-card">
        <span className="candidate-kicker">CONVOCATION D’ADMISSION</span>
        {loading ? <div className="candidate-loading">Chargement…</div> : error ? <p className="candidate-alert error"><AlertCircle size={18} /> {error}</p> : !convocation ? (
          <div className="candidate-empty">Aucune convocation disponible pour le moment.</div>
        ) : (
          <>
            <h1>Convocation {String(convocation.numero_candidature)}</h1>
            <dl className="p4-convocation-grid">
              <div><dt>Candidat</dt><dd>{String(convocation.nom)} {String(convocation.prenom)}</dd></div>
              <div><dt>Session</dt><dd>{String(convocation.session)}</dd></div>
              <div><dt>Filière</dt><dd>{String(convocation.filiere)}</dd></div>
              <div><dt>Numéro de table</dt><dd>{String(convocation.numero_table)}</dd></div>
              <div><dt>Salle</dt><dd>{String(convocation.salle)}</dd></div>
              <div><dt>Date et heure</dt><dd>{String(convocation.horaire)}</dd></div>
              <div><dt>Centre d’examen</dt><dd>{String(convocation.centre_examen)}</dd></div>
            </dl>
            <button type="button" className="candidate-primary" onClick={() => window.open('/api/p4/download', '_blank')}><Download size={17} /> Télécharger le PDF</button>
          </>
        )}
      </section>
    </main>
  );
}
