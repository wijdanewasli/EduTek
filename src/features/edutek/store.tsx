import { createContext, useContext, useEffect, useState, type ReactNode } from "react";
import { api, getToken, roleFromApi, type ApiUser } from "@/lib/api";
import { useApiSync } from "@/lib/api-sync";
import type { AttendanceStatus, Role, RequestStatus } from "./domain";
import type { Seance } from "@/lib/seances-api";
import type { NoteRow } from "@/lib/grades-api";
import type { AttendanceSheet, PresenceLine } from "@/lib/presences-api";
export type SessionUser = {
  id: string;
  email: string;
  role: Role;
  name: string;
  mustChangePassword?: boolean | undefined;
};
export type DocRequest = {
  id: string;
  student: string;
  type: string;
  copies: number;
  reason: string;
  date: string;
  status: RequestStatus;
  response?: string;
};
export type CertRequest = {
  id: string;
  student: string;
  certificate: string;
  motivation: string;
  date: string;
  status: RequestStatus;
  process?: string;
  examDate?: string;
  room?: string;
};
export type Internship = {
  id: string;
  student: string;
  company: string;
  subject: string;
  supervisor: string;
  start: string;
  end: string;
  report?: string;
  reportDate?: string;
  reportStatus: "Non déposé" | "Déposé" | "Validé" | "À corriger";
  feedback?: string;
  defenseDate?: string;
  defenseRoom?: string;
  jury?: string;
  defenseGrade?: number;
};
export type Course = {
  id: string;
  title: string;
  category: string;
  group: string;
  image: string;
  chapters: string[];
  published: boolean;
  students: number;
  progress: number;
};
export type Assignment = {
  id: string;
  title: string;
  course: string;
  courseId?: string;
  deadline: string;
  submitted: number;
  total: number;
  file?: string;
  attachment?: string;
  score?: number;
  comment?: string;
  submittedAt?: string;
  submissionId?: string;
  instructions?: string;
  maxScore?: number;
  submissions?: {
    id: string;
    studentId: string;
    student: string;
    file: string;
    submittedAt: string;
    score?: number;
    comment?: string;
  }[];
};
export type Announcement = {
  id: string;
  title: string;
  body: string;
  group: string;
  date: string;
  attachment?: string;
  target?: "TOUS" | "ENSEIGNANTS" | "ETUDIANTS" | "CLASSE";
  classId?: number | null;
  authorId?: string;
};
export type Person = {
  id: string;
  name: string;
  email: string;
  role: Role;
  group: string;
  active: boolean;
  deleted?: boolean;
  classId?: number | null;
  departmentId?: number | null;
};
export type MessageContact = { id: string; name: string; role: Role };
export type MessageItem = { id: string; text: string; mine: boolean; date: string; read: boolean };
export type AcademicClass = {
  id: number;
  code: string;
  name: string;
  level: number;
  departmentId: number;
  department: string;
  yearId: number;
  year: string;
  students: Person[];
};
export type Department = { id: number; name: string };
export type AcademicYear = { id: number; name: string };
export const sessions = [
  {
    day: 2,
    time: "09:00",
    end: "10:30",
    title: "Algorithmique",
    group: "L2 · Groupe A",
    room: "B12",
    tone: "dark",
  },
  {
    day: 2,
    time: "11:00",
    end: "12:30",
    title: "Bases de données",
    group: "L2 · Groupe B",
    room: "Lab 02",
    tone: "secondary",
  },
  {
    day: 2,
    time: "14:30",
    end: "16:00",
    title: "Développement web",
    group: "L1 · Groupe A",
    room: "A08",
    tone: "light",
  },
  {
    day: 2,
    time: "16:30",
    end: "17:30",
    title: "Travaux dirigés",
    group: "L2 · Groupe A",
    room: "B12",
    tone: "light",
  },
  {
    day: 0,
    time: "09:00",
    end: "10:30",
    title: "Algorithmique",
    group: "L2 · Groupe A",
    room: "B12",
    tone: "secondary",
  },
  {
    day: 1,
    time: "11:00",
    end: "12:30",
    title: "Bases de données",
    group: "L2 · Groupe B",
    room: "Lab 02",
    tone: "secondary",
  },
  {
    day: 3,
    time: "09:00",
    end: "10:30",
    title: "Développement web",
    group: "L1 · Groupe A",
    room: "A08",
    tone: "secondary",
  },
  {
    day: 4,
    time: "14:30",
    end: "16:00",
    title: "Algorithmique",
    group: "L2 · Groupe A",
    room: "B12",
    tone: "secondary",
  },
];
export type Quiz = {
  id: string;
  title: string;
  course: string;
  minutes: number;
  date: string;
  published: boolean;
  targetClasses?: { id: number; name: string }[];
  attempts?: {
    id: string;
    student?: string;
    score: number | null;
    submittedAt: string | null;
    answers?: Record<string, string>;
  }[];
  myAttempt?: {
    score: number | null;
    submittedAt: string | null;
    answers?: Record<string, string>;
  };
  questions: {
    id?: string;
    text: string;
    options: string[];
    correct: string;
    type: "QCM" | "Vrai/Faux" | "Réponse courte";
  }[];
};
function useSampleState() {
  const [role, setRole] = useState<Role>("enseignant");
  const [courses, setCourses] = useState<Course[]>([]);
  const [coursesState, setCoursesState] = useState({ loading: true, error: "" });
  const [assignments, setAssignments] = useState<Assignment[]>([]);
  const [people, setPeople] = useState<Person[]>([]);
  const [quizzes, setQuizzes] = useState<Quiz[]>([]);
  const [attendance, setAttendance] = useState<Record<string, AttendanceStatus>>({});
  const [attendanceHistory, setAttendanceHistory] = useState<
    { date: string; session: string; values: Record<string, AttendanceStatus> }[]
  >([]);
  const [seances, setSeances] = useState<Seance[]>([]);
  const [presenceLines, setPresenceLines] = useState<PresenceLine[]>([]);
  const [attendanceSheets, setAttendanceSheets] = useState<AttendanceSheet[]>([]);
  const [noteRows, setNoteRows] = useState<NoteRow[]>([]);
  const [grades, setGrades] = useState<{ subject: string; score: number; coefficient: number }[]>([]);
  const [classesState, setClassesState] = useState({ loading: true, error: "" });
  const [announcements, setAnnouncements] = useState<Announcement[]>([]);
  const [messages, setMessages] = useState<Record<string, MessageItem[]>>({});
  const [messageContacts, setMessageContacts] = useState<MessageContact[]>([]);
  const [classes, setClasses] = useState<AcademicClass[]>([]);
  const [departments, setDepartments] = useState<Department[]>([]);
  const [academicYears, setAcademicYears] = useState<AcademicYear[]>([]);
  const [resources, setResources] = useState([
    {
      name: "Support — Structures de données.pdf",
      folder: "Algorithmique",
      type: "PDF",
      size: "2,4 Mo",
    },
    {
      name: "Exercices — Modèle relationnel.pdf",
      folder: "Bases de données",
      type: "PDF",
      size: "1,1 Mo",
    },
    {
      name: "Introduction à HTML",
      folder: "Développement web",
      type: "Lien",
      size: "MDN Web Docs",
    },
  ]);
  const [organisations, setOrganisations] = useState({
    classes: [
      "L2 Informatique · Groupe A",
      "L2 Informatique · Groupe B",
      "L1 Informatique · Groupe A",
    ],
    filieres: ["Informatique", "Mathématiques"],
    matieres: ["Algorithmique", "Bases de données", "Développement web"],
    annees: ["2026 – 2027", "2025 – 2026"],
  });
  const [profile, setProfile] = useState({
    name: "Amine Mansour",
    email: "amine.mansour@edutek.example",
    notifications: true,
  });
  const [user, setUserState] = useState<SessionUser | null>(null);
  const [ready, setReady] = useState(false);
  useEffect(() => {
    const expired = () => {
      sessionStorage.removeItem("edutek-user");
      setUserState(null);
    };
    window.addEventListener("edutek:unauthorized", expired);
    const stop = () => window.removeEventListener("edutek:unauthorized", expired);
    if (!getToken()) {
      expired();
      setReady(true);
      return stop;
    }
    api<{ user: ApiUser }>("/api/me")
      .then(({ user: u }) => {
        const name = `${u.prenom} ${u.nom}`;
        setUserState({ id: String(u.id), email: u.email, name,
          role: roleFromApi(u.role),
          mustChangePassword: u.doitChangerMotDePasse === true,
        });
      })
      .catch(expired)
      .finally(() => setReady(true));
    return stop;
  }, []);
  const setUser = (u: SessionUser | null) => {
    setUserState(u);
    if (u) sessionStorage.setItem("edutek-user", JSON.stringify(u));
    else sessionStorage.removeItem("edutek-user");
  };
  const [docRequests, setDocRequests] = useState<DocRequest[]>([]);
  const [certRequests, setCertRequests] = useState<CertRequest[]>([]);
  const [internships, setInternships] = useState<Internship[]>([]);
  useApiSync(user, {
    setClassesState, setCoursesState, setCourses,
    setGrades,
    setAssignments,
    setDocRequests,
    setCertRequests,
    setInternships,
    setQuizzes,
    setAttendance,
    setSeances,
    setPresenceLines,
    setAttendanceSheets,
    setNoteRows,
    setAnnouncements,
    setMessages,
    setMessageContacts,
    setClasses,
    setDepartments,
    setAcademicYears,
    setOrganisations,
    setPeople,
  });
  return {
    user,
    setUser,
    ready,
    docRequests,
    setDocRequests,
    certRequests,
    setCertRequests,
    internships,
    setInternships,
    role,
    setRole,
    courses,
    coursesState,
    classesState,
    setCourses,
    assignments,
    setAssignments,
    people,
    setPeople,
    quizzes,
    setQuizzes,
    attendance,
    setAttendance,
    attendanceHistory,
    setAttendanceHistory,
    seances,
    setSeances,
    presenceLines,
    setPresenceLines,
    attendanceSheets,
    setAttendanceSheets,
    noteRows,
    setNoteRows,
    grades,
    setGrades,
    announcements,
    setAnnouncements,
    messages,
    setMessages,
    messageContacts,
    setMessageContacts,
    classes,
    setClasses,
    departments,
    setDepartments,
    academicYears,
    setAcademicYears,
    resources,
    setResources,
    organisations,
    setOrganisations,
    profile,
    setProfile,
  };
}
type Store = ReturnType<typeof useSampleState>;
const g = globalThis as unknown as { __edutekCtx?: React.Context<Store | null> };
const Context = g.__edutekCtx ?? (g.__edutekCtx = createContext<Store | null>(null));
export function EduTekProvider({ children }: { children: ReactNode }) {
  const value = useSampleState();
  return <Context.Provider value={value}>{children}</Context.Provider>;
}
export function useEduTek() {
  const value = useContext(Context);
  if (!value) throw new Error("EduTek provider missing");
  return value;
}
