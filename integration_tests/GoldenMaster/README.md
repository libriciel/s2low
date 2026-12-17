# Golden master des pages legacy

Fige le comportement des pages de `config/legacy/pages.yaml` avant leur migration : chaque scénario joue une
requête, et sa réponse normalisée doit être identique à une référence enregistrée. Un seul test,
`GoldenMasterTest`, lit tous les scénarios.

## Ajouter une page

1. Lire le script de la page (et l'action du contrôleur legacy qu'il appelle) : rôles acceptés, paramètres lus,
   tables écrites, redirections.
2. Déclarer ses scénarios dans `scenarios/<module>/<sous-dossier>.yaml`, sous la clé de la page :

   ```yaml
   admin/groups/admin_group_edit_handler.php:
     - id: creation-super-admin          # unique pour la page : minuscules, chiffres, tirets
       type: nominal                     # nominal ou refus
       role: SADM                        # SADM, GADM, ADM, USER, ARCH ou anonyme
       method: POST                      # GET par défaut
       query: {id: '1'}                  # $_GET et chaîne de requête
       form: {name: "Groupe d'essai"}    # $_POST, valeurs en chaînes
       files: {siren_file: integration_tests/GoldenMaster/fixtures/sirens.txt}  # $_FILES, voir « Page qui reçoit un fichier »
       given: ["UPDATE users SET authority_group_id = 2 WHERE id = 13"]          # SQL joué avant la requête
       tables: [authority_groups, logs]  # tables relevées après la requête (scénario qui écrit)
       note: pourquoi ce scénario existe (facultatif, documentaire)
   ```

   L'utilisateur connecté est toujours l'utilisateur 13 du jeu `test/PHPUnit/s2low-test.sql` (collectivité 1,
   groupe 1) ; `role` change son rôle. Pour une collectivité hors périmètre, viser une ressource d'une autre
   collectivité ou déplacer l'utilisateur par `given`.
3. Chaque page couverte a au moins un scénario `nominal` et un scénario `refus` (rôle insuffisant, ou ressource
   hors périmètre) : `tests/Legacy/LegacyPagesInventoryTest` l'exige. Retirer la page de
   `tests/Legacy/allowlists/pages-without-characterization-test.txt`.
4. Enregistrer les références (ci-dessous), **les relire une à une**, puis rejouer sans la variable : tout doit
   passer, deux fois de suite.

## Page qui lit ou écrit des fichiers stockés

En test, le stockage objet (S3, Swift) est désactivé : les pages lisent et écrivent sur le disque, sous
`WORKSPACE_DIRECTORY` (`/data/tdt-workspace/`, constantes `HELIOS_RESPONSES_ROOT`, `ACTES_FILES_UPLOAD_ROOT`…) et sous
le paramètre Symfony `app.actes.files_upload_root` (`/tmp` en test, lu par les résolveurs `app.localFileResolver.*`
des enveloppes Actes). Le scénario déclare les fichiers présents avant la requête :

```yaml
modules/helios/helios_download_acquit.php:
  - id: acquit-de-sa-transaction
    type: nominal
    role: USER
    query: {id: '104'}
    given: [...]                         # la ligne qui désigne le fichier (helios_transactions.acquit_filename…)
    stockage:                            # destination, préfixée par sa racine : fichier d'origine, depuis la racine du projet
      '{WORKSPACE_DIRECTORY}/helios/response/ACQUIT_104.xml': integration_tests/GoldenMaster/fixtures/stockage/pes-acquit.xml
```

`stockage: {}` observe le stockage sans rien y déposer (page qui écrit, fichier absent). La référence gagne alors :

- `fichier envoyé` quand la réponse porte un `Content-Disposition` : taille et SHA-256 des octets envoyés. Le corps
  normalisé ne suffit pas : la forme canonique d'un XML ignore l'encodage et les blancs hors de l'élément racine, une
  régression qui ajoute un octet au fichier servi ne s'y verrait pas. Type et nom sont dans `en-têtes`.
