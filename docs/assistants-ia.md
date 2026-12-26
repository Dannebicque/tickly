# Assistants IA (serveur MCP)

Un enseignant connecte Claude, ChatGPT, Le Chat ou tout assistant compatible à son compte Tickly. L'assistant lit ses sujets et lui propose des questions ; l'enseignant les relit et choisit celles qui entrent dans le sujet. Tickly n'appelle aucune IA et ne paie rien : l'assistant et son abonnement sont ceux de l'enseignant.

Mode d'emploi pour l'enseignant : page **Compte › Assistants IA** (`/compte/assistants`) et section « Assistants IA » de l'aide.

## Ce qu'un assistant peut faire

| Outil | Effet |
|---|---|
| `lister_epreuves` | Épreuves du compte : titre, date, nombre de questions, verrouillée ou non |
| `lire_sujet` | Un sujet et son corrigé au format texte Tickly, avec les propositions déjà en attente |
| `creer_epreuve` | Une épreuve vide |
| `proposer_questions` | 1 à 50 questions à relire, avec une remarque facultative |

Limites voulues, à ne pas lever sans accord :

- **rien sur les élèves** : ni listes, ni copies, ni scans, ni notes (RGPD) ;
- **aucune question n'entre seule dans un sujet**, et rien ne se modifie ni ne se supprime ;
- **rien sur une épreuve verrouillée** (copies générées), à la proposition comme à l'ajout ;
- au plus 20 propositions en attente par compte et 60 appels par minute et par accès.

Les questions sont vérifiées à l'arrivée comme à l'import (nombre de réponses justes, doublons, LaTeX pris en charge, annexes existantes). À la moindre erreur, rien n'est enregistré et l'assistant reçoit la liste des corrections à faire.

## Connexion

L'enseignant colle l'adresse `https://<votre-domaine>/mcp` dans son assistant. Celui-ci ouvre Tickly, où l'enseignant se connecte puis accepte. Aucun mot de passe ni aucune clé n'est recopié.

C'est le parcours OAuth 2.1 prévu par la norme MCP (`App\Assistant\AssistantAuthorization`) :

1. `/mcp` sans jeton répond 401 et désigne `/.well-known/oauth-protected-resource/mcp`, puis `/.well-known/oauth-authorization-server`.
2. L'assistant se présente sur `/oauth/enregistrer` (enregistrement dynamique, 100 par heure et par adresse IP). Il reste sans aucun droit.
3. L'enseignant répond sur `/oauth/autoriser`. Le nom affiché est choisi par le demandeur : la page montre donc surtout le site qui recevra l'accès.
4. L'assistant échange le code sur `/oauth/jeton`.

| Élément | Règle |
|---|---|
| Code | 5 minutes, un seul usage, PKCE S256 obligatoire ; présenté deux fois, il retire l'accès |
| Jeton d'accès | 1 heure, valable sur `/mcp` seulement |
| Jeton de renouvellement | 90 jours, remplacé à chaque usage ; l'ancien, réutilisé après 60 secondes, retire l'accès |
| Stockage | empreintes SHA-256 seulement |
| Fin de l'accès | bouton « Retirer l'accès », changement de mot de passe, compte supprimé ; un compte suspendu est refusé |

Les demandes sans suite et les jetons expirés sont effacés chaque nuit (`PurgeAssistantAccess`).

## Choix techniques

- **Protocole** : SDK officiel `mcp/sdk`, sans session. Il parle les versions à poignée de main (2025) et la version sans état (2026-07-28). Il est utilisé sans `symfony/mcp-bundle`, dont la version stable impose encore des sessions.
- **OAuth écrit dans Tickly** plutôt qu'avec `league/oauth2-server` : clients publics seulement, un seul droit (`sujets`), et aucune clé RSA à créer et à garder pour qui héberge Tickly.
- **Page de retour** : après la réponse, une page renvoie vers l'assistant au lieu d'une redirection. La CSP de production (`form-action 'self'`) bloquerait un formulaire qui mène hors de Tickly.
- **Ajouter un outil** : une classe de `src/Assistant/Tool/` qui implémente `AssistantTool`, ajoutée à `McpEndpoint`. Passez toujours par `OwnExams` pour trouver une épreuve.

## Essayer en local

Claude Code sait joindre `localhost` :

```bash
claude mcp add --transport http tickly http://localhost:6600/mcp
```

Puis `/mcp` dans Claude Code pour se connecter. Claude, ChatGPT et Le Chat sur le web se connectent depuis leurs serveurs : il leur faut une instance en ligne, en HTTPS sur le port 443 ([deploiement.md](deploiement.md)).

Une fois Tickly en ligne :

```bash
curl -i -X POST https://<votre-domaine>/mcp                             # 401 avec WWW-Authenticate
curl https://<votre-domaine>/.well-known/oauth-protected-resource/mcp    # « resource » en https
```

Si l'adresse affichée est en `http`, Tickly ne reconnaît pas le proxy : vérifiez les en-têtes `X-Forwarded-*`.
