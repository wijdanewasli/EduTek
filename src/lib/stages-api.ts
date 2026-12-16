import { api } from "@/lib/api";
import type { Internship } from "@/features/edutek/store";

type ApiPerson = { id: number; nom: string; prenom: string };

export type ApiStage = {
  id: number;
  entreprise: string;
  email: string | null;
  sujet: string;
  dateDebut: string | null;
  dateFin: string | null;
  etudiant: ApiPerson;
  enseignantEncadrant: ApiPerson | null;
  rapport: {
    id: number;
    fichier: string | null;
    statut: string;
    dateDepot: string;
    feedback: string | null;
  } | null;
  soutenance: {
    id: number;
    date: string | null;
    salle: string | null;
    noteSur20: number | string | null;
    jury: string | null;
  } | null;
};

const REPORT_STATUS: Record<string, Internship["reportStatus"]> = {
  NON_DEPOSE: "Non déposé",
  DEPOSE: "Déposé",
  VALIDE: "Validé",
  A_CORRIGER: "À corriger",
};

const fullName = (p: ApiPerson) => `${p.prenom} ${p.nom}`;
const toLocalIso = (d: string) => d.replace(" ", "T");

export function mapStage(s: ApiStage): Internship {
  const rapport = s.rapport;
  const deposited = rapport && rapport.statut !== "NON_DEPOSE";
  const soutenance = s.soutenance;
  const grade = soutenance?.noteSur20;
  return {
    id: String(s.id),
    student: fullName(s.etudiant),
    company: s.entreprise,
    subject: s.sujet,
    supervisor: s.enseignantEncadrant ? fullName(s.enseignantEncadrant) : "—",
    start: s.dateDebut ?? "",
    end: s.dateFin ?? "",
    reportStatus: REPORT_STATUS[rapport?.statut ?? "NON_DEPOSE"] ?? "Non déposé",
    ...(deposited && rapport.fichier ? { report: rapport.fichier } : {}),
    ...(deposited ? { reportDate: toLocalIso(rapport.dateDepot) } : {}),
    ...(rapport?.feedback ? { feedback: rapport.feedback } : {}),
    ...(soutenance?.date ? { defenseDate: toLocalIso(soutenance.date) } : {}),
    ...(soutenance?.salle ? { defenseRoom: soutenance.salle } : {}),
    ...(soutenance?.jury ? { jury: soutenance.jury } : {}),
    ...(grade !== null && grade !== undefined ? { defenseGrade: Number(grade) } : {}),
  };
}

export async function fetchStages(): Promise<Internship[]> {
  const { stages } = await api<{ stages: ApiStage[] }>("/api/stages");
  return stages.map(mapStage);
}

export async function fetchSupervisors(): Promise<{ id: string; name: string }[]> {
  const { enseignants } = await api<{ enseignants: ApiPerson[] }>("/api/stages/options");
  return enseignants.map((e) => ({ id: String(e.id), name: fullName(e) }));
}

export async function createStage(input: {
  company: string;
  subject: string;
  supervisorId: string;
  start: string;
  end: string;
}): Promise<Internship[]> {
  await api("/api/stages", {
    method: "POST",
    body: JSON.stringify({
      entreprise: input.company,
      sujet: input.subject,
      enseignantEncadrantId: Number(input.supervisorId),
      dateDebut: input.start,
      dateFin: input.end,
    }),
  });
  return fetchStages();
}

export async function submitReport(id: string, fileName: string): Promise<Internship[]> {
  await api(`/api/stages/${id}/rapport`, {
    method: "POST",
    body: JSON.stringify({ fichier: fileName }),
  });
  return fetchStages();
}

export async function reviewReport(
  id: string,
  statut: "VALIDE" | "A_CORRIGER",
  feedback: string,
): Promise<Internship[]> {
  await api(`/api/stages/${id}/rapport`, {
    method: "PATCH",
    body: JSON.stringify({ statut, feedback }),
  });
  return fetchStages();
}

/** Admin: planifie la soutenance. Enseignant: saisit uniquement la note. */
export async function saveDefense(
  i: Internship,
  role: "admin" | "enseignant",
): Promise<Internship[]> {
  const body =
    role === "admin"
      ? { date: i.defenseDate, salle: i.defenseRoom, jury: i.jury ?? "" }
      : { noteSur20: i.defenseGrade };
  await api(`/api/stages/${i.id}/soutenance`, { method: "POST", body: JSON.stringify(body) });
  return fetchStages();
}
