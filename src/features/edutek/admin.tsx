import { useEffect, useState } from "react";
import { Link } from "@tanstack/react-router";
import { Plus, Download, LockKeyhole, Pencil, Trash2 } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { PageTitle, Field, Select, Status, Table, ModalForm, SearchField, Empty } from "./ui";
import { useEduTek, type Person } from "./store";
import { roleNames, sectionTitles, type Role, type Section } from "./domain";
import { downloadCsv } from "./export";
import { toast } from "sonner";
import { createUser, deleteUser, resetUserPassword, setUserActive, updateUser } from "@/lib/users-api";
import {
  deleteAnnee,
  deleteFiliere,
  deleteMatiere,
  fetchOrganisation,
  saveAnnee,
  saveFiliere,
  saveMatiere,
  type AnneeRecord,
  type FiliereRecord,
  type MatiereRecord,
  type OrganisationData,
} from "@/lib/organisation-api";
export function Users() {
  const s = useEduTek();
  const [query, setQuery] = useState("");
  const [filter, setFilter] = useState("Tous");
  const [open, setOpen] = useState(false);
  const [name, setName] = useState("");
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [role, setRole] = useState<Role>("etudiant");
  const [groupId, setGroupId] = useState("");
  const [saving, setSaving] = useState(false);
  const [editing, setEditing] = useState<Person | null>(null);
  const [editName, setEditName] = useState("");
  const [editEmail, setEditEmail] = useState("");
  const [editGroupId, setEditGroupId] = useState("");
  const [editSaving, setEditSaving] = useState(false);
  const rows = s.people.filter(
    (p) =>
      (p.name + " " + p.email).toLowerCase().includes(query.toLowerCase()) &&
      (filter === "Tous" || roleNames[p.role] === filter),
  );
  const options =
    role === "etudiant"
      ? s.classes.map((item) => ({ id: item.id, name: item.name }))
      : role === "enseignant"
        ? s.departments
        : [];
  const editOptions =
    editing?.role === "etudiant"
      ? s.classes.map((item) => ({ id: item.id, name: item.name }))
      : editing?.role === "enseignant"
        ? s.departments
        : [];
  function defaultGroupId(selectedRole: Role) {
    return String(
      selectedRole === "etudiant"
        ? (s.classes[0]?.id ?? "")
        : selectedRole === "enseignant"
          ? (s.departments[0]?.id ?? "")
          : "",
    );
  }

  async function addUser(e: React.FormEvent) {
    e.preventDefault();
    setSaving(true);
    const parts = name.trim().split(/\s+/);
    const prenom = parts.shift() ?? "";
    const nom = parts.join(" ") || prenom;
    try {
      const result = await createUser({
        role,
        nom,
        prenom,
        email: email.trim().toLowerCase(),
        password,
        ...(role === "etudiant"
          ? { classeId: Number(groupId) }
          : role === "enseignant"
            ? { filiereId: Number(groupId) }
            : {}),
      });
      s.setPeople((users) => [...users, result.user]);
      if (result.user.role === "etudiant" && result.user.classId) {
        s.setClasses((classes) =>
          classes.map((item) =>
            item.id === result.user.classId
              ? { ...item, students: [...item.students, result.user] }
              : item,
          ),
        );
      }
      setOpen(false);
      setName("");
      setEmail("");
      setPassword("");
      toast.success("Utilisateur ajouté");
    } catch (error) {
      toast.error(error instanceof Error ? error.message : "Impossible d’ajouter l’utilisateur");
    } finally {
      setSaving(false);
    }
  }

  const [tempPassword, setTempPassword] = useState<{ name: string; value: string } | null>(null);
  async function resetPassword(person: Person) {
    if (!window.confirm(`Générer un mot de passe provisoire pour ${person.name} ? Ses sessions ouvertes seront fermées.`)) return;
    try {
      setTempPassword({ name: person.name, value: await resetUserPassword(person.id) });
    } catch (error) {
      toast.error(error instanceof Error ? error.message : "Réinitialisation impossible.");
    }
  }

  async function toggleActive(person: Person) {
    try {
      const updated = await setUserActive(person.id, !person.active);
      s.setPeople((users) => users.map((user) => (user.id === updated.id ? updated : user)));
      toast.success(person.active ? "Compte désactivé" : "Compte activé");
    } catch (error) {
      toast.error(error instanceof Error ? error.message : "Impossible de modifier le compte");
    }
  }

  function editPerson(person: Person) {
    setEditing(person);
    setEditName(person.name);
    setEditEmail(person.email);
    setEditGroupId(String(person.classId ?? person.departmentId ?? ""));
  }

  async function saveEdit(e: React.FormEvent) {
    e.preventDefault();
    if (!editing) return;
    const [prenom, ...nomParts] = editName.trim().split(/\s+/);
    if (!prenom) {
      toast.error("Le nom complet est requis");
      return;
    }
    setEditSaving(true);
    try {
      const updated = await updateUser(editing.id, {
        prenom,
        nom: nomParts.join(" ") || prenom,
        email: editEmail.trim().toLowerCase(),
        ...(editing.role === "etudiant"
          ? { classeId: Number(editGroupId) }
          : editing.role === "enseignant"
            ? { filiereId: Number(editGroupId) }
            : {}),
      });
      s.setPeople((users) => users.map((user) => (user.id === updated.id ? updated : user)));
      if (updated.role === "etudiant") {
        s.setClasses((classes) =>
          classes.map((item) => {
            const students = item.students.filter((student) => student.id !== updated.id);
            return item.id === updated.classId
              ? { ...item, students: [...students, updated] }
              : { ...item, students };
          }),
        );
      }
      setEditing(null);
      toast.success("Compte modifié");
    } catch (error) {
      toast.error(error instanceof Error ? error.message : "Impossible de modifier le compte");
    } finally {
      setEditSaving(false);
    }
  }

  async function removePerson(person: Person) {
    if (
      !window.confirm(
        `Supprimer le compte de ${person.name} ? Les données scolaires liées seront conservées.`,
      )
    )
      return;
    try {
      const updated = await deleteUser(person.id);
      s.setPeople((users) => users.map((user) => (user.id === updated.id ? updated : user)));
      toast.success("Compte supprimé; les données scolaires sont conservées");
    } catch (error) {
      toast.error(error instanceof Error ? error.message : "Impossible de supprimer le compte");
    }
  }

  return (
    <>
      <PageTitle
        title="Utilisateurs"
        subtitle="Comptes, rôles, classes et départements."
        action={
          <div className="flex gap-2">
            <Button
              variant="outline"
              onClick={() =>
                downloadCsv("utilisateurs", [
                  ["Nom", "Email", "Rôle", "Classe / département", "Statut"],
                  ...rows.map((p) => [
                    p.name,
                    p.email,
                    roleNames[p.role],
                    p.group,
                    p.deleted ? "Supprimé" : p.active ? "Actif" : "Désactivé",
                  ]),
                ])
              }
            >
              <Download />
              Exporter
            </Button>
            <Button
              onClick={() => {
                setGroupId(defaultGroupId(role));
                setOpen(true);
              }}
            >
              <Plus />
              Ajouter
            </Button>
          </div>
        }
      />
      <div className="mb-6 flex flex-wrap gap-3">
        <SearchField value={query} onChange={setQuery} placeholder="Rechercher un utilisateur…" />
        <Select
          label="Rôle"
          value={filter}
          onChange={setFilter}
          options={["Tous", ...Object.values(roleNames)]}
        />
      </div>
      <Table headers={["Nom", "Email", "Rôle", "Classe / département", "Statut", "Actions"]}>
        {rows.map((p) => (
          <tr key={p.id}>
            <td className="font-semibold">{p.name}</td>
            <td>{p.email}</td>
            <td>
              <Status tone="primary">{roleNames[p.role]}</Status>
            </td>
            <td>{p.group || "Non affecté"}</td>
            <td>
              <Status tone={p.deleted ? "destructive" : p.active ? "accent" : "muted"}>
                {p.deleted ? "Supprimé" : p.active ? "Actif" : "Désactivé"}
              </Status>
            </td>
            <td>
              <div className="flex gap-2">
                <Button
                  variant="outline"
                  size="sm"
                  onClick={() => editPerson(p)}
                  disabled={p.deleted}
                >
                  <Pencil />
                  Modifier
                </Button>
                {!p.deleted && (
                  <Button variant="outline" size="sm" onClick={() => resetPassword(p)}>
                    <LockKeyhole />
                    Mot de passe
                  </Button>
                )}
                <Button variant="outline" size="sm" onClick={() => toggleActive(p)}>
                  {p.deleted ? "Restaurer" : p.active ? "Désactiver" : "Activer"}
                </Button>
                {!p.deleted && (
                  <Button
                    variant="ghost"
                    size="icon"
                    title={`Supprimer ${p.name}`}
                    aria-label={`Supprimer ${p.name}`}
                    onClick={() => removePerson(p)}
                  >
                    <Trash2 />
                  </Button>
                )}
              </div>
            </td>
          </tr>
        ))}
      </Table>
      {!rows.length && <Empty />}
      <ModalForm
        title="Mot de passe provisoire"
        open={!!tempPassword}
        onClose={() => setTempPassword(null)}
        onSubmit={(e) => {
          e.preventDefault();
          setTempPassword(null);
        }}
        submit="Fermer"
      >
        <p className="text-sm">
          Communiquez ce mot de passe à <strong>{tempPassword?.name}</strong>. Il ne sera plus affiché ;
          l’utilisateur devra en choisir un nouveau dès sa connexion.
        </p>
        <p className="select-all rounded-md bg-muted p-3 text-center font-mono text-lg tracking-wider">
          {tempPassword?.value}
        </p>
      </ModalForm>
      <ModalForm
        title="Ajouter un utilisateur"
        open={open}
        onClose={() => setOpen(false)}
        submit={saving ? "Création…" : "Créer"}
        onSubmit={addUser}
      >
        <Field label="Nom complet">
          <Input required value={name} onChange={(e) => setName(e.target.value)} />
        </Field>
        <Field label="Email">
          <Input type="email" required value={email} onChange={(e) => setEmail(e.target.value)} />
        </Field>
        <Field label="Mot de passe">
          <Input
            type="password"
            required
            minLength={8}
            value={password}
            onChange={(e) => setPassword(e.target.value)}
            autoComplete="new-password"
          />
        </Field>
        <Field label="Rôle">
          <select
            aria-label="Rôle du compte"
            className="h-10 rounded-md border bg-card px-3"
            value={role}
            onChange={(e) => {
              const next = e.target.value as Role;
              setRole(next);
              setGroupId(defaultGroupId(next));
            }}
          >
            {Object.entries(roleNames).map(([value, label]) => (
              <option key={value} value={value}>
                {label}
              </option>
            ))}
          </select>
        </Field>
        {role !== "admin" && (
          <Field label={role === "etudiant" ? "Classe" : "Département"}>
            <select
              aria-label="Classe ou département"
              className="h-10 rounded-md border bg-card px-3"
              value={groupId}
              onChange={(e) => setGroupId(e.target.value)}
              required
            >
              <option value="">Sélectionner</option>
              {options.map((item) => (
                <option key={item.id} value={item.id}>
                  {item.name}
                </option>
              ))}
            </select>
          </Field>
        )}
      </ModalForm>
      <ModalForm
        title="Modifier un compte"
        open={!!editing}
        onClose={() => setEditing(null)}
        submit={editSaving ? "Enregistrement…" : "Enregistrer"}
        onSubmit={saveEdit}
      >
        <Field label="Nom complet">
          <Input required value={editName} onChange={(e) => setEditName(e.target.value)} />
        </Field>
        <Field label="Email">
          <Input
            type="email"
            required
            value={editEmail}
            onChange={(e) => setEditEmail(e.target.value)}
          />
        </Field>
        {editing && editing.role !== "admin" && (
          <Field label={editing.role === "etudiant" ? "Classe" : "Département"}>
            <select
              aria-label="Classe ou département"
              className="h-10 rounded-md border bg-card px-3"
              value={editGroupId}
              onChange={(e) => setEditGroupId(e.target.value)}
              required
            >
              <option value="">Sélectionner</option>
              {editOptions.map((item) => (
                <option key={item.id} value={item.id}>
                  {item.name}
                </option>
              ))}
            </select>
          </Field>
        )}
      </ModalForm>
    </>
  );
}
export function Organisation() {
  const s = useEduTek();
  const { setDepartments, setAcademicYears, setOrganisations, setClasses } = s;
  const [tab, setTab] = useState<"classes" | "filieres" | "matieres" | "annees">("classes");
  const [open, setOpen] = useState(false);
  const [saving, setSaving] = useState(false);
  const [editingId, setEditingId] = useState<number | null>(null);
  const [data, setData] = useState<OrganisationData>({ filieres: [], matieres: [], annees: [] });
  const [form, setForm] = useState({
    code: "",
    intitule: "",
    description: "",
    coefficient: "1",
    volumeHoraire: "0",
    semestre: "1",
    filiereId: "",
    libelle: "",
    dateDebut: "",
    dateFin: "",
    courante: false,
  });
  useEffect(() => {
    fetchOrganisation()
      .then((organisation) => {
        setData(organisation);
        setDepartments(
          organisation.filieres.map((filiere) => ({ id: filiere.id, name: filiere.intitule })),
        );
        setAcademicYears(
          organisation.annees.map((annee) => ({ id: annee.id, name: annee.libelle })),
        );
        setOrganisations((current) => ({
          ...current,
          filieres: organisation.filieres.map((filiere) => filiere.intitule),
          matieres: organisation.matieres.map((matiere) => matiere.intitule),
          annees: organisation.annees.map((annee) => annee.libelle),
        }));
      })
      .catch((error: unknown) => {
        toast.error(error instanceof Error ? error.message : "Impossible de charger l’organisation");
      });
  }, [setAcademicYears, setDepartments, setOrganisations]);

  function openCreate() {
    setEditingId(null);
    setForm({
      code: "",
      intitule: "",
      description: "",
      coefficient: "1",
      volumeHoraire: "0",
      semestre: "1",
      filiereId: String(s.departments[0]?.id ?? ""),
      libelle: "",
      dateDebut: "",
      dateFin: "",
      courante: false,
    });
    setOpen(true);
  }

  function openEdit(item: FiliereRecord | MatiereRecord | AnneeRecord) {
    setEditingId(item.id);
    if ("description" in item) {
      setForm({
        ...form,
        code: item.code,
        intitule: item.intitule,
        description: item.description ?? "",
      });
    } else if ("volumeHoraire" in item) {
      setForm({
        ...form,
        code: item.code,
        intitule: item.intitule,
        coefficient: String(item.coefficient),
        volumeHoraire: String(item.volumeHoraire),
        semestre: String(item.semestre),
        filiereId: String(item.filiere.id),
      });
    } else {
      setForm({
        ...form,
        libelle: item.libelle,
        dateDebut: item.dateDebut,
        dateFin: item.dateFin,
        courante: item.courante,
      });
    }
    setOpen(true);
  }

  async function submitOrganisation(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    setSaving(true);
    try {
      if (tab === "filieres") {
        const filiere = await saveFiliere({
          code: form.code.trim(),
          intitule: form.intitule.trim(),
          description: form.description.trim() || null,
        }, editingId ?? undefined);
        setData((current) => ({
          ...current,
          filieres: current.filieres.some((item) => item.id === filiere.id)
            ? current.filieres.map((item) => item.id === filiere.id ? filiere : item)
            : [...current.filieres, filiere],
          matieres: current.matieres.map((item) =>
            item.filiere.id === filiere.id
              ? { ...item, filiere: { ...item.filiere, intitule: filiere.intitule } }
              : item,
          ),
        }));
        s.setDepartments((current) => current.some((item) => item.id === filiere.id)
          ? current.map((item) => item.id === filiere.id ? { id: filiere.id, name: filiere.intitule } : item)
          : [...current, { id: filiere.id, name: filiere.intitule }]);
        setClasses((current) => current.map((item) =>
          item.departmentId === filiere.id ? { ...item, department: filiere.intitule } : item,
        ));
        s.setOrganisations((current) => ({
          ...current,
          filieres: data.filieres.some((item) => item.id === filiere.id)
            ? data.filieres.map((item) => item.id === filiere.id ? filiere.intitule : item.intitule)
            : [...current.filieres, filiere.intitule],
        }));
      } else if (tab === "matieres") {
        const matiere = await saveMatiere({
          code: form.code.trim(),
          intitule: form.intitule.trim(),
          coefficient: Number(form.coefficient),
          volumeHoraire: Number(form.volumeHoraire),
          semestre: Number(form.semestre),
          filiereId: Number(form.filiereId),
        }, editingId ?? undefined);
        setData((current) => ({
          ...current,
          matieres: current.matieres.some((item) => item.id === matiere.id)
            ? current.matieres.map((item) => item.id === matiere.id ? matiere : item)
            : [...current.matieres, matiere],
        }));
        s.setOrganisations((current) => ({
          ...current,
          matieres: data.matieres.some((item) => item.id === matiere.id)
            ? data.matieres.map((item) => item.id === matiere.id ? matiere.intitule : item.intitule)
            : [...current.matieres, matiere.intitule],
        }));
      } else if (tab === "annees") {
        const annee = await saveAnnee({
          libelle: form.libelle.trim(),
          dateDebut: form.dateDebut,
          dateFin: form.dateFin,
          courante: form.courante,
        }, editingId ?? undefined);
        setData((current) => {
          const years = current.annees.some((item) => item.id === annee.id)
            ? current.annees.map((item) => item.id === annee.id ? annee : item)
            : [...current.annees, annee];
          return {
            ...current,
            annees: years.map((item) =>
              item.id === annee.id ? annee : annee.courante ? { ...item, courante: false } : item,
            ),
          };
        });
        setClasses((current) => current.map((item) =>
          item.yearId === annee.id ? { ...item, year: annee.libelle } : item,
        ));
        s.setAcademicYears((current) => current.some((item) => item.id === annee.id)
          ? current.map((item) => item.id === annee.id ? { id: annee.id, name: annee.libelle } : item)
          : [...current, { id: annee.id, name: annee.libelle }]);
        s.setOrganisations((current) => ({
          ...current,
          annees: data.annees.some((item) => item.id === annee.id)
            ? data.annees.map((item) => item.id === annee.id ? annee.libelle : item.libelle)
            : [...current.annees, annee.libelle],
        }));
      }
      setOpen(false);
      toast.success(editingId ? "Élément modifié" : "Élément ajouté");
    } catch (error) {
      toast.error(error instanceof Error ? error.message : "Impossible d’enregistrer cet élément");
    } finally {
      setSaving(false);
    }
  }

  async function removeOrganisation(item: FiliereRecord | MatiereRecord | AnneeRecord) {
    const label = "libelle" in item ? item.libelle : item.intitule;
    if (!window.confirm(`Supprimer « ${label} » ?`)) return;
    try {
      if ("description" in item) {
        await deleteFiliere(item.id);
        setData((current) => ({ ...current, filieres: current.filieres.filter((value) => value.id !== item.id) }));
        s.setDepartments((current) => current.filter((value) => value.id !== item.id));
        s.setOrganisations((current) => ({
          ...current,
          filieres: current.filieres.filter((value) => value !== item.intitule),
        }));
      } else if ("volumeHoraire" in item) {
        await deleteMatiere(item.id);
        setData((current) => ({ ...current, matieres: current.matieres.filter((value) => value.id !== item.id) }));
        s.setOrganisations((current) => ({
          ...current,
          matieres: current.matieres.filter((value) => value !== item.intitule),
        }));
      } else {
        await deleteAnnee(item.id);
        setData((current) => ({ ...current, annees: current.annees.filter((value) => value.id !== item.id) }));
        s.setAcademicYears((current) => current.filter((value) => value.id !== item.id));
        s.setOrganisations((current) => ({
          ...current,
          annees: current.annees.filter((value) => value !== item.libelle),
        }));
      }
      toast.success("Élément supprimé");
    } catch (error) {
      toast.error(error instanceof Error ? error.message : "Impossible de supprimer cet élément");
    }
  }

  const labels = {
    classes: "Classes",
    filieres: "Filières",
    matieres: "Matières",
    annees: "Années scolaires",
  };
  return (
    <>
      <PageTitle
        title="Organisation"
        subtitle="Structure pédagogique et années scolaires."
        action={
          tab === "classes" ? (
            <Button asChild>
              <Link to="/$role/classes" params={{ role: "admin" }}>
                <Plus />
                Gérer les classes
              </Link>
            </Button>
          ) : (
            <Button onClick={openCreate}>
              <Plus />
              Ajouter
            </Button>
          )
        }
      />
      <div className="mb-6 flex flex-wrap border-b">
        {(Object.keys(labels) as (keyof typeof labels)[]).map((k) => (
          <Button
            key={k}
            variant="ghost"
            className={`rounded-none ${tab === k ? "border-b-2 border-primary text-primary" : ""}`}
            onClick={() => setTab(k)}
          >
            {labels[k]}
          </Button>
        ))}
      </div>
      {tab !== "classes" && (
        <Table headers={tab === "annees" ? ["Année", "Période", "Statut", "Actions"] : tab === "matieres" ? ["Code", "Intitulé", "Filière · semestre", "Actions"] : ["Code", "Intitulé", "Description", "Actions"]}>
          {tab === "filieres" && data.filieres.map((item) => (
            <tr key={item.id}>
              <td>{item.code}</td><td className="font-semibold">{item.intitule}</td><td>{item.description || "—"}</td>
              <td><div className="flex gap-2"><Button variant="outline" size="sm" onClick={() => openEdit(item)}><Pencil />Modifier</Button><Button variant="ghost" size="icon" aria-label={`Supprimer ${item.intitule}`} onClick={() => removeOrganisation(item)}><Trash2 /></Button></div></td>
            </tr>
          ))}
          {tab === "matieres" && data.matieres.map((item) => (
            <tr key={item.id}>
              <td>{item.code}</td><td className="font-semibold">{item.intitule}</td><td>{item.filiere.intitule} · S{item.semestre}</td>
              <td><div className="flex gap-2"><Button variant="outline" size="sm" onClick={() => openEdit(item)}><Pencil />Modifier</Button><Button variant="ghost" size="icon" aria-label={`Supprimer ${item.intitule}`} onClick={() => removeOrganisation(item)}><Trash2 /></Button></div></td>
            </tr>
          ))}
          {tab === "annees" && data.annees.map((item) => (
            <tr key={item.id}>
              <td className="font-semibold">{item.libelle}</td><td>{item.dateDebut} – {item.dateFin}</td><td><Status tone={item.courante ? "accent" : "muted"}>{item.courante ? "Année en cours" : "Archivée"}</Status></td>
              <td><div className="flex gap-2"><Button variant="outline" size="sm" onClick={() => openEdit(item)}><Pencil />Modifier</Button><Button variant="ghost" size="icon" aria-label={`Supprimer ${item.libelle}`} onClick={() => removeOrganisation(item)}><Trash2 /></Button></div></td>
            </tr>
          ))}
        </Table>
      )}
      <ModalForm
        title={`${editingId ? "Modifier" : "Ajouter"} · ${labels[tab]}`}
        open={open && tab !== "classes"}
        onClose={() => setOpen(false)}
        submit={saving ? "Enregistrement…" : editingId ? "Enregistrer" : "Créer"}
        onSubmit={submitOrganisation}
      >
        {tab === "annees" ? (
          <>
            <Field label="Libellé">
              <Input required maxLength={20} value={form.libelle} onChange={(e) => setForm({ ...form, libelle: e.target.value })} />
            </Field>
            <Field label="Date de début">
              <Input required type="date" value={form.dateDebut} onChange={(e) => setForm({ ...form, dateDebut: e.target.value })} />
            </Field>
            <Field label="Date de fin">
              <Input required type="date" min={form.dateDebut} value={form.dateFin} onChange={(e) => setForm({ ...form, dateFin: e.target.value })} />
            </Field>
            <Field label="Année académique en cours">
              <input type="checkbox" checked={form.courante} onChange={(e) => setForm({ ...form, courante: e.target.checked })} />
            </Field>
          </>
        ) : (
          <>
            <Field label="Code">
              <Input required maxLength={20} value={form.code} onChange={(e) => setForm({ ...form, code: e.target.value })} />
            </Field>
            <Field label="Intitulé">
              <Input required maxLength={150} value={form.intitule} onChange={(e) => setForm({ ...form, intitule: e.target.value })} />
            </Field>
            {tab === "filieres" ? (
              <Field label="Description">
                <Input value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} />
              </Field>
            ) : (
              <>
                <Field label="Coefficient">
                  <Input required type="number" min="0.01" step="0.01" value={form.coefficient} onChange={(e) => setForm({ ...form, coefficient: e.target.value })} />
                </Field>
                <Field label="Volume horaire">
                  <Input required type="number" min="0" step="1" value={form.volumeHoraire} onChange={(e) => setForm({ ...form, volumeHoraire: e.target.value })} />
                </Field>
                <Field label="Semestre">
                  <select className="h-10 rounded-md border bg-card px-3" value={form.semestre} onChange={(e) => setForm({ ...form, semestre: e.target.value })}><option value="1">Semestre 1</option><option value="2">Semestre 2</option></select>
                </Field>
                <Field label="Filière">
                  <select className="h-10 rounded-md border bg-card px-3" required value={form.filiereId} onChange={(e) => setForm({ ...form, filiereId: e.target.value })}><option value="">Sélectionner</option>{s.departments.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select>
                </Field>
              </>
            )}
          </>
        )}
      </ModalForm>
    </>
  );
}
export function PhaseTwo({ section }: { section: Section }) {
  return (
    <>
      <PageTitle title={sectionTitles[section]} />
      <div className="max-w-xl border-y py-10">
        <LockKeyhole className="mb-5 text-primary" size={30} />
        <Status tone="primary">Phase 2</Status>
        <h2 className="mt-4 text-xl font-semibold">Disponible dans une prochaine phase</h2>
        <p className="mt-3 text-sm leading-7 text-muted-foreground">
          {section === "assistant"
            ? "Les assistants IA ne font pas partie du MVP."
            : section === "scolarite"
              ? "Les paiements en ligne, échéanciers et reçus seront intégrés en phase 2."
              : section === "certificats"
                ? "Les certificats et badges seront intégrés en phase 2."
                : "Les analyses avancées seront intégrées en phase 2."}
        </p>
      </div>
    </>
  );
}
