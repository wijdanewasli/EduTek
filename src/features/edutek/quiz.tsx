import { useCallback, useEffect, useRef, useState } from 'react';
import { Plus, Clock3, Play, Check, Pencil, Trash2, RefreshCw } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageTitle, Field, Select, Status, ModalForm, Empty } from './ui';
import { useEduTek, type Quiz } from './store';
import { quizScore, type Role } from './domain';
import { toast } from 'sonner';
import { fetchCourses } from '@/lib/courses-api';
import { fetchClasses } from '@/lib/classes-api';
import {
  addQuizQuestion,
  createQuiz,
  deleteQuiz,
  deleteQuizQuestion,
  fetchQuizzes,
  setQuizPublished,
  submitQuizAttempt,
  startQuizAttempt,
  updateQuiz,
} from '@/lib/quizzes-api';

function defaultQuizDate(): string {
  const date = new Date();
  date.setDate(date.getDate() + 7);
  date.setHours(10, 0, 0, 0);
  return new Date(date.getTime() - date.getTimezoneOffset() * 60_000).toISOString().slice(0, 16);
}

export function Quizzes({ role }: { role: Role }) {
  const s = useEduTek();
  const setQuizzes = s.setQuizzes;
  const [open, setOpen] = useState(false);
  const [title, setTitle] = useState('');
  const [minutes, setMinutes] = useState('15');
  const [date, setDate] = useState(defaultQuizDate);
  const [courseId, setCourseId] = useState('');
  const [availableCourses, setAvailableCourses] = useState<
    { id: string; title: string; group: string }[]
  >([]);
  const [allClasses, setAllClasses] = useState<{ id: number; name: string }[]>([]);
  const availableClasses = allClasses.filter((item) =>
    availableCourses.some((course) => course.group === item.name),
  );
  const [targetClassIds, setTargetClassIds] = useState<string[]>([]);
  const [active, setActive] = useState<Quiz | null>(null);
  const [answers, setAnswers] = useState<string[]>([]);
  const [seconds, setSeconds] = useState(0);
  const [finished, setFinished] = useState(false);
  const [score, setScore] = useState<number | null>(null);
  const [correctAnswers, setCorrectAnswers] = useState<Record<string, string>>({});
  const [submitting, setSubmitting] = useState(false);
  const [loadingCourses, setLoadingCourses] = useState(role === 'enseignant');
  const [refreshingQuizzes, setRefreshingQuizzes] = useState(false);
  const [savingQuiz, setSavingQuiz] = useState(false);
  const [savingQuestion, setSavingQuestion] = useState(false);
  const [publishingQuizId, setPublishingQuizId] = useState<string | null>(null);
  const [question, setQuestion] = useState('');
  const [correct, setCorrect] = useState('');
  const [type, setType] = useState<'QCM' | 'Vrai/Faux' | 'Réponse courte'>('QCM');
  const [options, setOptions] = useState('');
  const [edit, setEdit] = useState<Quiz | null>(null);
  const [editingQuiz, setEditingQuiz] = useState<Quiz | null>(null);
  const [resultsFor, setResultsFor] = useState<Quiz | null>(null);
  const autoSubmitted = useRef(false);

  useEffect(() => {
    if (role !== 'enseignant') return;
    let active = true;
    setLoadingCourses(true);
    fetchCourses()
      .then((courses) => {
        if (!active) return;
        setAvailableCourses(courses.map((course) => ({
          id: course.id,
          title: course.title,
          group: course.group,
        })));
      })
      .catch((error: unknown) => {
        if (active) toast.error(error instanceof Error ? error.message : 'Impossible de charger les cours.');
      })
      .finally(() => {
        if (active) setLoadingCourses(false);
      });
    fetchClasses()
      .then((classes) => {
        if (active) setAllClasses(classes.map((item) => ({ id: item.id, name: item.name })));
      })
      .catch((error: unknown) => {
        if (active) toast.error(error instanceof Error ? error.message : 'Impossible de charger les classes.');
      });
    fetchQuizzes(role === 'enseignant')
      .then((quizzes) => {
        if (active) setQuizzes(quizzes);
      })
      .catch((error: unknown) => {
        if (active) toast.error(error instanceof Error ? error.message : 'Impossible de charger les quiz.');
      });
    return () => {
      active = false;
    };
  }, [role, setQuizzes]);

  function openCreateForm() {
    const firstCourse = availableCourses[0];
    if (!firstCourse) {
      toast.error('Vous devez créer un cours avant de créer un quiz.');
      return;
    }
    const courseClass = availableClasses.find((item) => item.name === firstCourse.group);
    setEditingQuiz(null);
    setTitle('');
    setMinutes('15');
    setDate(defaultQuizDate());
    setCourseId(firstCourse.id);
    setTargetClassIds(courseClass ? [String(courseClass.id)] : []);
    setOpen(true);
  }

  async function createQuizFormSubmit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();

    setSavingQuiz(true);
    try {
      const input = {
        titre: title.trim(),
        dureeMinutes: Number(minutes),
        dateLimite: date,
        classeIds: targetClassIds.map(Number),
      };
      const quiz = editingQuiz
        ? await updateQuiz(editingQuiz.id, input)
        : await createQuiz({ ...input, coursId: Number(courseId) });
      setQuizzes((previous) => editingQuiz
        ? previous.map((item) => item.id === quiz.id ? quiz : item)
        : [...previous, quiz]);
      setOpen(false);
      setEditingQuiz(null);
      setTitle('');
      toast.success(editingQuiz ? 'Quiz modifié.' : 'Quiz enregistré en brouillon.');
    } catch (error) {
      toast.error(error instanceof Error ? error.message : 'Impossible de créer le quiz.');
    } finally {
      setSavingQuiz(false);
    }
  }

  async function addQuestionFormSubmit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!edit) return;

    const questionOptions = type === 'Réponse courte'
      ? []
      : type === 'Vrai/Faux'
        ? ['Vrai', 'Faux']
        : options.split(';').map((option) => option.trim()).filter(Boolean);

    setSavingQuestion(true);
    try {
      const createdQuestion = await addQuizQuestion(edit.id, {
        text: question.trim(),
        correct: correct.trim(),
        type,
        options: questionOptions,
      });
      setQuizzes((previous) => previous.map((quiz) => quiz.id === edit.id
        ? { ...quiz, questions: [...quiz.questions, createdQuestion] }
        : quiz));
      setEdit(null);
      setQuestion('');
      setCorrect('');
      setOptions('');
      toast.success('Question enregistrée dans le backend.');
    } catch (error) {
      toast.error(error instanceof Error ? error.message : 'Impossible d’ajouter la question.');
    } finally {
      setSavingQuestion(false);
    }
  }

  async function togglePublished(quiz: Quiz) {
    setPublishingQuizId(quiz.id);
    try {
      const updatedQuiz = await setQuizPublished(quiz.id, !quiz.published);
      setQuizzes((previous) => previous.map((item) => item.id === quiz.id ? updatedQuiz : item));
      toast.success(updatedQuiz.published ? 'Quiz publié.' : 'Quiz remis en brouillon.');
    } catch (error) {
      toast.error(error instanceof Error ? error.message : 'Impossible de modifier le statut du quiz.');
    } finally {
      setPublishingQuizId(null);
    }
  }

  async function refreshQuizzes() {
    setRefreshingQuizzes(true);
    try {
      const quizzes = await fetchQuizzes(role !== 'etudiant');
      setQuizzes(quizzes);
      setResultsFor((current) => current
        ? quizzes.find((quiz) => quiz.id === current.id) ?? null
        : null);
      toast.success('Liste des quiz actualisée.');
    } catch (error) {
      toast.error(error instanceof Error ? error.message : 'Impossible d’actualiser les quiz.');
    } finally {
      setRefreshingQuizzes(false);
    }
  }

  function editQuiz(quiz: Quiz) {
    setEditingQuiz(quiz);
    setTitle(quiz.title);
    setMinutes(String(quiz.minutes));
    setDate(quiz.date.replace(' ', 'T').slice(0, 16));
    setTargetClassIds((quiz.targetClasses ?? []).map((item) => String(item.id)));
    setOpen(true);
  }

  async function removeQuiz(quiz: Quiz) {
    if (!window.confirm(`Supprimer le quiz « ${quiz.title} » ?`)) return;
    try {
      await deleteQuiz(quiz.id);
      setQuizzes((previous) => previous.filter((item) => item.id !== quiz.id));
      toast.success('Quiz supprimé.');
    } catch (error) {
      toast.error(error instanceof Error ? error.message : 'Impossible de supprimer le quiz.');
    }
  }

  async function removeQuestion(quiz: Quiz, questionId: string) {
    if (!window.confirm('Supprimer cette question ?')) return;
    try {
      await deleteQuizQuestion(quiz.id, questionId);
      setQuizzes((previous) => previous.map((item) => item.id === quiz.id
        ? { ...item, questions: item.questions.filter((question) => question.id !== questionId) }
        : item));
      toast.success('Question supprimée.');
    } catch (error) {
      toast.error(error instanceof Error ? error.message : 'Impossible de supprimer la question.');
    }
  }

  const submitQuiz = useCallback(async () => {
    if (!active || finished || submitting) return;

    if (role !== 'etudiant') {
      const localCorrections: Record<string, string> = {};
      active.questions.forEach((item) => {
        if (item.id) localCorrections[item.id] = item.correct;
      });
      setCorrectAnswers(localCorrections);
      setScore(quizScore(answers, active.questions.map((item) => item.correct)));
      setFinished(true);
      return;
    }

    if (active.questions.some((item) => !item.id)) {
      toast.error('Ce quiz ne vient pas du backend et ne peut pas être enregistré.');
      return;
    }

    const submittedAnswers: Record<string, string> = {};
    active.questions.forEach((item, index) => {
      if (item.id) submittedAnswers[item.id] = answers[index] ?? '';
    });

    setSubmitting(true);
    try {
      const result = await submitQuizAttempt(active.id, submittedAnswers);
      setScore(result.score);
      setCorrectAnswers(result.correctAnswers);
      setQuizzes((previous) => previous.map((quiz) => quiz.id === active.id
        ? {
            ...quiz,
            myAttempt: {
              score: result.score,
              submittedAt: result.submittedAt,
              answers: submittedAnswers,
            },
            questions: quiz.questions.map((question) => question.id
              ? { ...question, correct: result.correctAnswers[question.id] ?? question.correct }
              : question),
          }
        : quiz));
      setFinished(true);
      toast.success('Réponses enregistrées dans le backend.');
    } catch (error) {
      toast.error(error instanceof Error ? error.message : 'Impossible d’enregistrer vos réponses.');
    } finally {
      setSubmitting(false);
    }
  }, [active, answers, finished, role, setQuizzes, submitting]);

  useEffect(() => {
    if (!active || finished || role !== 'etudiant') return;
    if (seconds === 0) {
      if (!autoSubmitted.current) {
        autoSubmitted.current = true;
        void submitQuiz();
      }
      return;
    }
    const timer = setTimeout(() => setSeconds((value) => Math.max(0, value - 1)), 1000);
    return () => clearTimeout(timer);
  }, [active, finished, role, seconds, submitQuiz]);

  async function start(quiz: Quiz) {
    if (role === 'etudiant' && !quiz.myAttempt) {
      try {
        const attempt = await startQuizAttempt(quiz.id);
        autoSubmitted.current = false;
        setAnswers([]);
        setSeconds(attempt.seconds);
        setFinished(false);
        setScore(null);
        setCorrectAnswers({});
        setActive({ ...quiz, questions: attempt.questions });
      } catch (error) {
        toast.error(error instanceof Error ? error.message : 'Impossible de démarrer le quiz.');
      }
      return;
    }
    autoSubmitted.current = false;
    setActive(quiz);
    if (role === 'etudiant' && quiz.myAttempt) {
      setAnswers(quiz.questions.map((item) =>
        item.id ? quiz.myAttempt?.answers?.[item.id] ?? '' : '',
      ));
      setSeconds(0);
      setFinished(true);
      setScore(quiz.myAttempt.score);
      setCorrectAnswers(Object.fromEntries(
        quiz.questions.filter((item) => item.id).map((item) => [item.id, item.correct]),
      ));
    } else {
      setAnswers([]);
      setSeconds(quiz.minutes * 60);
      setFinished(false);
      setScore(null);
      setCorrectAnswers({});
    }
  }

  if (active) {
    return (
      <>
        <PageTitle
          title={active.title}
          subtitle={active.course}
          action={<Button variant="outline" onClick={() => setActive(null)}>Retour aux quiz</Button>}
        />
        <div className="mb-6 flex flex-wrap items-center gap-4">
          <Status tone={finished ? 'accent' : 'primary'}>
            {finished ? 'Terminé' : role === 'etudiant' ? 'En cours' : 'Aperçu enseignant'}
          </Status>
          <span className="flex items-center gap-2 text-sm">
            <Clock3 size={17} />
            {String(Math.floor(seconds / 60)).padStart(2, '0')}:{String(seconds % 60).padStart(2, '0')}
          </span>
          <span className="text-sm text-muted-foreground">{active.questions.length} questions</span>
        </div>
        {finished && (
          <div className="mb-7 rounded-lg bg-accent/40 p-6">
            <h2 className="text-xl font-semibold">Votre résultat</h2>
            <p className="mt-3 font-display text-4xl font-semibold">
              {score ?? 0} <span className="text-lg">/ 20</span>
            </p>
          </div>
        )}
        <div className="space-y-7">
          {active.questions.map((item, index) => (
            <section key={item.id ?? index} className="border-b pb-7">
              <p className="mb-3 text-xs text-primary">QUESTION {index + 1} · {item.type}</p>
              <h2 className="mb-4 text-lg font-semibold">{item.text}</h2>
              {item.options.length ? (
                <div className="grid max-w-lg gap-2">
                  {item.options.map((option) => (
                    <label
                      key={option}
                      className={`flex cursor-pointer items-center gap-3 rounded-md border p-3 text-sm ${answers[index] === option ? 'border-primary bg-primary/5' : ''}`}
                    >
                      <input
                        type="radio"
                        name={`q${index}`}
                        disabled={finished || submitting}
                        checked={answers[index] === option}
                        onChange={() => setAnswers((previous) => {
                          const next = [...previous];
                          next[index] = option;
                          return next;
                        })}
                      />
                      {option}
                    </label>
                  ))}
                </div>
              ) : (
                <Input
                  className="max-w-lg"
                  aria-label={`Réponse question ${index + 1}`}
                  value={answers[index] ?? ''}
                  disabled={finished || submitting}
                  onChange={(event) => setAnswers((previous) => {
                    const next = [...previous];
                    next[index] = event.target.value;
                    return next;
                  })}
                />
              )}
              {finished && (
                <p className={`mt-4 text-sm ${(correctAnswers[item.id ?? ''] ?? item.correct).toLowerCase() === answers[index]?.trim().toLowerCase() ? 'text-primary' : 'text-destructive'}`}>
                  Réponse correcte : {correctAnswers[item.id ?? ''] ?? item.correct}
                </p>
              )}
            </section>
          ))}
        </div>
        {!finished && (
          <Button className="mt-6" disabled={submitting} onClick={() => void submitQuiz()}>
            <Check />{submitting ? 'Enregistrement…' : 'Terminer et voir la correction'}
          </Button>
        )}
      </>
    );
  }

  return (
    <>
      <PageTitle
        title="Quiz & examens"
        subtitle="Évaluations du semestre · Questions, durée et résultats."
        action={
          <div className="flex gap-2">
            <Button variant="outline" disabled={refreshingQuizzes} onClick={() => void refreshQuizzes()}>
              <RefreshCw />Actualiser
            </Button>
            {role === 'enseignant' && (
              <Button disabled={loadingCourses} onClick={openCreateForm}>
                <Plus />{loadingCourses ? 'Chargement…' : 'Créer un quiz'}
              </Button>
            )}
          </div>
        }
      />
      <div className="grid gap-5 md:grid-cols-2">
        {s.quizzes.filter((quiz) => role === 'enseignant' || quiz.published).map((quiz) => (
          <article key={quiz.id} className="rounded-lg border p-6">
            <div className="mb-4 flex justify-between">
              <Status tone={quiz.published ? 'accent' : 'muted'}>{quiz.published ? 'Planifié' : 'Brouillon'}</Status>
              <span className="flex items-center gap-1 text-xs text-muted-foreground"><Clock3 size={14} />{quiz.minutes} min</span>
            </div>
            <h2 className="text-xl font-semibold">{quiz.title}</h2>
            <p className="mt-2 text-sm text-muted-foreground">{quiz.course} · {quiz.questions.length} questions</p>
            <p className="mt-4 text-xs text-muted-foreground">{quiz.date ? new Date(quiz.date).toLocaleString('fr-FR') : 'Sans date limite'}</p>
            {(quiz.targetClasses?.length ?? 0) > 0 && (
              <p className="mt-3 text-xs text-muted-foreground">
                {role === 'enseignant' ? 'Destinataires :' : 'Quiz destiné aux classes :'}{' '}
                {quiz.targetClasses?.map((item) => item.name).join(', ')}
              </p>
            )}
            <div className="mt-6 flex flex-wrap gap-2">
              <Button onClick={() => start(quiz)}>
                <Play />
                {role === 'etudiant'
                  ? quiz.myAttempt ? 'Voir mon résultat' : 'Commencer'
                  : 'Aperçu'}
              </Button>
              {role === 'enseignant' && (
                <>
                  <Button
                    variant="outline"
                    disabled={publishingQuizId === quiz.id || (!quiz.published && (!quiz.questions.length))}
                    onClick={() => void togglePublished(quiz)}
                  >
                    {quiz.published ? 'Dépublier' : 'Publier'}
                  </Button>
                  {!quiz.published && (
                    <>
                      <Button variant="outline" onClick={() => editQuiz(quiz)}><Pencil />Modifier</Button>
                      <Button variant="outline" onClick={() => setEdit(quiz)}><Plus />Ajouter une question</Button>
                      <Button variant="outline" onClick={() => void removeQuiz(quiz)}><Trash2 />Supprimer</Button>
                    </>
                  )}
                  <Button variant="outline" onClick={() => setResultsFor(quiz)}>
                    Résultats ({quiz.attempts?.length ?? 0})
                  </Button>
                </>
              )}
            </div>
            {role === 'enseignant' && !quiz.published && quiz.questions.length > 0 && (
              <div className="mt-5 border-t pt-4">
                <h3 className="mb-3 text-sm font-semibold">Questions</h3>
                <ol className="space-y-2">
                  {quiz.questions.map((item, index) => (
                    <li key={item.id ?? index} className="flex items-start justify-between gap-3 text-sm">
                      <span>{index + 1}. {item.text}</span>
                      {item.id && (
                        <Button
                          type="button"
                          variant="ghost"
                          size="icon"
                          aria-label={`Supprimer la question ${index + 1}`}
                          onClick={() => void removeQuestion(quiz, item.id!)}
                        >
                          <Trash2 />
                        </Button>
                      )}
                    </li>
                  ))}
                </ol>
              </div>
            )}
            {role === 'etudiant' && quiz.myAttempt && (
              <p className="mt-4 text-sm text-primary">
                Tentative enregistrée · Résultat : {quiz.myAttempt.score ?? '—'} / 20
              </p>
            )}
          </article>
        ))}
      </div>
      {!s.quizzes.some((quiz) => role === 'enseignant' || quiz.published) && (
        <Empty
          text={role === 'etudiant'
            ? 'Aucun quiz publié pour les classes auxquelles vous êtes affecté.'
            : 'Aucun quiz créé pour vos cours.'}
        />
      )}
      <ModalForm
        title={editingQuiz ? 'Modifier le quiz' : 'Créer un quiz'}
        open={open}
        onClose={() => {
          setOpen(false);
          setEditingQuiz(null);
        }}
        submit={savingQuiz ? 'Enregistrement…' : editingQuiz ? 'Enregistrer' : 'Créer le quiz'}
        onSubmit={createQuizFormSubmit}
      >
        <Field label="Titre"><Input required value={title} onChange={(event) => setTitle(event.target.value)} /></Field>
        {!editingQuiz && (
          <Field label="Cours">
            <select
              aria-label="Cours"
              className="h-10 rounded-md border bg-card px-3 text-sm"
              value={courseId}
              onChange={(event) => {
                const nextCourseId = event.target.value;
                setCourseId(nextCourseId);
                const course = availableCourses.find((item) => item.id === nextCourseId);
                const matchingClass = availableClasses.find((item) => item.name === course?.group);
                setTargetClassIds(matchingClass ? [String(matchingClass.id)] : []);
              }}
              required
            >
              {availableCourses.map((course) => <option key={course.id} value={course.id}>{course.title} · {course.group}</option>)}
            </select>
          </Field>
        )}
        <Field label="Classes destinataires">
          <div className="grid gap-2 rounded-md border p-3">
            {availableClasses.map((classe) => (
              <label key={classe.id} className="flex items-center gap-2 text-sm">
                <input
                  type="checkbox"
                  checked={targetClassIds.includes(String(classe.id))}
                  onChange={(event) => setTargetClassIds((current) => event.target.checked
                    ? [...current, String(classe.id)]
                    : current.filter((id) => id !== String(classe.id)))}
                />
                {classe.name}
              </label>
            ))}
            {!availableClasses.length && <Empty text="Aucune classe associée à vos cours." />}
          </div>
          <span className="text-xs text-muted-foreground">
            Seuls les étudiants inscrits dans ces classes pourront voir et passer le quiz.
          </span>
        </Field>
        <Field label="Durée (minutes)">
          <Input type="number" min={1} max={180} required value={minutes} onChange={(event) => setMinutes(event.target.value)} />
        </Field>
        <Field label="Date de l’évaluation">
          <Input type="datetime-local" required value={date} onChange={(event) => setDate(event.target.value)} />
        </Field>
      </ModalForm>
      <ModalForm
        title={`Résultats · ${resultsFor?.title ?? ''}`}
        open={!!resultsFor}
        onClose={() => setResultsFor(null)}
        submit="Fermer"
        onSubmit={(event) => {
          event.preventDefault();
          setResultsFor(null);
        }}
      >
        {resultsFor?.attempts?.length ? (
          <div className="space-y-4">
            {resultsFor.attempts.map((attempt) => (
              <article key={attempt.id} className="rounded-md border p-4">
                <div className="flex flex-wrap justify-between gap-2">
                  <p className="font-semibold">{attempt.student ?? 'Étudiant'}</p>
                  <Status tone="accent">{attempt.score ?? '—'} / 20</Status>
                </div>
                <p className="mt-1 text-xs text-muted-foreground">
                  {attempt.submittedAt
                    ? new Date(attempt.submittedAt).toLocaleString('fr-FR')
                    : 'Tentative en cours'}
                </p>
                <ul className="mt-3 space-y-2 text-sm">
                  {resultsFor.questions.map((question, index) => (
                    <li key={question.id ?? index}>
                      {question.text}<br />
                      <span className="text-muted-foreground">
                        Réponse : {question.id ? attempt.answers?.[question.id] || 'Sans réponse' : '—'}
                      </span>
                      <br />
                      <span className="text-muted-foreground">
                        Correction : {question.correct}
                      </span>
                    </li>
                  ))}
                </ul>
              </article>
            ))}
          </div>
        ) : (
          <Empty text="Aucun étudiant n’a encore passé ce quiz." />
        )}
      </ModalForm>
      <ModalForm
        title="Ajouter une question"
        open={!!edit}
        onClose={() => setEdit(null)}
        submit={savingQuestion ? 'Enregistrement…' : 'Ajouter la question'}
        onSubmit={addQuestionFormSubmit}
      >
        <Field label="Type">
          <Select
            label="Type de question"
            value={type}
            onChange={(value) => {
              if (value === 'QCM' || value === 'Vrai/Faux' || value === 'Réponse courte') setType(value);
            }}
            options={['QCM', 'Vrai/Faux', 'Réponse courte']}
          />
        </Field>
        <Field label="Question"><Input required value={question} onChange={(event) => setQuestion(event.target.value)} /></Field>
        {type === 'QCM' && (
          <Field label="Choix (séparés par ;)">
            <Input required value={options} onChange={(event) => setOptions(event.target.value)} />
          </Field>
        )}
        <Field label="Réponse correcte"><Input required value={correct} onChange={(event) => setCorrect(event.target.value)} /></Field>
      </ModalForm>
    </>
  );
}
