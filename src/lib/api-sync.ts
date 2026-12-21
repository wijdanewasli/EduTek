import { useEffect, type Dispatch, type SetStateAction } from "react";
import algorithmImage from "@/assets/algorithmique.jpg";
import databaseImage from "@/assets/database.jpg";
import { getToken } from "@/lib/api";
import { fetchAssignments } from "@/lib/assignments-api";
import { fetchClasses } from "@/lib/classes-api";
import { fetchOrganisation } from "@/lib/organisation-api";
import { fetchAnnouncements, fetchMessageContacts, fetchMessages } from "@/lib/communications-api";
import { fetchCertifications } from "@/lib/certifications-api";
import { fetchCourses } from "@/lib/courses-api";
import { fetchGrades } from "@/lib/grades-api";
import { fetchStages } from "@/lib/stages-api";
import { fetchDemandes } from "@/lib/scolarite-api";
import { fetchUsers } from "@/lib/users-api";
import { fetchSeances, type Seance } from "@/lib/seances-api";
import { fetchPresences, type AttendanceSheet, type PresenceLine } from "@/lib/presences-api";
import { fetchQuizzes } from "@/lib/quizzes-api";
import type {
  Assignment,
  CertRequest,
  Course,
  DocRequest,
  Internship,
  Person,
  Quiz,
  SessionUser,
} from "@/features/edutek/store";
import { toast } from "sonner";

type Setters = {
  setCourses: Dispatch<SetStateAction<Course[]>>;
  setCoursesState: Dispatch<SetStateAction<{ loading: boolean; error: string }>>;
  setInternships: Dispatch<SetStateAction<Internship[]>>;
  setClassesState: Dispatch<SetStateAction<{ loading: boolean; error: string }>>;
  setGrades: Dispatch<SetStateAction<{ subject: string; score: number; coefficient: number }[]>>;
  setAssignments: Dispatch<SetStateAction<Assignment[]>>;
  setDocRequests: Dispatch<SetStateAction<DocRequest[]>>;
  setCertRequests: Dispatch<SetStateAction<CertRequest[]>>;
  setPeople: Dispatch<SetStateAction<Person[]>>;
  setQuizzes: Dispatch<SetStateAction<Quiz[]>>;
  setAnnouncements: Dispatch<SetStateAction<import("@/features/edutek/store").Announcement[]>>;
  setMessages: Dispatch<
    SetStateAction<Record<string, import("@/features/edutek/store").MessageItem[]>>
  >;
  setMessageContacts: Dispatch<SetStateAction<import("@/features/edutek/store").MessageContact[]>>;
  setClasses: Dispatch<SetStateAction<import("@/features/edutek/store").AcademicClass[]>>;
  setDepartments: Dispatch<SetStateAction<import("@/features/edutek/store").Department[]>>;
  setAcademicYears: Dispatch<SetStateAction<import("@/features/edutek/store").AcademicYear[]>>;
  setSeances: Dispatch<SetStateAction<Seance[]>>;
  setPresenceLines: Dispatch<SetStateAction<PresenceLine[]>>;
  setAttendanceSheets: Dispatch<SetStateAction<AttendanceSheet[]>>;
  setOrganisations: Dispatch<
    SetStateAction<{ classes: string[]; filieres: string[]; matieres: string[]; annees: string[] }>
  >;
} & Record<string, unknown>;

export function useApiSync(user: SessionUser | null, set: Setters) {
  useEffect(() => {
    if (!user || !getToken()) return;

    const reportSyncError = (resource: string, error: unknown) => {
      console.error(`Failed to sync ${resource} from the API`, error);
      toast.error(`Impossible de charger ${resource} depuis le serveur.`);
    };

    set.setCourses([]);
    set.setCoursesState({ loading: true, error: "" });
    fetchCourses()
      .then((list) => {
        set.setCourses(
          list.map((c) => ({
            ...c,
            image: c.category.startsWith("BASES") ? databaseImage : algorithmImage,
          })),
        );
        set.setCoursesState({ loading: false, error: "" });
      })
      .catch((error: unknown) => {
        const message = error instanceof Error ? error.message : "Serveur injoignable.";
        set.setCoursesState({ loading: false, error: message });
        reportSyncError("les cours", error);
      });

    set.setClassesState({ loading: true, error: "" });
    fetchClasses()
      .then((classes) => {
        set.setClasses(classes);
        set.setClassesState({ loading: false, error: "" });
        set.setOrganisations((current) => ({
          ...current,
          classes: classes.map((item) => item.name),
        }));
      })
      .catch((error: unknown) => {
        const message = error instanceof Error ? error.message : "Serveur injoignable.";
        set.setClassesState({ loading: false, error: message });
        reportSyncError("les classes", error);
      });

    fetchAnnouncements()
      .then((items) => set.setAnnouncements(items))
      .catch((error: unknown) => reportSyncError("les annonces", error));

    Promise.all([fetchMessageContacts(), user.id ? fetchMessages(user.id) : Promise.resolve({})])
      .then(([contacts, messages]) => {
        set.setMessageContacts(contacts);
        set.setMessages(messages);
      })
      .catch((error: unknown) => reportSyncError("les messages", error));

    if (user.role === "admin") {
      fetchOrganisation()
        .then(({ filieres, matieres, annees }) => {
          set.setDepartments(filieres.map((filiere) => ({ id: filiere.id, name: filiere.intitule })));
          set.setAcademicYears(annees.map((annee) => ({ id: annee.id, name: annee.libelle })));
          set.setOrganisations((current) => ({
            ...current,
            filieres: filieres.map((filiere) => filiere.intitule),
            matieres: matieres.map((matiere) => matiere.intitule),
            annees: annees.map((annee) => annee.libelle),
          }));
        })
        .catch((error: unknown) => reportSyncError("l’organisation pédagogique", error));
    }

    if (user.role === "etudiant") {
      fetchGrades()
        .then((list) => set.setGrades(list))
        .catch((error: unknown) => reportSyncError("les notes", error));
    }

    if (user.role !== "admin") {
      fetchSeances()
        .then((list) => set.setSeances(list))
        .catch((error: unknown) => reportSyncError("l’emploi du temps", error));
      fetchPresences(user.role)
        .then(({ lines, sheets }) => {
          set.setPresenceLines(lines);
          set.setAttendanceSheets(sheets);
        })
        .catch((error: unknown) => reportSyncError("les présences", error));
      fetchAssignments(user.role !== "etudiant")
        .then((list) => set.setAssignments(list))
        .catch((error: unknown) => reportSyncError("les devoirs", error));
      fetchQuizzes(user.role !== "etudiant")
        .then((list) => set.setQuizzes(list))
        .catch((error: unknown) => reportSyncError("les quiz", error));
    }

    fetchStages()
      .then((list) => set.setInternships(list))
      .catch((error: unknown) => reportSyncError("les stages", error));

    if (user.role === "etudiant" || user.role === "admin") {
      fetchDemandes()
        .then((list) => set.setDocRequests(list))
        .catch((error: unknown) => reportSyncError("les demandes de documents", error));
      fetchCertifications()
        .then((list) => set.setCertRequests(list))
        .catch((error: unknown) => reportSyncError("les demandes de certification", error));
    }

    if (user.role === "admin") {
      fetchUsers()
        .then((list) => set.setPeople(list))
        .catch((error: unknown) => reportSyncError("les utilisateurs", error));
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [user]);
}
