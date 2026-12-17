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

/** Matières et étudiants que l'enseignant a le droit de noter. */
export function fetchNoteOptions() {
  return api<NoteOptions>("/api/notes/options");
}

export async function createNote(input: {
  etudiantId: number;
  matiereId: number;
  score: number;
  coefficient: number;
}): Promise<NoteRow> {
  const { note } = await api<{ note: ApiNote }>("/api/notes", {
    method: "POST",
    body: JSON.stringify(input),
  });
  return toRow(note);
}