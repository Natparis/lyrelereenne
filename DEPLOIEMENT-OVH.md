# Mise en ligne automatique sur OVH

Chaque fois que le dossier `project/export-ovh/www` change sur la branche principale de ce dépôt
ou sur une branche de travail de Claude (`claude/…`), GitHub envoie tout seul les fichiers modifiés
sur l'hébergement OVH (www.lalyrelereenne.fr), sans demande de fusion à valider.
Plus besoin de passer par le gestionnaire de fichiers d'OVH.

**Ne sont jamais envoyés ni effacés sur le serveur** : `config-site.php`, le dossier `donnees-lyre`
(toutes les données du site : membres, comptabilité, comptes…) et le dossier `photos`.

## Réglage, une seule fois

### 1. Récupérer les accès FTP chez OVH
Espace client OVH > Web Cloud > Hébergements > votre hébergement > onglet **FTP - SSH** :
- **Serveur FTP** : de la forme `ftp.clusterXXX.hosting.ovh.net`
- **Identifiant** (login FTP principal)
- **Mot de passe** : s'il est oublié, bouton « Modifier le mot de passe » sur la même page.

### 2. Les enregistrer dans GitHub (jamais dans un fichier ni dans un message)
Sur github.com, dans ce dépôt : **Settings > Secrets and variables > Actions > New repository secret**,
créer trois secrets :

| Nom du secret | Valeur |
| --- | --- |
| `OVH_FTP_SERVEUR` | le serveur FTP, ex. `ftp.cluster0XX.hosting.ovh.net` |
| `OVH_FTP_IDENTIFIANT` | l'identifiant FTP |
| `OVH_FTP_MOT_DE_PASSE` | le mot de passe FTP |

Réglages facultatifs (onglet **Variables**, même page) :
- `OVH_FTP_PROTOCOLE` : `ftp` par défaut. L'hébergement OVH mutualisé refuse le FTP chiffré (FTPS) :
  erreur « 500 This security scheme is not implemented ».
- `OVH_DOSSIER` : `public_html/` par défaut (dossier d'où OVH sert le site www.lalyrelereenne.fr).

### 3. Premier essai sans rien envoyer
Onglet **Actions** > **Déploiement sur OVH** > **Run workflow**, cocher **Essai**, puis lancer.
Le compte rendu liste les fichiers qui seraient envoyés. Si tout est correct, relancer sans cocher « Essai ».

## Ensuite
- Mettre à jour le site = remplacer les fichiers dans `project/export-ovh/www` sur la branche principale.
  L'envoi part tout seul ; son résultat (vert ou rouge) est visible dans l'onglet **Actions**.
- Seuls les fichiers modifiés depuis le dernier envoi sont transférés.