- `stockage` : chaque fichier que la page a créé ou modifié (`écrit`, avec taille et SHA-256) ou supprimé, chemin
  préfixé par sa racine ; `(aucun changement)` sinon. C'est une différence entre l'état avant et après la requête
  (fichiers déposés compris), sur tout `WORKSPACE_DIRECTORY` et, sous `app.actes.files_upload_root` (`/tmp` en test,
  partagé avec tout le système : caches, autres outils), sur le seul dossier de premier niveau de chaque fichier déposé.
  Un fichier compte comme écrit si son contenu ou sa date de modification change : une page qui réécrit un fichier à
  l'identique est vue. Comme `filemtime()` compte en secondes, les fichiers modifiés dans les deux secondes qui précèdent
  la requête (les fichiers déposés) sont vieillis de deux secondes avant elle.

Après le scénario, le harnais remet ces dossiers dans leur état d'avant le scénario (contenu et date des fichiers,
fichiers et dossiers créés retirés). Il faut les deux : les autres tests d'intégration laissent des fichiers sous
`WORKSPACE_DIRECTORY` (`helios/temp/retour.xml`, enveloppes datées du jour…), et un fichier laissé là par un scénario
change ce que voit le suivant selon l'ordre d'exécution. La référence ne liste donc que des différences ; une page qui
énumère tout un répertoire (`responses-helios-error`) se joue avec un seul fichier déposé dans un répertoire que les
autres tests n'alimentent pas.

## Page qui envoie ses en-têtes par header() ou s'arrête par exit()

Dans le processus de PHPUnit, qui a déjà écrit sur la sortie standard, `header()` brut échoue en « headers already
sent » et un `exit` brut arrêterait PHPUnit. Un scénario qui déclare `processus: séparé` est joué dans un PHPUnit
enfant (`SeparateProcess`), lancé sur ce seul scénario avec `--stderr` : rien n'y est écrit sur la sortie standard,
`header()` y fait ce qu'il fait en production et `exit()` n'arrête que l'enfant. L'enfant rejoue tout le scénario
(séquences, rôle, `given`, `stockage`) dans sa propre transaction, écrit sa référence dans un fichier, et le parent la
compare. Le code de production n'est pas modifié.

```yaml
modules/actes/admin/delete-response.php:
  - id: refus-administrateur-de-collectivite
    type: refus
    role: ADM
    query: {file: courriel-illisible}
    processus: séparé
```

- En CLI, `headers_list()` est toujours vide : les en-têtes de `header()` sont lus par `xdebug_get_headers()`, qui ne
  relève rien en mode `off`. L'enfant est donc toujours lancé avec `XDEBUG_MODE=coverage`, quel que soit le mode du
  parent ; si l'extension Xdebug n'est pas chargée, le scénario échoue avec un message qui le dit.
- Quand la page appelle `exit()`, une fonction d'arrêt de l'enfant relève la sortie restée dans les tampons (celle que
  PHP enverrait), avec `Content-Type: text/html; charset=UTF-8` sauf en-tête contraire, comme PHP ; session, tables et
  stockage sont relevés au même moment, puis le stockage est remis en état.
- Les règles d'en-têtes et de statut sont celles du reste du harnais (un `Location` sans statut de redirection donne 302).
- L'enfant range les sessions natives (`session_start()`) dans des fichiers et non dans le Redis de l'image : la CI
  n'a pas de Redis, et la page doit y voir un stockage de session qui répond, comme en production.
- Le coût est d'environ une demi-seconde par scénario (démarrage de PHPUnit et du noyau) ; l'enfant tourne sans mesure
  de couverture.
- Ne s'en servir que pour une page dont un chemin passe par `header()` ou `exit` bruts : le harnais en processus unique
  reste la règle.

## Page qui appelle un service externe

Pastell, la validation PAdES, le tampon PDF et l'envoi des actes passent par `CurlWrapperFactory` ; les travaux
asynchrones par `BeanstalkdWrapper`. Un scénario qui déclare `externes` remplace ces deux services du conteneur par des
doubles (`Doubles/`) avant la requête : aucun appel ne sort, et la référence gagne une section « appels externes » qui
liste, dans l'ordre, ce que la page a émis.

