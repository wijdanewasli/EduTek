import { api } from "@/lib/api";
import type { AcademicClass, AcademicYear, Department } from "@/features/edutek/store";

type ApiClass = {
  id: number;
  code: string;
  nom: string;
  niveau: number;
  filiere: { id: number; intitule: string };
  anneeAcademique: { id: number; libelle: string };
  etudiants?: { id: number; nom: string; prenom: string; email: string }[];
};

function mapClass(item: ApiClass): AcademicClass {
  return {
    id: item.id,
    code: item.code,
    name: item.nom,
    level: item.niveau,
    departmentId: item.filiere.id,
    department: item.filiere.intitule,
    yearId: item.anneeAcademique.id,
    year: item.anneeAcademique.libelle,
    students: (item.etudiants ?? []).map((student) => ({
      id: String(student.id),
      name: `${student.prenom} ${student.nom}`,
      email: student.email,
      role: "etudiant",
      group: item.nom,
      active: true,
      deleted: false,
      classId: item.id,
      departmentId: item.filiere.id,
    })),
  };
}

// Seul le détail d'une classe contient la liste des étudiants.
async function fetchClass(id: number): Promise<AcademicClass> {
  const { classe } = await api<{ classe: ApiClass }>(`/api/classes/${id}`);
  return mapClass(classe);
}

export async function fetchClasses(): Promise<AcademicClass[]> {
  const { classes } = await api<{ classes: ApiClass[] }>("/api/classes");
  // Détail refusé à un enseignant sans cours dans la classe : on garde le résumé.
  return Promise.all(classes.map((c) => fetchClass(c.id).catch(() => mapClass(c))));
}

export async function fetchClassOptions(): Promise<{
  departments: Department[];
  years: AcademicYear[];
}> {
  const [{ filieres }, { annees }] = await Promise.all([
    api<{ filieres: { id: number; intitule: string }[] }>("/api/filieres"),
    api<{ annees: { id: number; libelle: string }[] }>("/api/annees"),
  ]);
  return {
    departments: filieres.map((d) => ({ id: d.id, name: d.intitule })),
    years: annees.map((year) => ({ id: year.id, name: year.libelle })),
  };
}

export type CreateClassInput = {
  code: string;
  nom: string;
  niveau: number;
  filiereId: number;
  anneeId: number;
};

export async function createClass(input: CreateClassInput): Promise<AcademicClass> {
  const { classe } = await api<{ classe: ApiClass }>("/api/classes", {
    method: "POST",
    body: JSON.stringify(toApi(input)),
  });
  return mapClass(classe);
}

export async function updateClass(
  classId: number,
  input: CreateClassInput,
): Promise<AcademicClass> {
  const { classe } = await api<{ classe: ApiClass }>(`/api/classes/${classId}`, {
    method: "PATCH",
    body: JSON.stringify(toApi(input)),
  });
  return fetchClass(classe.id);
}

export async function deleteClass(classId: number): Promise<void> {
  await api(`/api/classes/${classId}`, { method: "DELETE" });
}

export async function assignStudentToClass(
  classId: number,
  studentId: number,
): Promise<AcademicClass> {
  const { classe } = await api<{ classe: ApiClass }>(`/api/classes/${classId}/etudiants`, {
    method: "POST",
    body: JSON.stringify({ etudiantIds: [studentId] }),
  });
  return fetchClass(classe.id);
}

export async function removeStudentFromClass(
  classId: number,
  studentId: number,
): Promise<AcademicClass> {
  await api(`/api/classes/${classId}/etudiants/${studentId}`, { method: "DELETE" });
  return fetchClass(classId);
}

// Le backend attend anneeAcademiqueId.
function toApi({ anneeId, ...rest }: CreateClassInput) {
  return { ...rest, anneeAcademiqueId: anneeId };
}