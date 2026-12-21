import { api } from "@/lib/api";

type ApiNote = {
  id: string;
  score: string | number;
  coefficient: string | number;
  dateSaisie: string;
  matiere: { id: number; intitule: string };
  etudiant: { id: number | string; nom: string; prenom: string };
};

/** Une note vue par l'enseignant (avec l'étudiant concerné). */
export type NoteRow = {
  id: string;
  studentId: string;
  student: string;
  subject: string;
  score: number;
  coefficient: number;
  date: string;
};

export type NoteOptions = {
  matieres: { id: number; intitule: string; coefficient: number }[];
  etudiants: {
    id: number;
    nom: string;
    prenom: string;
    classe: string;
    matiereIds: number[];
  }[];
};

function toRow(n: ApiNote): NoteRow {
  return {
    id: String(n.id),
    studentId: String(n.etudiant.id),
    student: `${n.etudiant.prenom} ${n.etudiant.nom}`.trim(),
    subject: n.matiere.intitule,
    score: Number(n.score),
    coefficient: Number(n.coefficient),
    date: n.dateSaisie,
  };
}

/** Notes de l'étudiant connecté. */
export async function fetchGrades() {
  const { notes } = await api<{ notes: ApiNote[] }>("/api/notes");
  return notes.map((n) => ({
    subject: n.matiere.intitule,
    score: Number(n.score),
    coefficient: Number(n.coefficient),
  }));
}

/** Notes des matières enseignées par l'enseignant connecté. */
export async function fetchNoteRows(): Promise<NoteRow[]> {
  const { notes } = await api<{ notes: ApiNote[] }>("/api/notes");
  return notes.map(toRow);
}

// Matières et étudiants notables, déduits des cours de l'enseignant.
export async function fetchNoteOptions(): Promise<NoteOptions> {
  const { cours } = await api<{
    cours: { matiere: { id: number; intitule: string }; classe: { id: number; nom: string } }[];
  }>("/api/cours");
  const matieres = new Map(cours.map((c) => [c.matiere.id, { ...c.matiere, coefficient: 1 }]));
  const classIds = [...new Set(cours.map((c) => c.classe.id))];
  const groups = await Promise.all(
    classIds.map(async (id) => {
      const { classe } = await api<{
        classe: { nom: string; etudiants?: { id: number; nom: string; prenom: string }[] };
      }>(`/api/classes/${id}`);
      const matiereIds = cours.filter((c) => c.classe.id === id).map((c) => c.matiere.id);
      return (classe.etudiants ?? []).map((s) => ({ ...s, classe: classe.nom, matiereIds }));
    }),
  );
  return { matieres: [...matieres.values()], etudiants: groups.flat() };
}

export async function createNote(input: {
  etudiantId: number;
  matiereId: number;
  score: number;
  coefficient: number;
}): Promise<NoteRow> {
  const { etudiantId, score, matiereId, coefficient } = input;
  const { notes } = await api<{ notes: ApiNote[] }>("/api/notes", {
    method: "POST",
    body: JSON.stringify({ matiereId, coefficient, notes: [{ etudiantId, score }] }),
  });
  return toRow(notes[0]!);
}