```yaml
admin/authorities/admin_authority_sae_test_connexion.php:
  - id: connexion-reussie
    type: nominal
    role: SADM
    query: {id: '1'}
    externes:
      http: [{url: list-entite.php, réponse: '[{"id_e": "12"}]'}]
modules/actes/actes_transac_rolback_attente.php:
  - id: file-beanstalkd-refuse-le-travail
    type: nominal
    role: SADM
    method: POST
    form: {id: '104'}
    externes: {beanstalkd: refuse}
```

- `http` est une liste de réponses simulées : `url` est un fragment de l'adresse appelée, `réponse` le corps rendu,
  `code` le code HTTP (200 par défaut ; un code d'erreur rend l'échec que `CurlWrapper` rend en production). Chaque
  appel prend la première réponse correspondante non encore servie, puis la dernière servie. Un appel sans réponse
  correspondante voit une erreur de connexion, et la référence le dit.
- Un appel HTTP est relevé par son verbe, son adresse, ses champs, son corps et ses fichiers (nom, taille, empreinte).
  L'identifiant et le mot de passe transmis à Pastell ne sont jamais relevés.
- `beanstalkd` vaut `accepte` (défaut) ou `refuse` ; chaque travail mis en file est relevé avec sa file, sa charge
  (JSON), son délai et son TTR, et « (refusé par le double) » quand le double le refuse ; le vidage d'une file
  (reconstruction) est relevé aussi.
- `externes: {}` suffit pour une page qui ne devrait rien appeler : la référence dit alors « (aucun appel) ». Sans la
  clé, rien n'est remplacé ni relevé : les références antérieures restent telles quelles.
- Les doubles s'installent aussi dans le processus séparé.

## Page qui reçoit un fichier téléversé

`files` associe chaque champ du formulaire à une fixture (chemin depuis la racine du projet), ou à une liste de fixtures
pour un champ multiple (`name="acte_attachments[]"`, rangé dans `$_FILES` comme le fait PHP) :

```yaml
modules/actes/actes_transac_create.php:
  - id: acte-et-deux-annexes
    type: nominal
    role: USER
    method: POST
    form: {nature_code: '1', number: 'DE2020001', type_acte: '99_DE', type_pj: ['99_AU', '99_AU'], ...}
    files:
      acte_pdf_file: test/PHPUnit/fixtures/vide.pdf
      acte_attachments: [integration_tests/fixtures/PDFTest.pdf, test/PHPUnit/fixtures/vide.pdf]
    certificat: rgs          # les pages de dépôt exigent un certificat RGS
    stockage: {}             # relève ce que la page écrit
    externes: {}             # relève les travaux mis en file (antivirus, stockage objet, analyse)
    tables: [actes_envelopes, actes_transactions, actes_included_files, logs]
```

- Le nom envoyé est celui de la fixture : une page qui contrôle le nom (archive Actes `abc-TACT--<siren>--…tar.gz`)
  demande une fixture nommée en conséquence (`fixtures/televersement/`). Le type envoyé est toujours
  `application/octet-stream` ; les pages déterminent le vrai type par `mime_content_type()`.
- Chaque fichier posté est une copie, faite dans `golden-master-televersement/` du dossier temporaire et retirée après le
  scénario : en test, `move_uploaded_file_wrapper()` renomme le fichier temporaire, et la page déplacerait sinon la
  fixture hors du dépôt.
- La référence relève ce que la page a gardé : `stockage` (fichier écrit, taille et empreinte), les lignes des
  `tables`, les travaux mis en file (`externes`). L'antivirus ne tourne pas pendant la requête : la page met un travail
  `actes-antivirus` en file, que le double relève.
