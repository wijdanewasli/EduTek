import { api } from "@/lib/api";

export const JOURS = [
  { label: "Lundi", value: "LUNDI" },
  { label: "Mardi", value: "MARDI" },
  { label: "Mercredi", value: "MERCREDI" },
  { label: "Jeudi", value: "JEUDI" },
  { label: "Vendredi", value: "VENDREDI" },
  { label: "Samedi", value: "SAMEDI" },
];

export type SeanceInput = {
  classeId: number;
  matiereId: number;
  enseignantId: number;
  jour: string;
  heureDebut: string;
  heureFin: string;
  salle: string | null;
};

export type SeanceOptions = {
  classes: { id: number; nom: string }[];
  matieres: { id: number; intitule: string }[];
  enseignants: { id: number; nom: string; prenom: string }[];
};

export const fetchSeanceOptions = () => api<SeanceOptions>("/api/seances/options");

export const createSeance = (input: SeanceInput) =>
  api("/api/seances", { method: "POST", body: JSON.stringify(input) });

export const updateSeance = (id: string, input: SeanceInput) =>
  api(`/api/seances/${id}`, { method: "PATCH", body: JSON.stringify(input) });

export const deleteSeance = (id: string) => api(`/api/seances/${id}`, { method: "DELETE" });
