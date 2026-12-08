---
name: ship
description: Livrer le travail en cours — contrôles (tests, style, build), commit, push, puis PR vers main. À utiliser quand le propriétaire tape /ship ou demande de « livrer » le travail. Ne fusionne pas et ne met pas en production sans demande explicite.
---

# /ship — livrer le travail en cours

Suivre les règles de `CLAUDE.md` (« Mise en ligne : sur demande du propriétaire »). Tout en français.

## 1. Voir ce qu'il y a à livrer
- `git status`, puis `git fetch origin main` et `git diff origin/main...HEAD`.
- Rien à livrer (arbre propre et branche déjà contenue dans `main`) : le dire et s'arrêter, sans ouvrir de PR.
- Plusieurs sujets sans rapport : le signaler ; une PR = un sujet.
- Branche en retard sur `main` : y fusionner `origin/main` et régler les conflits avant les contrôles.

## 2. Contrôles (tous verts avant de pousser)
```bash
vendor/bin/pint --test          # style ; corriger avec vendor/bin/pint
php artisan test                # SQLite en mémoire
npm run build                   # si le front-end a changé
```
Si des migrations ou du SQL ont changé, lancer aussi les tests sur PostgreSQL (commande dans `CLAUDE.md`).
Contrôle rouge : corriger d'abord. Ne jamais sauter ni désactiver un test.

## 3. Commit et push
- Commit en français, qui dit ce qui change. Jamais de secrets (`.env`, clés).
- Pousser sur la branche de travail. Jamais directement sur `main` ni sur `production`.

## 4. Pull request vers `main`
Ouvrir la PR (ou mettre à jour celle qui existe) avec, dans la description :
- ce qui change ;
- migrations (compatibles avec la version précédente : ajouter avant de retirer) ;
- risques ;
- ce qu'il faut essayer en préproduction.

## 5. S'arrêter là
Donner le lien de la PR et l'état des contrôles. **Ne pas fusionner.**

Seulement si le propriétaire l'a demandé explicitement :
- `/ship fusionne` ou « Ouvre la PR et fusionne » : attendre les contrôles verts, fusionner en squash
  (la préproduction l'installe toute seule).
- « Mets en production » : PR `main` → `production`, contrôles verts, commit de fusion (pas de squash).
- « Mets en production immédiatement » : pareil, avec « [immédiat] » dans le titre de la fusion.
