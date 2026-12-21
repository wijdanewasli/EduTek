import { useEffect, useState } from "react";
import {
  Plus,
  Download,
  Check,
  Users,
  RefreshCw,
  ChevronLeft,
  ChevronRight,
  CalendarDays,
  Paperclip,
  Pencil,
  Trash2,
} from "lucide-react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { PageTitle, Field, Select, Status, Table, ModalForm, Empty } from "./ui";
import { useEduTek } from "./store";
import { weightedAverage, type Role, type AttendanceStatus } from "./domain";
import { downloadReport, downloadCsv } from "./export";
import { toast } from "sonner";
import {
  assignStudentToClass,
  createClass,
  deleteClass,
  removeStudentFromClass,
  updateClass,
} from "@/lib/classes-api";
import { SeanceFormDialog } from "./planning-admin";
import { deleteSeance } from "@/lib/seances-admin-api";
import { fetchPresences, justifyAbsence, saveAttendance } from "@/lib/presences-api";
import type { Seance } from "@/lib/seances-api";
import { createNote, fetchGrades, fetchNoteOptions, fetchNoteRows, type NoteOptions } from "@/lib/grades-api";
export function Classes({ role }: { role: Role }) {
  const s = useEduTek();
  const [selectedId, setSelectedId] = useState("");
  const [assignOpen, setAssignOpen] = useState(false);
  const [createOpen, setCreateOpen] = useState(false);
  const [editingClass, setEditingClass] = useState(false);
  const [studentId, setStudentId] = useState("");
  const [code, setCode] = useState("");
  const [name, setName] = useState("");
  const [level, setLevel] = useState("1");
  const [departmentId, setDepartmentId] = useState("");
  const [yearId, setYearId] = useState("");
  const [saving, setSaving] = useState(false);
  const selected = s.classes.find((item) => String(item.id) === selectedId) ?? s.classes[0];
  const students = selected?.students ?? [];
  async function saveClass(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    setSaving(true);
    try {
      const input = {
        code: code.trim(),
        nom: name.trim(),
        niveau: Number(level),
        filiereId: Number(departmentId),
        anneeId: Number(yearId),
      };
      const saved = editingClass && selected
        ? await updateClass(selected.id, input)
        : await createClass(input);
      s.setClasses((items) => editingClass
        ? items.map((item) => item.id === saved.id ? saved : item)
        : [...items, saved]);
      if (editingClass) {
        s.setPeople((items) => items.map((person) =>
          person.classId === saved.id ? { ...person, group: saved.name } : person,
        ));
      }
      s.setOrganisations((items) => ({
        ...items,
        classes: editingClass
          ? items.classes.map((item) => item === selected?.name ? saved.name : item)
          : [...items.classes, saved.name],
      }));
      setSelectedId(String(saved.id));
      setCreateOpen(false);
      setEditingClass(false);
      setCode("");
      setName("");
      toast.success(editingClass ? "Classe modifiée" : "Classe créée et enregistrée");
    } catch (error) {
      toast.error(error instanceof Error ? error.message : "Impossible d’enregistrer la classe");
    } finally {
      setSaving(false);
    }
  }
  async function saveStudent(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    if (!selected || !studentId) return;
    setSaving(true);
    try {
      const updated = await assignStudentToClass(selected.id, Number(studentId));
      s.setClasses((items) => items.map((item) => (item.id === updated.id ? updated : item)));
      s.setPeople((items) =>
        items.map((person) =>
          person.id === studentId
            ? { ...person, group: updated.name, classId: updated.id }
            : person,
        ),
      );
      setAssignOpen(false);
      setStudentId("");
      toast.success("Étudiant affecté à la classe");
    } catch (error) {
      toast.error(error instanceof Error ? error.message : "Impossible d’affecter l’étudiant");
    } finally {
      setSaving(false);
    }
  }
  async function removeStudent(student: (typeof students)[number]) {
    if (!selected || !window.confirm(`Retirer ${student.name} de la classe ${selected.name} ?`)) return;
    try {
      const updated = await removeStudentFromClass(selected.id, Number(student.id));
      s.setClasses((items) => items.map((item) => item.id === updated.id ? updated : item));
      s.setPeople((items) => items.map((person) =>
        person.id === student.id ? { ...person, group: "", classId: null } : person,
      ));
      toast.success("Étudiant retiré de la classe");
    } catch (error) {
      toast.error(error instanceof Error ? error.message : "Impossible de retirer l’étudiant");
    }
  }
  async function removeClass() {
    if (!selected || !window.confirm(`Supprimer la classe ${selected.name} ? Les étudiants seront désaffectés.`)) return;
    try {
      await deleteClass(selected.id);
      s.setClasses((items) => items.filter((item) => item.id !== selected.id));
      s.setPeople((items) => items.map((person) =>
        person.classId === selected.id ? { ...person, group: "", classId: null } : person,
      ));
      s.setOrganisations((items) => ({
        ...items,
        classes: items.classes.filter((item) => item !== selected.name),
      }));
      setSelectedId("");
      toast.success("Classe supprimée");
    } catch (error) {
      toast.error(error instanceof Error ? error.message : "Impossible de supprimer la classe");
    }
  }
  return (
    <>
      <PageTitle
        title="Classes"
        subtitle="Effectifs, matières et étudiants enregistrés dans le campus."
        action={
          role === "admin" && (
            <Button
              onClick={() => {
                setEditingClass(false);
                setDepartmentId(String(s.departments[0]?.id ?? ""));
                setYearId(String(s.academicYears[0]?.id ?? ""));
                setCreateOpen(true);
              }}
            >
              <Plus />
              Créer une classe
            </Button>
          )
        }
      />
      <div className="mb-8 grid gap-4 md:grid-cols-3">
        {s.classes.map((item) => (
          <Button
            key={item.id}
            variant="outline"
            onClick={() => setSelectedId(String(item.id))}
            className={`h-auto min-h-28 justify-start whitespace-normal p-5 text-start ${selected?.id === item.id ? "border-primary bg-primary/5" : ""}`}
          >
            <Users className="shrink-0 text-primary" />
            <span>
              <span className="block text-sm font-semibold">{item.name}</span>
              <span className="mt-2 block text-xs text-muted-foreground">
                {item.department} · {item.level}e année · {item.students.length} étudiants
              </span>
            </span>
          </Button>
        ))}
      </div>
      {s.classesState.loading ? (
        <Empty text="Chargement des classes…" />
      ) : s.classesState.error ? (
        <p role="alert" className="py-10 text-center text-sm text-destructive">
          {s.classesState.error}
        </p>
      ) : (
        !s.classes.length && <Empty text="Aucune classe enregistrée pour votre compte." />
      )}
      <div className="mb-5 flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-xl font-semibold">{selected?.name ?? "Sélectionnez une classe"}</h2>
          {selected && (
            <p className="mt-1 text-sm text-muted-foreground">
              {selected.code} · {selected.department} · {selected.year}
            </p>
          )}
        </div>
        {role === "admin" && selected && (
          <div className="flex flex-wrap gap-2">
            <Button variant="outline" onClick={() => {
              setEditingClass(true);
              setCode(selected.code);
              setName(selected.name);
              setLevel(String(selected.level));
              setDepartmentId(String(selected.departmentId));
              setYearId(String(selected.yearId));
              setCreateOpen(true);
            }}>
              <Pencil /> Modifier la classe
            </Button>
            <Button variant="outline" onClick={removeClass}>
              <Trash2 /> Supprimer la classe
            </Button>
            <Button onClick={() => setAssignOpen(true)}>
              <Plus />
              Affecter un étudiant
            </Button>
          </div>
        )}
      </div>
      {selected && (
        <>
          <Table headers={role === "admin" ? ["Étudiant", "Email", "Statut", "Actions"] : ["Étudiant", "Email", "Statut"]}>
            {students.map((p) => (
              <tr key={p.id}>
                <td className="font-medium">{p.name}</td>
                <td>{p.email}</td>
                <td>
                  <Status tone={p.active ? "accent" : "muted"}>
                    {p.active ? "Actif" : "Inactif"}
                  </Status>
                </td>
                {role === "admin" && (
                  <td>
                    <Button variant="ghost" size="icon" aria-label={`Retirer ${p.name} de la classe`} onClick={() => removeStudent(p)}>
                      <Trash2 />
                    </Button>
                  </td>
                )}
              </tr>
            ))}
          </Table>
          {!students.length && <Empty text="Aucun étudiant inscrit dans cette classe." />}
          <div className="mt-8 border-t pt-6">
            <h2 className="mb-4 text-xl font-semibold">Cours associés</h2>
            <div className="flex flex-wrap gap-3">
              {s.courses
                .filter((c) => c.group === selected.name)
                .map((c) => (
                  <Status key={c.id} tone="primary">
                    {c.title}
                  </Status>
                ))}
            </div>
          </div>
        </>
      )}
      <ModalForm
        title="Affecter un étudiant"
        open={assignOpen}
        onClose={() => setAssignOpen(false)}
        submit={saving ? "Enregistrement…" : "Affecter"}
        onSubmit={saveStudent}
      >
        <Field label="Étudiant">
          <select
            className="h-10 rounded-md border bg-card px-3"
            value={studentId}
            onChange={(e) => setStudentId(e.target.value)}
            required
          >
            <option value="">Sélectionner</option>
            {s.people
              .filter((p) => p.role === "etudiant" && !p.deleted && !p.classId)
              .map((p) => (
                <option key={p.id} value={p.id}>
                  {p.name} · {p.group || "Sans classe"}
                </option>
              ))}
          </select>
        </Field>
        <p className="text-sm text-muted-foreground">Classe : {selected?.name}</p>
      </ModalForm>
      <ModalForm
        title={editingClass ? "Modifier une classe" : "Créer une classe"}
        open={createOpen}
        onClose={() => setCreateOpen(false)}
        submit={saving ? "Enregistrement…" : editingClass ? "Enregistrer" : "Créer la classe"}
        onSubmit={saveClass}
      >
        <Field label="Code de classe">
          <Input required maxLength={20} value={code} onChange={(e) => setCode(e.target.value)} />
        </Field>
        <Field label="Nom de la classe">
          <Input required maxLength={100} value={name} onChange={(e) => setName(e.target.value)} />
        </Field>
        <Field label="Niveau">
          <Input
            required
            type="number"
            min={1}
            max={8}
            value={level}
            onChange={(e) => setLevel(e.target.value)}
          />
        </Field>
        <Field label="Département">
          <select
            className="h-10 rounded-md border bg-card px-3"
            value={departmentId}
            onChange={(e) => setDepartmentId(e.target.value)}
            required
          >
            <option value="">Sélectionner</option>
            {s.departments.map((item) => (
              <option key={item.id} value={item.id}>
                {item.name}
              </option>
            ))}
          </select>
        </Field>
        <Field label="Année scolaire">
          <select
            className="h-10 rounded-md border bg-card px-3"
            value={yearId}
            onChange={(e) => setYearId(e.target.value)}
            required
          >
            <option value="">Sélectionner</option>
            {s.academicYears.map((item) => (
              <option key={item.id} value={item.id}>
                {item.name}
              </option>
            ))}
          </select>
        </Field>
      </ModalForm>
    </>
  );
}
const STATUSES: AttendanceStatus[] = ["Présent", "Absent", "Retard", "Justifié"];
const DAY_NAMES = ["Lundi", "Mardi", "Mercredi", "Jeudi", "Vendredi", "Samedi"];

