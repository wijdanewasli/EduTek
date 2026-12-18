import { useEffect, useState } from "react";
import { toast } from "sonner";
import { Input } from "@/components/ui/input";
import { Field, ModalForm, Select } from "./ui";
import { useEduTek } from "./store";
import { fetchSeances, type Seance } from "@/lib/seances-api";
import {
  JOURS,
  createSeance,
  fetchSeanceOptions,
  updateSeance,
  type SeanceInput,
  type SeanceOptions,
} from "@/lib/seances-admin-api";

type FormState = {
  classe: string;
  matiere: string;
  enseignant: string;
  jour: string;
  debut: string;
  fin: string;
  salle: string;
};

const fullName = (e: { prenom: string; nom: string }) => `${e.prenom} ${e.nom}`.trim();

/** Formulaire admin : création (seance = null) ou modification d'une séance. */
export function SeanceFormDialog({
  open,
  seance,
  onClose,
}: {
  open: boolean;
  seance: Seance | null;
  onClose: () => void;
}) {
  const s = useEduTek();
  const [options, setOptions] = useState<SeanceOptions | null>(null);
  const [form, setForm] = useState<FormState>({
    classe: "",
    matiere: "",
    enseignant: "",
    jour: "Lundi",
    debut: "09:00",
    fin: "10:30",
    salle: "",
  });
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    if (!open || options) return;
    fetchSeanceOptions()
      .then(setOptions)
      .catch((e: Error) => toast.error(e.message));
  }, [open, options]);

  // Initialise le formulaire à l'ouverture (valeurs de la séance, ou premiers choix).
  useEffect(() => {
    if (!open || !options) return;
    const classe = options.classes.find((c) => c.id === seance?.classId) ?? options.classes[0];
    const matiere = options.matieres.find((m) => m.id === seance?.subjectId) ?? options.matieres[0];
    const prof =
      options.enseignants.find((e) => e.id === seance?.teacherId) ?? options.enseignants[0];
    setForm({
      classe: classe?.nom ?? "",
      matiere: matiere?.intitule ?? "",
      enseignant: prof ? fullName(prof) : "",
      jour: JOURS[seance?.day ?? 0]?.label ?? "Lundi",
      debut: seance?.time ?? "09:00",
      fin: seance?.end ?? "10:30",
      salle: seance && seance.room !== "—" ? seance.room : "",
    });
  }, [open, options, seance]);

  const submit = (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    if (!options) return;
    const classe = options.classes.find((c) => c.nom === form.classe);
    const matiere = options.matieres.find((m) => m.intitule === form.matiere);
    const prof = options.enseignants.find((x) => fullName(x) === form.enseignant);
    const jour = JOURS.find((j) => j.label === form.jour);
    if (!classe || !matiere || !prof || !jour) {
      toast.error("Complétez tous les champs.");
      return;
    }
    const input: SeanceInput = {
      classeId: classe.id,
      matiereId: matiere.id,
      enseignantId: prof.id,
      jour: jour.value,
      heureDebut: form.debut,
      heureFin: form.fin,
      salle: form.salle.trim() || null,
    };
    setSaving(true);
    (seance ? updateSeance(seance.id, input) : createSeance(input))
      .then(fetchSeances)
      .then((list) => {
        s.setSeances(list);
        toast.success(seance ? "Séance modifiée" : "Séance créée");
        onClose();
      })
      .catch((err: Error) => toast.error(err.message))
      .finally(() => setSaving(false));
  };

  return (
    <ModalForm
      title={seance ? "Modifier la séance" : "Ajouter une séance"}
      open={open}
      onClose={onClose}
      onSubmit={submit}
      submit={saving ? "Enregistrement…" : "Enregistrer"}
    >
      {!options ? (
        <p className="text-sm text-muted-foreground">Chargement…</p>
      ) : (
        <>
          <Field label="Classe">
            <Select
              label="Classe"
              value={form.classe}
              onChange={(v) => setForm({ ...form, classe: v })}
              options={options.classes.map((c) => c.nom)}
            />
          </Field>
          <Field label="Matière">
            <Select
              label="Matière"
              value={form.matiere}
              onChange={(v) => setForm({ ...form, matiere: v })}
              options={options.matieres.map((m) => m.intitule)}
            />
          </Field>
          <Field label="Enseignant">
            <Select
              label="Enseignant"
              value={form.enseignant}
              onChange={(v) => setForm({ ...form, enseignant: v })}
              options={options.enseignants.map(fullName)}
            />
          </Field>
          <Field label="Jour">
            <Select
              label="Jour"
              value={form.jour}
              onChange={(v) => setForm({ ...form, jour: v })}
              options={JOURS.map((j) => j.label)}
            />
          </Field>
          <div className="grid grid-cols-2 gap-3">
            <Field label="Début">
              <Input
                required
                type="time"
                value={form.debut}
                onChange={(e) => setForm({ ...form, debut: e.target.value })}
              />
            </Field>
            <Field label="Fin">
              <Input
                required
                type="time"
                value={form.fin}
                onChange={(e) => setForm({ ...form, fin: e.target.value })}
              />
            </Field>
          </div>
          <Field label="Salle">
            <Input
              value={form.salle}
              maxLength={50}
              onChange={(e) => setForm({ ...form, salle: e.target.value })}
            />
          </Field>
        </>
      )}
    </ModalForm>
  );
}