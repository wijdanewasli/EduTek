import { api } from "@/lib/api";

export type FiliereRecord = {
  id: number;
  code: string;
  intitule: string;
  description: string | null;
};

export type MatiereRecord = {
  id: number;
  code: string;
  intitule: string;
  coefficient: number;
  volumeHoraire: number;
  semestre: number;
  filiere: { id: number; intitule: string };
};

export type AnneeRecord = {
  id: number;
  libelle: string;
  dateDebut: string;
  dateFin: string;
  courante: boolean;
};

export type OrganisationData = {
  filieres: FiliereRecord[];
  matieres: MatiereRecord[];
  annees: AnneeRecord[];
};

export type FiliereInput = Omit<FiliereRecord, "id">;
export type MatiereInput = {
  code: string;
  intitule: string;
  coefficient: number;
  volumeHoraire: number;
  semestre: number;
  filiereId: number;
};
export type AnneeInput = Omit<AnneeRecord, "id">;

export function fetchOrganisation(): Promise<OrganisationData> {
  return api<OrganisationData>("/api/organisation");
}

export async function saveFiliere(input: FiliereInput, id?: number): Promise<FiliereRecord> {
  const response = await api<{ filiere: FiliereRecord }>(
    id ? `/api/organisation/filieres/${id}` : "/api/organisation/filieres",
    { method: id ? "PATCH" : "POST", body: JSON.stringify(input) },
  );
  return response.filiere;
}

export async function saveMatiere(input: MatiereInput, id?: number): Promise<MatiereRecord> {
  const response = await api<{ matiere: MatiereRecord }>(
    id ? `/api/organisation/matieres/${id}` : "/api/organisation/matieres",
    { method: id ? "PATCH" : "POST", body: JSON.stringify(input) },
  );
  return response.matiere;
}

export async function saveAnnee(input: AnneeInput, id?: number): Promise<AnneeRecord> {
  const response = await api<{ annee: AnneeRecord }>(
    id ? `/api/organisation/annees/${id}` : "/api/organisation/annees",
    { method: id ? "PATCH" : "POST", body: JSON.stringify(input) },
  );
  return response.annee;
}

export async function deleteFiliere(id: number): Promise<void> {
  await api(`/api/organisation/filieres/${id}`, { method: "DELETE" });
}

export async function deleteMatiere(id: number): Promise<void> {
  await api(`/api/organisation/matieres/${id}`, { method: "DELETE" });
}

export async function deleteAnnee(id: number): Promise<void> {
  await api(`/api/organisation/annees/${id}`, { method: "DELETE" });
}
