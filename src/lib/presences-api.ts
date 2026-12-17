import { api } from "@/lib/api";
import type { AttendanceStatus } from "@/features/edutek/domain";

const TO_API: Record<AttendanceStatus, string> = {
  Présent: "PRESENT",
  Absent: "ABSENT",
  Retard: "RETARD",
  Justifié: "JUSTIFIE",
};
const FROM_API: Record<string, AttendanceStatus> = {
  PRESENT: "Présent",
  ABSENT: "Absent",
  RETARD: "Retard",
  JUSTIFIE: "Justifié",
};

type ApiLigne = {
  id: string;
  statut: string;
  motif: string | null;
  date: string;
  seance: { id: string | number; matiere: string; salle: string | null };
};
type ApiFiche = {
  id: string;
  date: string;
  seance: { id: string | number; matiere: string; classe: string };
  lignes: {
    id: string;
    statut: string;
    motif: string | null;
    etudiant: { id: string | number; nom: string; prenom: string };
  }[];
};

/** Une présence vue par l'étudiant. */
export type PresenceLine = {
  id: string;
  date: string;
  session: string;
  status: AttendanceStatus;
  reason: string | null;
};

/** Une feuille d'appel vue par l'enseignant. */
export type AttendanceSheet = {
  id: string;
  date: string;
  seanceId: string;
  session: string;
  group: string;
  values: Record<string, AttendanceStatus>;
};

export async function fetchPresences(role: "etudiant" | "enseignant" | "admin"): Promise<{
  lines: PresenceLine[];
  sheets: AttendanceSheet[];
}> {
  if (role === "etudiant") {
    const { presences } = await api<{ presences: ApiLigne[] }>("/api/presences");
    return {
      lines: presences
        .map((p) => ({
          id: String(p.id),
          date: p.date,
          session: p.seance.matiere,
          status: FROM_API[p.statut] ?? "Présent",
          reason: p.motif,
        }))
        .sort((a, b) => b.date.localeCompare(a.date)),
      sheets: [],
    };
  }
  const { fiches } = await api<{ fiches: ApiFiche[] }>("/api/presences");
  return {
    lines: [],
    sheets: fiches.map((f) => ({
      id: String(f.id),
      date: f.date,
      seanceId: String(f.seance.id),
      session: f.seance.matiere,
      group: f.seance.classe,
      values: Object.fromEntries(
        f.lignes.map((l) => [String(l.etudiant.id), FROM_API[l.statut] ?? "Présent"]),
      ),
    })),
  };
}

export async function saveAttendance(input: {
  seanceId: string;
  date: string;
  values: Record<string, AttendanceStatus>;
}) {
  return api("/api/presences", {
    method: "POST",
    body: JSON.stringify({
      seanceId: input.seanceId,
      date: input.date,
      lignes: Object.entries(input.values).map(([etudiantId, status]) => ({
        etudiantId,
        statut: TO_API[status],
      })),
    }),
  });
}

export async function justifyAbsence(presenceId: string, motif: string) {
  return api(`/api/presences/${presenceId}`, {
    method: "PATCH",
    body: JSON.stringify({ motif }),
  });
}
