import i18n from "i18next";
import { initReactI18next } from "react-i18next";

const translation = {
  overview: "Vue d'ensemble",
  cours: "Mes cours",
  classes: "Classes",
  devoirs: "Devoirs",
  quiz: "Quiz & examens",
  presences: "Présences",
  notes: "Notes & résultats",
  planning: "Emploi du temps",
  annonces: "Annonces",
  messages: "Messages",
  ressources: "Ressources",
  parametres: "Paramètres",
  utilisateurs: "Utilisateurs",
  organisation: "Organisation",
  scolarite: "Scolarité & documents",
  certificats: "Certifications",
  stages: "Stages & soutenances",
  statistiques: "Statistiques",
  assistant: "Assistant IA",
  greeting: "Votre journée pédagogique.",
  planningAction: "Voir le planning",
  presence: "Présence",
  rate: "Taux cette semaine",
  newMessages: "Nouveaux messages",
  next: "Prochain cours",
  recent: "Travaux récents",
  all: "Tout voir",
  sessions: "Séances",
  myCourses: "Vos cours",
  search: "Rechercher un cours, un devoir…",
  workspace: "ESPACE PÉDAGOGIQUE",
  later: "PHASE 2",
  sample: "Données de démonstration",
  logout: "Déconnexion",
  welcome: "Bonjour",
  today: "aujourd’hui",
};

i18n.use(initReactI18next).init({
  resources: { fr: { translation } },
  lng: "fr",
  fallbackLng: "fr",
  interpolation: { escapeValue: false },
});

export default i18n;
