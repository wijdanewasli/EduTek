import { api } from '@/lib/api';
import type { Quiz } from '@/features/edutek/store';

type ApiQuestion = {
  id: string;
  enonce: string;
  type: 'QCM' | 'VRAI_FAUX' | 'REPONSE_COURTE';
  options: string[];
  points?: number;
  reponseCorrecte?: string;
};

type ApiQuiz = {
  id: string;
  titre: string;
  statut: string;
  dureeMinutes: number;
  dateLimite: string | null;
  cours: { id: number; intitule: string };
  classesCibles: { id: number; nom: string }[];
  tentatives: {
    id: string;
    dateFin: string | null;
    noteSur20: number | null;
    reponses: Record<string, string>;
    etudiant?: { id: number; nom: string; prenom: string };
  }[];
  questions: ApiQuestion[];
};

type QuizQuestion = Quiz['questions'][number];

export type CreateQuizInput = {
  titre: string;
  coursId: number;
  dureeMinutes: number;
  dateLimite: string;
  classeIds: number[];
};

export type UpdateQuizInput = Pick<CreateQuizInput, 'titre' | 'dureeMinutes' | 'dateLimite' | 'classeIds'>;

export type QuizQuestionInput = Pick<QuizQuestion, 'text' | 'options' | 'correct' | 'type'>;

export type QuizAttemptResult = {
  score: number;
  submittedAt: string | null;
  correctAnswers: Record<string, string>;
};

function mapQuestion(question: ApiQuestion): QuizQuestion {
  return {
    id: question.id,
    text: question.enonce,
    options: question.options,
    correct: question.reponseCorrecte ?? '',
    type: question.type === 'VRAI_FAUX'
      ? 'Vrai/Faux'
      : question.type === 'REPONSE_COURTE'
        ? 'Réponse courte'
        : 'QCM',
  };
}

function mapQuiz(quiz: ApiQuiz): Quiz {
  const myAttempt = (quiz.tentatives ?? []).find((attempt) => !attempt.etudiant && attempt.dateFin);
  return {
    id: quiz.id,
    title: quiz.titre,
    course: quiz.cours.intitule,
    minutes: quiz.dureeMinutes,
    date: quiz.dateLimite ?? '',
    published: quiz.statut === 'PUBLIE',
    targetClasses: (quiz.classesCibles ?? []).map((item) => ({ id: item.id, name: item.nom })),
    attempts: (quiz.tentatives ?? []).map((attempt) => ({
      id: attempt.id,
      ...(attempt.etudiant
        ? { student: `${attempt.etudiant.prenom} ${attempt.etudiant.nom}` }
        : {}),
      score: attempt.noteSur20,
      submittedAt: attempt.dateFin,
      answers: attempt.reponses ?? {},
    })),
    ...(myAttempt
      ? {
          myAttempt: {
            score: myAttempt.noteSur20,
            submittedAt: myAttempt.dateFin,
            answers: myAttempt.reponses ?? {},
          },
        }
      : {}),
    questions: (quiz.questions ?? []).map(mapQuestion),
  };
}

// La liste ne contient pas les questions : on complète avec le détail (et les résultats côté enseignant).
async function fetchQuiz(item: ApiQuiz, teacher: boolean): Promise<Quiz> {
  const { quiz } = await api<{ quiz: Partial<ApiQuiz> }>(`/api/quiz/${item.id}`).catch(() => ({
    quiz: {} as Partial<ApiQuiz>,
  }));
  let tentatives = item.tentatives;
  if (teacher) {
    const { etudiants } = await api<{
      etudiants: {
        etudiant: { id: number; nom: string; prenom: string };
        tentative: ApiQuiz['tentatives'][number] | null;
      }[];
    }>(`/api/quiz/${item.id}/tentatives`);
    tentatives = etudiants.flatMap(({ etudiant, tentative }) =>
      tentative ? [{ ...tentative, etudiant }] : [],
    );
  }
  return mapQuiz({ ...item, ...quiz, tentatives });
}