- Une archive tar.gz écrite par la page date ses entrées et son en-tête gzip : ses octets, et parfois sa taille
  compressée, changent à chaque exécution. `stockage` la décrit entrée par entrée (XML sous forme canonique, autres
  fichiers par taille et empreinte), et sa taille, reprise en base (`"file_size"`), devient `{TAILLE_ARCHIVE_DATEE}`.
- L'enveloppe Actes construit son archive après un `chdir()` : le harnais revient au dossier de départ après chaque
  scénario.
- Une entrée XML d'une archive stockée est comparée sous forme canonique : un changement d'encodage (l'enveloppe Actes
  est en ISO-8859-1) ou d'octets hors du sens XML ne s'y voit pas ; sa taille reste relevée en base
  (`actes_included_files.filesize`).
- Les doubles ne voient que `$_FILES` : une page qui teste ses fichiers par `is_uploaded_file()` ou
  `move_uploaded_file()` natifs (et non leurs enveloppes `*_wrapper`) ne reçoit rien en CLI. C'est le cas de
  `actes_batch_add_file.php` (`UploadHandler`, qui lit alors `php://input`) : page laissée en exception.
- Fixtures sans donnée réelle : PDF neutres du dépôt, PES de `fixtures/stockage/`, archive Actes fictive (référent
  « Agent d'essai », adresses en `.invalid`).

## Page qui exige un certificat client RGS

Le serveur web transmet aux pages le certificat client et sa chaîne (`SSL_CLIENT_VERIFY`, `SSL_CLIENT_CERT`,
`SSL_CLIENT_CERT_CHAIN_n`) ; le pare-feu identifie l'utilisateur par le certificat, et les pages de télétransmission
(`RgsConnexion`) le font vérifier par `openssl verify` contre `/data/certificates/_validca/validca`. Ce dossier est
téléchargé par chaque machine (entrypoint de l'image) : un scénario qui en dépend change de résultat selon l'endroit
où il tourne. Un scénario qui déclare `certificat` rend ce contrôle indépendant de la machine :

```yaml
modules/actes/actes_transac_import.php:
  - id: formulaire-avec-certificat-rgs
    type: nominal
    role: USER
    certificat: rgs        # ou non-rgs
    processus: séparé
```

- Le certificat reste celui de l'utilisateur 13 (`integration_tests/fixtures/charles S2low - ….pem`, émis par l'AC
  Libriciel Personnel G2) : le pare-feu authentifie toujours le même utilisateur. Le harnais ajoute cette autorité
  intermédiaire en `SSL_CLIENT_CERT_CHAIN_0`.
- `RgsConnexion` est remplacé dans le conteneur par un vrai `RgsConnexion` dont le dossier d'autorités est pris dans le
  dépôt : `test/PHPUnit/controller/fixtures/validcaLibriciel` (racine Libriciel G1) pour `rgs`,
  `test/PHPUnit/controller/fixtures/validca` (autorités Adullact, qui n'ont pas émis le certificat) pour `non-rgs`. La
  vérification OpenSSL est donc réellement jouée : retirer le contrôle d'une page fait échouer son scénario `non-rgs`.
- Le refus `non-rgs` affiche la sortie d'OpenSSL, avec un dossier temporaire tiré par `mt_rand` : stable grâce à la
  graine fixée avant chaque scénario.
- Sans la clé, rien n'est remplacé : la page voit le magasin de la machine.
- Aucun certificat n'a été créé pour le harnais ; aucun fichier `.p12` n'est lu.

## Mode Xdebug

Le golden master tourne avec `XDEBUG_MODE=coverage` (CI) ou `XDEBUG_MODE=off`, sans écart entre les deux. En mode
`develop`, le mode par défaut de l'image, il échoue dès le démarrage : Xdebug y garde les variables locales des fonctions
traversées par les dernières exceptions levées, et ne les détruit que plusieurs exceptions plus tard. Un diagnostic
émis à la destruction (dépréciation de `curl_close()` dans `CurlWrapper::__destruct`, quand Pastell répond une erreur)
sort alors de la page qui l'émet en production : `admin_authority_sae_test_connexion.php` perdait sa dépréciation, et
les scénarios d'erreur Pastell d'Actes et d'Helios (`pastell-injoignable`, `pas-encore-de-reponse-du-sae`,
`pastell-refuse-l-envoi`, `pastell-refuse-la-creation`) la perdaient de même.

```bash
XDEBUG_MODE=coverage vendor/bin/phpunit integration_tests/GoldenMaster --no-coverage
```

## Page qui laisse son dossier temporaire

`TmpFolder::create()` crée `<dossier temporaire>/tedetis_tmp_folder_<mt_rand>` et refuse un nom déjà pris. La graine de
`mt_rand` étant fixée avant chaque scénario, deux scénarios tirent le même nom : une page qui ne supprime pas son dossier
(`actes_transac_validate.php`, qui y décompresse l'archive) ferait échouer le suivant avec « le répertoire existe », selon
l'ordre d'exécution. Après chaque scénario, le harnais supprime les `tedetis_tmp_folder_*` apparus pendant lui
(`TemporaryFolders`) ; la référence ne les relève pas. Un dossier du même nom laissé par un passage interrompu (processus
tué) reste en place et fait échouer ces scénarios : le supprimer à la main.

## Page qui lit une table sans ORDER BY

Une page qui lit une table sans `ORDER BY` la reçoit dans l'ordre physique des lignes, et PostgreSQL réutilise les
emplacements libérés par les écritures annulées des passages précédents : l'ordre change d'un passage à l'autre
(`helios_status` dans la liste des états de `modules/helios/index.php`). Avant chaque scénario, le harnais refait la
table en disposition neuve (`CLUSTER`, classe `FreshTableLayout`) : ses lignes reviennent dans l'ordre où les `given`
les écrivent. Une table concernée s'ajoute à `TABLES_READ_WITHOUT_ORDER_BY` dans `GoldenMasterTest`, qui doit avoir une
clé primaire nommée `<table>_pkey`.

Un `ORDER BY` incomplet a le même effet sur les lignes à égalité : la liste des utilisateurs de
`admin/users/admin_users.php` trie sur le seul nom, et deux « Dupont » changeaient d'ordre selon les écritures annulées
des tests passés avant. `users` est dans `TABLES_ALSO_READ_BY_THE_TEST` : le test la lit déjà dans sa transaction, donc
elle n'est refaite que dans le processus du test. Un scénario en processus séparé attendrait son verrou jusqu'au délai.

## Enregistrer ou régénérer une référence

Dans le conteneur `app` :

```bash
GOLDEN_MASTER_UPDATE=1 XDEBUG_MODE=coverage vendor/bin/phpunit integration_tests/GoldenMaster/GoldenMasterTest.php --filter 'admin/groups/'
```

Chaque scénario joué réécrit `references/<page sans .php>/<id>.txt` et sort en « incomplete » : une exécution
de mise à jour n'est jamais verte. Sans la variable, un scénario sans référence échoue. Une référence sans
scénario fait échouer `ReferencesTest`.

Ne régénérer qu'en connaissant la cause de l'écart, et relire le `git diff` des références : c'est lui qui dit
ce qui a changé de comportement.

## Ce que contient une référence

`statut`, `en-têtes` (`Location`, `Content-Type`, `Content-Disposition`), `session` (tout `$_SESSION` après la
requête), `exceptions interceptées`, `diagnostics PHP`, `corps` normalisé, puis une section par table de
`tables` (toutes les lignes, en JSON, triées).

`exceptions interceptées` et `diagnostics PHP` dépendent du gestionnaire d'erreurs en place. La page est toujours
jouée sous celui de PHPUnit, comme quand le golden master tourne seul : dans `composer test-cover`, qui lance toutes
les suites, un fournisseur de données qui démarre le noyau laisse sinon le gestionnaire de Symfony en place, qui tait
les dépréciations et préfixe les messages (« Warning: … »).

## Règles de normalisation, et le cas qui justifie chacune

Mode test (`TESTING_ENVIRONNEMENT`) ramené à ce que verrait un navigateur :

- `header_wrapper()` écrit `header('…') called` dans le corps : la ligne est retirée et l'en-tête rangé avec ceux de
  la réponse (export CSV des collectivités).
- `Controller::redirect()` lève une `RedirectException` que `FrontController` avale : `RedirectRecordingFrontController`
  la garde et en tire le `Location` que la page enverrait hors test ; `displayErrorAndExit()` passe par
  `redirectSSL()`, d'où le préfixe `WEBSITE_SSL` (refus de `admin_authorities.php`).
- Un `Location` sans statut de redirection donne 302, comme PHP hors test ; le corps d'une redirection n'est pas
  comparé, le navigateur ne l'affiche pas (redirection de Symfony vers `/connexion-status/`).
- Une page qui lève une erreur non rattrapée donne la page d'erreur de Symfony (500), pleine de traces et de
  numéros de version : seul son titre, message et statut, est comparé (constante `MODE` non définie).
- `LegacyController` affiche par `var_dump` le message de l'exception qui interrompt la page : il passe dans
  `exceptions interceptées` ; `exit() called` (`exit_wrapper()`) et `Exit !` (`JSONoutput`), formes de `exit` en
  test, sont retirés. Ce `var_dump` suit le corps sans saut de ligne quand celui-ci n'en a pas (JSON de
  `admin_users_role.php`).
- `(output started at …)` du message « headers already sent » devient `{SORTIE_PHPUNIT}` : il dépend de l'outil
  qui a écrit avant la page.

Environnement :

- Les avertissements affichés (`Deprecated: …`) passent dans `diagnostics PHP` sans leur numéro de ligne
  (dépréciations de `fputcsv` dans l'export CSV).
- Les valeurs de `WEBSITE_SSL`, `WEBSITE_MAIL` et `WEBSITE` deviennent `{WEBSITE_SSL}`… : elles viennent de
  l'installation (`localhost:30443` dans la stack de Claude).
- `EMAIL_ADMIN_TECHNIQUE` devient `{EMAIL_ADMIN_TECHNIQUE}` : `noreply@libriciel.invalid` dans la stack, la valeur
  par défaut de `docker/app/generate-config.sh` en CI (message de `send-critical-message.php`).
- `WEBMASTER` devient `{WEBMASTER}` : lien du pied de page, `https://www.adullact.org` dans la stack, la valeur par
  défaut de `docker/app/generate-config.sh` en CI.
- Un horodatage du jour (`2026-12-11 11:18:52+01`) devient `{HORODATAGE_DU_JOUR}` (colonne `logs.date`).
- La date du jour seule devient `{DATE_DU_JOUR}` (« Transmise avant le … » de `admin/index.php`), et au format
  `AAAAMMJJ` `{DATE_DU_JOUR_AAAAMMJJ}` (nom de l'enveloppe Actes générée par `actes_transac_create.php`).
- `ACTES_TDT_MAIL_ADDRESS` devient `{ACTES_TDT_MAIL_ADDRESS}` : adresse de retour écrite dans l'enveloppe Actes,
  `mail@s2low.docker.libriciel.net` par `compose.yaml` dans la stack, `s2low@s2low.docker.libriciel.fr` par défaut
  de `docker/app/generate-config.sh` en CI.
- Le lien « Actes transmis depuis plus de 4 heures » de `admin/index.php` porte `maintenant - 4 heures` au format
  `Y-m-dTh:m:s` (`2026-12-11CET07:12:59`) : il devient `{IL_Y_A_4_HEURES}`.
- La graine de `mt_rand` est fixée avant chaque scénario : la valeur tirée reste comparée, mais elle est la même à
  chaque exécution (exemple de SIRET de `admin_authority_siret.php`). `random_int` et `random_bytes` ne se fixent
  pas : une valeur qui en vient demanderait un marqueur.
- Les dates des colonnes `timestamptz` sont rendues dans le fuseau du serveur PostgreSQL (`Europe/Paris` dans
  l'image `postgres:14.5` de Libriciel, la même en CI et dans la stack).
- Hors test, chaque requête SQL est validée seule ; ici, une requête de la page en échec annule la transaction qui
  isole le test. Le harnais pose un point de sauvegarde avant la requête et y revient : les tables relevées sont alors
  notées « état non observable » (suppression d'un groupe encore référencé, `admin_group_delete.php`).
- Les séquences repartent à 100 avant chaque scénario, comme après `db:test-init` : les identifiants créés sont
  donc stables sans marqueur.

Corps, selon `Content-Type` :

- HTML : forme canonique du DOM (analyseur HTML5 de PHP) : un nœud par ligne, attributs triés, espaces des
  textes resserrés, nœuds blancs et commentaires écartés, `pre` et `textarea` gardés tels quels. Le prologue
  `<?xml ?>` des gabarits legacy est lu comme un commentaire. Une réécriture en Twig qui ne change pas ce
  qu'affiche le navigateur garde la même forme.
- CSV et texte : tel quel ; JSON : réindenté ; XML : forme canonique C14N (un XML mal formé est rendu tel quel, précédé
  de « XML invalide »).
- ZIP : liste des entrées avec taille et CRC (une archive date ses entrées) ; tar.gz (`application/tar+gzip`,
  `application/x-gzip`, `application/gzip`) : liste des entrées avec taille et SHA-256, les dates des en-têtes tar et
  gzip changeant à chaque exécution (`download-response.php` d'Actes) ; tout autre type, PDF compris :
  taille et empreinte SHA-256. Aucune de ces deux règles n'a encore rencontré de cas réel dans `admin/` : si une
  empreinte varie entre deux exécutions sans changement de code (PDF horodaté), ne pas l'élargir au jugé : laisser
  la page en exception et le signaler, la règle se décide sur le cas observé.

## Ce que le harnais ne voit pas

- Sans `processus: séparé`, un `header()` brut échoue en « headers already sent » (PHPUnit a déjà écrit) : la page
  s'arrête là, l'exception est notée, mais l'en-tête et la suite de la page sont perdus. Les références enregistrées
  ainsi avant l'arrivée du sous-processus le restent : elles figent ce que voit le harnais, pas ce que fait la production.
- Une page qui déclare une fonction ne se charge qu'une fois par processus (« Cannot redeclare ») : page à laisser
  en exception.
- L'horloge n'est pas fixée. Le menu affiche « Votre certificat expire dans N jours » quand le certificat de
  l'utilisateur connecté (utilisateur 13 des données de test, expiration le 2028-03-24) expire dans moins de 90 jours :
  à partir de fin décembre 2027, toutes les pages HTML diffèrent. Renouveler alors le certificat des données de test,
  puis régénérer.
- Sans `externes`, une page qui appelle Pastell ou beanstalkd tente l'appel réel, qui échoue en test : la référence
  fige cet échec. Déclarer `externes` pour voir le chemin nominal.
- Le contenu de `/data/certificates/_validca` dépend de la machine (téléchargé) : les pages qui le listent ou le lisent
  restent en exception, sauf le contrôle RGS des pages de télétransmission, rendu stable par la clé `certificat`.
- `test/connexion2.php` redéfinit `TESTING_ENVIRONNEMENT`, que le bootstrap des tests a déjà défini : l'avertissement devient
  une exception et le tableau de la page n'est jamais rendu. Sa référence fige cette exception, pas la page telle que la voit
  un navigateur.

## À ne pas faire

- Ajouter une règle de normalisation « par précaution » : chacune masque une classe de régressions. Une règle
  nouvelle se justifie par un écart observé entre deux exécutions sans changement de code.
- Régénérer une référence pour faire passer le test sans comprendre l'écart.
- Corriger du code de production depuis un scénario : on fige le comportement, défauts compris.
- Mettre un secret réel dans un scénario ou une référence ; adresses fictives en `.invalid`.
- Fabriquer un scénario qui ne prouve rien (page qui appelle un service externe sans frontière remplacée) : laisser
  la page en exception et dire pourquoi.