function isoDate(d: Date) {
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}-${String(d.getDate()).padStart(2, "0")}`;
}

/** Lundi de la semaine de `d` (heure locale). */
function mondayOf(d: Date) {
  const m = new Date(d.getFullYear(), d.getMonth(), d.getDate());
  m.setDate(m.getDate() - ((m.getDay() + 6) % 7));
  return m;
}

export function Attendance({ role }: { role: Role }) {
  return role === "etudiant" ? <StudentAttendance /> : <TeacherAttendance />;
}

function StudentAttendance() {
  const s = useEduTek();
  const [target, setTarget] = useState<string | null>(null);
  const [reason, setReason] = useState("");
  const lines = s.presenceLines;
  const absences = lines.filter((l) => l.status === "Absent" || l.status === "Justifié").length;
  const delays = lines.filter((l) => l.status === "Retard").length;
  // Taux de présence = séances où l'étudiant était présent ou en retard.
  const attended = lines.filter((l) => l.status === "Présent" || l.status === "Retard").length;
  const rate = lines.length ? `${Math.round((attended / lines.length) * 100)} %` : "—";
  return (
    <>
      <PageTitle
        title="Mes présences"
        subtitle="Votre historique de présence et vos justificatifs."
      />
      <div className="mb-7 grid gap-5 sm:grid-cols-3">
        {[
          ["Taux de présence", rate],
          ["Absences", String(absences)],
          ["Retards", String(delays)],
        ].map(([l, v]) => (
          <div key={l} className="border-b py-5">
            <p className="text-sm text-muted-foreground">{l}</p>
            <p className="mt-3 font-display text-3xl font-semibold">{v}</p>
          </div>
        ))}
      </div>
      {lines.length ? (
        <Table headers={["Date", "Séance", "Statut", "Justificatif"]}>
          {lines.map((l) => (
            <tr key={l.id}>
              <td>{new Date(l.date).toLocaleDateString("fr-FR")}</td>
              <td>{l.session}</td>
              <td>
                <Status
                  tone={
                    l.status === "Présent"
                      ? "accent"
                      : l.status === "Justifié"
                        ? "primary"
                        : l.status === "Absent"
                          ? "destructive"
                          : "muted"
                  }
                >
                  {l.status}
                </Status>
              </td>
              <td>
                {l.status === "Justifié" ? (
                  <span className="text-xs text-muted-foreground">{l.reason}</span>
                ) : l.status === "Absent" || l.status === "Retard" ? (
                  <Button variant="outline" size="sm" onClick={() => setTarget(l.id)}>
                    <Paperclip />
                    Justifier
                  </Button>
                ) : (
                  "—"
                )}
              </td>
            </tr>
          ))}
        </Table>
      ) : (
        <Empty text="Aucune présence enregistrée pour le moment." />
      )}
      <ModalForm
        title="Justifier mon absence"
        open={!!target}
        onClose={() => setTarget(null)}
        onSubmit={async (e) => {
          e.preventDefault();
          if (!target) return;
          try {
            await justifyAbsence(target, reason);
            s.setPresenceLines((items) =>
              items.map((l) =>
                l.id === target ? { ...l, status: "Justifié" as const, reason } : l,
              ),
            );
            setTarget(null);
            setReason("");
            toast.success("Justificatif enregistré");
          } catch (error) {
            toast.error(error instanceof Error ? error.message : "Impossible d’enregistrer.");
          }
        }}
      >
        <Field label="Motif">
          <textarea
            required
            value={reason}
            onChange={(e) => setReason(e.target.value)}
            className="min-h-24 rounded-md border bg-card p-3"
          />
        </Field>
      </ModalForm>
    </>
  );
}

function TeacherAttendance() {
  const s = useEduTek();
  const [tab, setTab] = useState("Feuille de présence");
  const [date, setDate] = useState(() => isoDate(new Date()));
  const [seanceId, setSeanceId] = useState("");
  const [marks, setMarks] = useState<Record<string, AttendanceStatus>>({});
  const [saving, setSaving] = useState(false);

  const labels = s.seances.map((x) => ({
    id: x.id,
    label: `${DAY_NAMES[x.day]} ${x.time} · ${x.title} · ${x.group}`,
  }));
  const seance = s.seances.find((x) => x.id === seanceId) ?? s.seances[0];
  const students = seance?.students ?? [];
  const existing = s.attendanceSheets.find((f) => f.seanceId === seance?.id && f.date === date);

  // Recharge l'appel déjà enregistré quand la séance ou la date change.
  useEffect(() => {
    setMarks(existing?.values ?? {});
  }, [seance?.id, date, existing]);

  const statusOf = (id: string) => marks[id] ?? "Présent";
  const weekdayMismatch = seance && (new Date(`${date}T12:00:00`).getDay() + 6) % 7 !== seance.day;

  async function save() {
    if (!seance) return;
    setSaving(true);
    try {
      await saveAttendance({
        seanceId: seance.id,
        date,
        values: Object.fromEntries(students.map((st) => [st.id, statusOf(st.id)])),
      });
      const { sheets } = await fetchPresences("enseignant");
      s.setAttendanceSheets(sheets);
      toast.success("Feuille de présence enregistrée");
      setTab("Historique");
    } catch (error) {
      toast.error(error instanceof Error ? error.message : "Impossible d’enregistrer l’appel.");
    } finally {
      setSaving(false);
    }
  }

  return (
    <>
      <PageTitle
        title="Présences & absences"
        subtitle="Effectuez l’appel et consultez les feuilles de présence."
        action={
          <Button
            variant="outline"
            disabled={!seance}
            onClick={() =>
              seance &&
              downloadCsv("presences", [
                ["Date", "Séance", "Étudiant", "Statut"],
                ...students.map((p) => [date, seance.title, p.name, statusOf(p.id)]),
              ])
            }
          >
            <Download />
            Exporter
          </Button>
        }
      />
      <div className="mb-6 flex border-b">
        {["Feuille de présence", "Historique"].map((v) => (
          <Button
            key={v}
            variant="ghost"
            className={`rounded-none ${v === tab ? "border-b-2 border-primary text-primary" : ""}`}
            onClick={() => setTab(v)}
          >
            {v}
          </Button>
        ))}
      </div>
      {tab === "Historique" ? (
        <>
          <Table headers={["Date", "Séance", "Classe", "Présents", "Absents"]}>
            {s.attendanceSheets.map((h) => (
              <tr key={h.id}>
                <td>{new Date(h.date).toLocaleDateString("fr-FR")}</td>
                <td>{h.session}</td>
                <td>{h.group}</td>
                <td>{Object.values(h.values).filter((v) => v === "Présent").length}</td>
                <td>{Object.values(h.values).filter((v) => v === "Absent").length}</td>
              </tr>
            ))}
          </Table>
          {!s.attendanceSheets.length && (
            <Empty text="Aucune feuille enregistrée pour le moment." />
          )}
        </>
      ) : !seance ? (
        <Empty text="Aucune séance n’est planifiée pour vous." />
      ) : (
        <>
          <div className="mb-6 flex flex-wrap gap-3">
            <Input
              aria-label="Date de la séance"
              type="date"
              value={date}
              onChange={(e) => setDate(e.target.value)}
              className="w-auto"
            />
            <Select
              label="Séance"
              value={labels.find((l) => l.id === seance.id)?.label ?? ""}
              onChange={(label) => setSeanceId(labels.find((l) => l.label === label)?.id ?? "")}
              options={labels.map((l) => l.label)}
            />
          </div>
          {weekdayMismatch && (
            <p className="mb-4 text-xs text-muted-foreground">
              Cette séance a normalement lieu le {(DAY_NAMES[seance.day] ?? "").toLowerCase()}.
            </p>
          )}
          <div className="mb-4 flex justify-end">
            <Button
              variant="outline"
              onClick={() =>
                setMarks(Object.fromEntries(students.map((p) => [p.id, "Présent" as const])))
              }
            >
              <Check />
              Tous présents
            </Button>
          </div>
          {students.length ? (
            <Table headers={["Étudiant", ...STATUSES]}>
              {students.map((p) => (
                <tr key={p.id}>
                  <td className="font-semibold">{p.name}</td>
                  {STATUSES.map((v) => (
                    <td key={v}>
                      <input
                        type="radio"
                        aria-label={`${p.name} ${v}`}
                        checked={statusOf(p.id) === v}
                        onChange={() => setMarks((n) => ({ ...n, [p.id]: v }))}
                      />
                    </td>
                  ))}
                </tr>
              ))}
            </Table>
          ) : (
            <Empty text="Aucun étudiant n’est inscrit dans cette classe." />
          )}
          <div className="mt-6 flex justify-end">
            <Button disabled={saving || !students.length} onClick={save}>
              <Check />
              {existing ? "Mettre à jour l’appel" : "Enregistrer l’appel"}
            </Button>
          </div>
        </>
      )}
    </>
  );
}

export function Grades({ role }: { role: Role }) {
  const s = useEduTek();
  const { setGrades, setNoteRows } = s;
  const [open, setOpen] = useState(false);
  const [noteOptions, setNoteOptions] = useState<NoteOptions | null>(null);
  const [studentId, setStudentId] = useState("");
  const [subjectId, setSubjectId] = useState("");
  const [score, setScore] = useState("15");
  const [refreshing, setRefreshing] = useState(false);
  const average = weightedAverage(s.grades);
  const [coefficient, setCoefficient] = useState("1");
  const [notesState, setNotesState] = useState({ loading: true, error: "" });
  const loadFailed = (error: unknown) =>
    setNotesState({
      loading: false,
      error: error instanceof Error ? error.message : "Impossible de charger les notes.",
    });
  useEffect(() => {
    if (role === "enseignant") {
      Promise.all([fetchNoteOptions(), fetchNoteRows()])
        .then(([options, rows]) => {
          setNoteOptions(options);
          setNoteRows(rows);
          const initialStudent = options.etudiants[0];
          const initialSubjects = options.matieres.filter((item) =>
            initialStudent?.matiereIds.includes(item.id),
          );
          setStudentId(String(initialStudent?.id ?? ""));
          setSubjectId(String(initialSubjects[0]?.id ?? ""));
          setNotesState({ loading: false, error: "" });
        })
        .catch(loadFailed);
    } else if (role === "etudiant") {
      fetchGrades()
        .then((list) => {
          setGrades(list);
          setNotesState({ loading: false, error: "" });
        })
        .catch(loadFailed);
    }
  }, [role, setGrades, setNoteRows]);
  const selectedStudent = noteOptions?.etudiants.find((item) => String(item.id) === studentId);
  const availableNoteSubjects = noteOptions?.matieres.filter((item) =>
    selectedStudent?.matiereIds.includes(item.id),
  ) ?? [];
  const selectedSubject = availableNoteSubjects.find((item) => String(item.id) === subjectId);
  async function refreshNotes() {
    setRefreshing(true);
    try {
      if (role === "enseignant") {
        setNoteRows(await fetchNoteRows());
      } else if (role === "etudiant") {
        setGrades(await fetchGrades());
      }
      toast.success("Notes actualisées.");
    } catch (error) {
      toast.error(error instanceof Error ? error.message : "Impossible d’actualiser les notes.");
    } finally {
      setRefreshing(false);
    }
  }
  return (
    <>
      <PageTitle
        title="Notes & résultats"
        subtitle={
          role === "etudiant"
            ? "Votre bulletin et vos résultats du semestre."
            : "Évaluation et suivi des résultats de vos étudiants."
        }
        action={
          <div className="flex flex-wrap gap-2">
            {(role === "etudiant" || role === "enseignant") && (
              <Button variant="outline" disabled={refreshing} onClick={() => void refreshNotes()}>
                <RefreshCw />Actualiser
              </Button>
            )}
            {role === "etudiant" && (
              <Button
                variant="outline"
                onClick={() =>
                  downloadReport("Bulletin", [
                    ...s.grades.map(
                      (g) => `${g.subject} : ${g.score}/20 - coefficient ${g.coefficient}`,
                    ),
                    `Moyenne ponderee : ${average}/20`,
                  ])
                }
              >
                <Download />Bulletin PDF
              </Button>
            )}
            {role === "enseignant" && (
              <Button disabled={!noteOptions?.etudiants.length || !noteOptions?.matieres.length} onClick={() => setOpen(true)}>
                <Plus />Saisir une note
              </Button>
            )}
          </div>
        }
      />
      {role === "etudiant" ? (
        <div className="mb-8 flex flex-wrap items-center gap-6 border-y py-7">
          <div>
            <p className="text-xs text-muted-foreground">Moyenne générale pondérée</p>
            <p className="mt-2 font-display text-4xl font-semibold text-primary">
              {average.toLocaleString("fr-FR")}{" "}
              <span className="text-lg text-muted-foreground">/ 20</span>
            </p>
          </div>
          <Status tone={average >= 10 ? "accent" : "primary"}>
            {average >= 10 ? "Semestre validé" : "En cours de validation"}
          </Status>
        </div>
      ) : (
        <p className="mb-5 text-sm text-muted-foreground">
          {s.noteRows.length} note{s.noteRows.length === 1 ? "" : "s"} enregistrée{s.noteRows.length === 1 ? "" : "s"}
        </p>
      )}
      {notesState.loading ? (
        <Empty text="Chargement des notes…" />
      ) : notesState.error ? (
        <p role="alert" className="py-10 text-center text-sm text-destructive">
          {notesState.error}
        </p>
      ) : role === "enseignant" ? (
        s.noteRows.length ? (
          <Table headers={["Étudiant", "Matière", "Note / 20", "Coefficient", "Date"]}>
            {s.noteRows.map((row) => (
              <tr key={row.id}>
                <td className="font-semibold">{row.student}</td>
                <td>{row.subject}</td>
                <td>{row.score}</td>
                <td>{row.coefficient}</td>
                <td>{new Date(row.date).toLocaleDateString("fr-FR")}</td>
              </tr>
            ))}
          </Table>
        ) : (
          <Empty text="Aucune note n’a encore été enregistrée pour vos étudiants." />
        )
      ) : (
        s.grades.length ? (
          <Table headers={["Matière", "Note / 20", "Coefficient", "Résultat"]}>
            {s.grades.map((g, i) => (
              <tr key={i}>
                <td className="font-semibold">{g.subject}</td>
                <td>{g.score}</td>
                <td>{g.coefficient}</td>
                <td>
                  <Status tone={g.score >= 10 ? "accent" : "destructive"}>
                    {g.score >= 10 ? "Validé" : "À améliorer"}
                  </Status>
                </td>
              </tr>
            ))}
          </Table>
        ) : (
          <Empty text="Aucune note n’a encore été publiée." />
        )
      )}
      <ModalForm
        title="Saisir une note"
        open={open}
        onClose={() => setOpen(false)}
        onSubmit={(e) => {
          e.preventDefault();
          const student = noteOptions?.etudiants.find((item) => String(item.id) === studentId);
          const subject = availableNoteSubjects.find((item) => String(item.id) === subjectId);
          if (!student || !subject) {
            toast.error("Sélectionnez un étudiant et une matière valides.");
            return;
          }
          createNote({
            etudiantId: student.id,
            matiereId: subject.id,
            score: Number(score),
            coefficient: Number(coefficient),
          })
            .then((note) => {
              s.setNoteRows((rows) => [note, ...rows.filter((r) => r.id !== note.id)]);
              setOpen(false);
              toast.success("Note enregistrée.");
            })
            .catch((error: unknown) => {
              toast.error(error instanceof Error ? error.message : "Impossible d’enregistrer la note.");
            });
        }}
      >
        <Field label="Coefficient">
          <Input
            type="number"
            min="0.5"
            step="0.5"
            required
            value={coefficient}
            onChange={(event) => setCoefficient(event.target.value)}
          />
        </Field>
        <Field label="Étudiant">
          <select
            aria-label="Étudiant"
            className="h-10 rounded-md border bg-card px-3 text-sm"
            required
            value={studentId}
            onChange={(event) => {
              const nextStudentId = event.target.value;
              const nextStudent = noteOptions?.etudiants.find(
                (item) => String(item.id) === nextStudentId,
              );
              setStudentId(nextStudentId);
              if (!nextStudent?.matiereIds.includes(Number(subjectId))) {
                setSubjectId(String(nextStudent?.matiereIds[0] ?? ""));
              }
            }}
          >
            {noteOptions?.etudiants.map((student) => (
              <option key={student.id} value={student.id}>
                {student.prenom} {student.nom} · {student.classe}
              </option>
            ))}
          </select>
        </Field>
        <Field label="Matière">
          <select
            aria-label="Matière"
            className="h-10 rounded-md border bg-card px-3 text-sm"
            required
            value={subjectId}
            onChange={(event) => setSubjectId(event.target.value)}
          >
            {availableNoteSubjects.map((item) => (
              <option key={item.id} value={item.id}>{item.intitule}</option>
            ))}
          </select>
        </Field>
        <Field label="Note / 20">
          <Input
            type="number"
            min={0}
            max={20}
            step={0.5}
            required
            value={score}
            onChange={(e) => setScore(e.target.value)}
          />
        </Field>
        <p className="text-xs text-muted-foreground">
          Coefficient de la matière : {selectedSubject?.coefficient ?? "—"}
        </p>
      </ModalForm>
    </>
  );
}
export function Planning() {
  const s = useEduTek();
  const sessions = s.seances;
  const [mode, setMode] = useState("Semaine");
  const [offset, setOffset] = useState(0);
  const [detail, setDetail] = useState<Seance | null>(null);
  const [formOpen, setFormOpen] = useState(false);
  const [editing, setEditing] = useState<Seance | null>(null);
  const isAdmin = s.user?.role === "admin";
  const days = sessions.some((x) => x.day === 5) ? DAY_NAMES : DAY_NAMES.slice(0, 5);
  const start = mondayOf(new Date());
  start.setDate(start.getDate() + offset * 7);
  const end = new Date(start);
  end.setDate(start.getDate() + days.length - 1);
  return (
    <>
      <PageTitle title="Emploi du temps" subtitle="Vos séances, salles et classes." />
      {isAdmin && (
        <Button className="mb-5" onClick={() => { setEditing(null); setFormOpen(true); }}>
          Ajouter une séance
        </Button>
      )}
      <SeanceFormDialog open={formOpen} seance={editing} onClose={() => setFormOpen(false)} />
      <div className="mb-7 flex flex-wrap items-center justify-between gap-3">
        <div className="flex items-center gap-2">
          <Button
            variant="outline"
            size="icon"
            title="Période précédente"
            aria-label="Période précédente"
            onClick={() => setOffset((v) => v - (mode === "Mois" ? 4 : 1))}
          >
            <ChevronLeft />
          </Button>
          <h2 className="min-w-44 text-center text-sm font-semibold">
            {mode === "Mois"
              ? start.toLocaleDateString("fr-FR", { month: "long", year: "numeric" })
              : `${start.toLocaleDateString("fr-FR", { day: "numeric", month: "short" })} — ${end.toLocaleDateString("fr-FR", { day: "numeric", month: "short", year: "numeric" })}`}
          </h2>
          <Button
            variant="outline"
            size="icon"
            title="Période suivante"
            aria-label="Période suivante"
            onClick={() => setOffset((v) => v + (mode === "Mois" ? 4 : 1))}
          >
            <ChevronRight />
          </Button>
          <Button variant="ghost" onClick={() => setOffset(0)}>
            Aujourd’hui
          </Button>
        </div>
        <div className="flex gap-1 rounded-md bg-muted p-1">
          {["Semaine", "Mois"].map((v) => (
            <Button
              key={v}
              variant={mode === v ? "outline" : "ghost"}
              size="sm"
              onClick={() => setMode(v)}
            >
              {v}
            </Button>
          ))}
        </div>
      </div>
      {!sessions.length ? (
        <Empty text="Aucune séance n’est planifiée pour le moment." />
      ) : mode === "Semaine" ? (
        <div className="overflow-x-auto">
          <div
            className="grid min-w-[800px] divide-x border-y"
            style={{ gridTemplateColumns: `repeat(${days.length}, minmax(0, 1fr))` }}
          >
            {days.map((day, i) => {
              const date = new Date(start);
              date.setDate(start.getDate() + i);
              return (
                <section key={day} className="px-3 pb-6">
                  <div className="mb-4 border-b py-4 text-center">
                    <h3 className="text-sm font-medium">{day}</h3>
                    <p className="mt-1 text-xs text-muted-foreground">
                      {date.getDate()} {date.toLocaleDateString("fr-FR", { month: "short" })}
                    </p>
                  </div>
                  <div className="grid gap-3">
                    {sessions
                      .filter((x) => x.day === i)
                      .map((x) => (
                        <Button
                          key={x.id}
                          variant="ghost"
                          onClick={() => setDetail(x)}
                          className="h-auto min-h-32 flex-col items-start justify-start whitespace-normal rounded-lg bg-secondary/50 p-4 text-start"
                        >
                          <span className="text-xs text-primary">
                            {x.time} — {x.end}
                          </span>
                          <span className="mt-2 text-sm font-semibold">{x.title}</span>
                          <span className="text-xs text-muted-foreground">{x.group}</span>
                          <span className="mt-2 text-xs">Salle {x.room}</span>
                        </Button>
                      ))}
                  </div>
                </section>
              );
            })}
          </div>
        </div>
      ) : (
        <div className="grid grid-cols-7 overflow-x-auto rounded-lg border">
          {["Lun", "Mar", "Mer", "Jeu", "Ven", "Sam", "Dim"].map((d) => (
            <div key={d} className="bg-muted py-3 text-center text-xs">
              {d}
            </div>
          ))}
          {Array.from({ length: 42 }, (_, i) => {
            const first = new Date(start.getFullYear(), start.getMonth(), 1);
            const num = i - ((first.getDay() + 6) % 7) + 1;
            const valid =
              num > 0 && num <= new Date(start.getFullYear(), start.getMonth() + 1, 0).getDate();
            return (
              <div key={i} className="min-h-24 border-t p-2">
                <p className="text-xs text-muted-foreground">{valid ? num : ""}</p>
                {valid &&
                  i % 7 < 6 &&
                  sessions
                    .filter((x) => x.day === i % 7)
                    .slice(0, 2)
                    .map((x) => (
                      <Button
                        key={x.id}
                        variant="ghost"
                        className="mt-2 h-auto w-full whitespace-normal bg-secondary/40 p-1 text-[10px]"
                        onClick={() => setDetail(x)}
                      >
                        {x.time}
                        <br />
                        {x.title}
                      </Button>
                    ))}
              </div>
            );
          })}
        </div>
      )}
      <ModalForm
        title={detail?.title ?? "Séance"}
        open={!!detail}
        onClose={() => setDetail(null)}
        submit="Fermer"
        onSubmit={(e) => {
          e.preventDefault();
          setDetail(null);
        }}
      >
        <p className="text-sm">{detail?.group}</p>
        <p className="text-sm">
          {detail ? DAY_NAMES[detail.day] : ""} · {detail?.time} — {detail?.end} · Salle{" "}
          {detail?.room}
        </p>
        {s.user?.role === "enseignant" && detail && (
          <p className="text-sm text-muted-foreground">Étudiants : {detail.students.length}</p>
        )}
        {isAdmin && detail && (
          <div className="mt-4 flex gap-2">
            <Button variant="outline" onClick={() => { setEditing(detail); setDetail(null); setFormOpen(true); }}>
              Modifier
            </Button>
            <Button
              variant="outline"
              onClick={async () => {
                if (!window.confirm("Supprimer cette séance et ses feuilles de présence ?")) return;
                try {
                  await deleteSeance(detail.id);
                  s.setSeances((list) => list.filter((x) => x.id !== detail.id));
                  setDetail(null);
                  toast.success("Séance supprimée");
                } catch (error) {
                  toast.error(error instanceof Error ? error.message : "Suppression impossible.");
                }
              }}
            >
              Supprimer
            </Button>
          </div>
        )}
      </ModalForm>
    </>
  );
}