export async function fetchQuizzes(teacher = false): Promise<Quiz[]> {
  const { quizzes } = await api<{ quizzes: ApiQuiz[] }>('/api/quiz');
  return Promise.all(quizzes.map((item) => fetchQuiz(item, teacher)));
}

export async function createQuiz(input: CreateQuizInput): Promise<Quiz> {
  const { quiz } = await api<{ quiz: ApiQuiz }>('/api/quiz', { method: 'POST', body: JSON.stringify(input) });
  return mapQuiz(quiz);
}

export async function updateQuiz(quizId: string, input: UpdateQuizInput): Promise<Quiz> {
  const { quiz } = await api<{ quiz: ApiQuiz }>(`/api/quiz/${quizId}`, { method: 'PATCH', body: JSON.stringify(input) });
  return mapQuiz(quiz);
}

export async function deleteQuiz(quizId: string): Promise<void> {
  await api(`/api/quiz/${quizId}`, { method: 'DELETE' });
}

// Le backend n'a pas de route par question : on renvoie la liste complète.
async function saveQuestions(quizId: string, change: (list: ApiQuestion[]) => object[]) {
  const { quiz } = await api<{ quiz: ApiQuiz }>(`/api/quiz/${quizId}`);
  const saved = await api<{ quiz: ApiQuiz }>(`/api/quiz/${quizId}`, {
    method: 'PATCH',
    body: JSON.stringify({ questions: change(quiz.questions) }),
  });
  return saved.quiz.questions;
}

export async function addQuizQuestion(quizId: string, input: QuizQuestionInput): Promise<QuizQuestion> {
  const type = input.type === 'Vrai/Faux' ? 'VRAI_FAUX' : input.type === 'Réponse courte' ? 'REPONSE_COURTE' : 'QCM';
  const questions = await saveQuestions(quizId, (list) => [
    ...list,
    { enonce: input.text, type, options: input.options, reponseCorrecte: input.correct },
  ]);
  return mapQuestion(questions[questions.length - 1]!);
}

export async function deleteQuizQuestion(quizId: string, questionId: string): Promise<void> {
  await saveQuestions(quizId, (list) => list.filter((q) => q.id !== questionId));
}

export async function setQuizPublished(quizId: string, published: boolean): Promise<Quiz> {
  const { quiz } = published
    ? await api<{ quiz: ApiQuiz }>(`/api/quiz/${quizId}/publier`, { method: 'POST' })
    : await api<{ quiz: ApiQuiz }>(`/api/quiz/${quizId}`, { method: 'PATCH', body: JSON.stringify({ statut: 'BROUILLON' }) });
  return mapQuiz(quiz);
}

const attemptIds = new Map<string, string>();

export async function startQuizAttempt(quizId: string) {
  const { tentative, quiz } = await api<{
    tentative: { id: string; secondesRestantes: number };
    quiz: ApiQuiz;
  }>(`/api/quiz/${quizId}/tentatives`, { method: 'POST' });
  attemptIds.set(quizId, tentative.id);
  return { seconds: tentative.secondesRestantes, questions: quiz.questions.map(mapQuestion) };
}

export async function submitQuizAttempt(
  quizId: string,
  answers: Record<string, string>,
): Promise<QuizAttemptResult> {
  const { tentative } = await api<{ tentative: { noteSur20: number; dateFin: string | null } }>(
    `/api/tentatives/${attemptIds.get(quizId)}/soumettre`,
    { method: 'POST', body: JSON.stringify({ reponses: answers }) },
  );
  // La correction n'est lisible que si le backend l'autorise.
  const detail = await api<{ quiz: ApiQuiz }>(`/api/quiz/${quizId}`).catch(() => null);
  return {
    score: tentative.noteSur20,
    submittedAt: tentative.dateFin,
    correctAnswers: Object.fromEntries(
      (detail?.quiz.questions ?? []).flatMap((q) => (q.reponseCorrecte ? [[q.id, q.reponseCorrecte]] : [])),
    ),
  };
}
