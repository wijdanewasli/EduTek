import { api } from "@/lib/api";

type ApiSeance = {
  id: string | number;
  jour: string;
  heureDebut: string;
  heureFin: string;
  matiere: string;
  classe: string;
  salle: string | null;
  classeId?: number;
  matiereId?: number;
  enseignantId?: number;
  etudiants?: { id: string | number; nom: string; prenom: string }[];
};

export type Seance = {
  id: string;
  /** 0 = lundi … 5 = samedi */
  day: number;
  time: string;
  end: string;
  title: string;
  group: string;
  room: string;
  classId?: number | undefined;
  subjectId?: number | undefined;
  teacherId?: number | undefined;
  students: { id: string; name: string }[];
};

const DAYS = ["LUNDI", "MARDI", "MERCREDI", "JEUDI", "VENDREDI", "SAMEDI"];

export async function fetchSeances(): Promise<Seance[]> {
  const { seances } = await api<{ seances: ApiSeance[] }>("/api/seances");
  return seances
    .map((s) => ({
      id: String(s.id),
      day: Math.max(0, DAYS.indexOf(s.jour)),
      time: s.heureDebut,
      end: s.heureFin,
      title: s.matiere,
      group: s.classe,
      room: s.salle ?? "—",
      classId: s.classeId,
      subjectId: s.matiereId,
      teacherId: s.enseignantId,
      students: (s.etudiants ?? []).map((e) => ({
        id: String(e.id),
        name: `${e.prenom} ${e.nom}`.trim(),
      })),
    }))
    .sort((a, b) => a.day - b.day || a.time.localeCompare(b.time));
}
