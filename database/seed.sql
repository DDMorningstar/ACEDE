-- ============================================================================
-- ACEDE — Données initiales (PHASE 1)
-- Mot de passe de démonstration pour tous les comptes : Acede@2026!
-- (hashs bcrypt générés avec password_hash de PHP 8.2)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- PAYS (RDC + pays voisins)
-- ----------------------------------------------------------------------------
INSERT INTO `pays` (`id`,`code`,`nom`,`nationalite`,`indicatif`) VALUES
(1,'COD','République démocratique du Congo','Congolaise','+243'),
(2,'COG','République du Congo','Congolaise (Brazzaville)','+242'),
(3,'AGO','Angola','Angolaise','+244'),
(4,'ZMB','Zambie','Zambienne','+260'),
(5,'TZA','Tanzanie','Tanzanienne','+255'),
(6,'BDI','Burundi','Burundaise','+257'),
(7,'RWA','Rwanda','Rwandaise','+250'),
(8,'UGA','Ouganda','Ougandaise','+256'),
(9,'SSD','Soudan du Sud','Sud-Soudanaise','+211'),
(10,'CAF','République centrafricaine','Centrafricaine','+236');

-- ----------------------------------------------------------------------------
-- LES 26 PROVINCES DE LA RDC
-- ----------------------------------------------------------------------------
INSERT INTO `provinces` (`id`,`pays_id`,`code`,`nom`,`chef_lieu`) VALUES
(1,1,'BUE','Bas-Uele','Buta'),
(2,1,'EQU','Équateur','Mbandaka'),
(3,1,'HKA','Haut-Katanga','Lubumbashi'),
(4,1,'HLO','Haut-Lomami','Kamina'),
(5,1,'HUE','Haut-Uele','Isiro'),
(6,1,'ITU','Ituri','Bunia'),
(7,1,'KAS','Kasaï','Tshikapa'),
(8,1,'KAC','Kasaï-Central','Kananga'),
(9,1,'KOR','Kasaï-Oriental','Mbuji-Mayi'),
(10,1,'KIN','Kinshasa','Kinshasa'),
(11,1,'KOC','Kongo-Central','Matadi'),
(12,1,'KWA','Kwango','Kenge'),
(13,1,'KWI','Kwilu','Bandundu'),
(14,1,'LOM','Lomami','Kabinda'),
(15,1,'LUA','Lualaba','Kolwezi'),
(16,1,'MAI','Mai-Ndombe','Inongo'),
(17,1,'MAN','Maniema','Kindu'),
(18,1,'MON','Mongala','Lisala'),
(19,1,'NKI','Nord-Kivu','Goma'),
(20,1,'NUB','Nord-Ubangi','Gbadolite'),
(21,1,'SAN','Sankuru','Lusambo'),
(22,1,'SKI','Sud-Kivu','Bukavu'),
(23,1,'SUB','Sud-Ubangi','Gemena'),
(24,1,'TAN','Tanganyika','Kalemie'),
(25,1,'TSH','Tshopo','Kisangani'),
(26,1,'TSU','Tshuapa','Boende');

-- Quelques villes et territoires de démonstration
INSERT INTO `villes` (`id`,`province_id`,`nom`) VALUES
(1,10,'Kinshasa'),
(2,25,'Kisangani'),
(3,3,'Lubumbashi'),
(4,19,'Goma'),
(5,22,'Bukavu');

INSERT INTO `communes` (`id`,`province_id`,`ville_id`,`nom`) VALUES
(1,10,1,'Gombe'),(2,10,1,'Limete'),(3,10,1,'Ngaliema'),(4,10,1,'Kalamu'),
(5,25,2,'Makiso'),(6,25,2,'Tshopo'),(7,25,2,'Kabondo');

INSERT INTO `territoires` (`id`,`province_id`,`nom`) VALUES
(1,25,'Bafwasende'),(2,25,'Banalia'),(3,25,'Basoko'),(4,25,'Isangi'),
(5,25,'Opala'),(6,25,'Ubundu'),(7,25,'Yahuma');

-- ----------------------------------------------------------------------------
-- RÔLES
-- ----------------------------------------------------------------------------
INSERT INTO `roles` (`id`,`code`,`nom`,`description`,`portee`,`est_systeme`) VALUES
(1,'president_fondateur','Président-fondateur','Autorité suprême du parti : accès total à toutes les fonctionnalités et toutes les provinces','national',1),
(2,'secretaire_general','Secrétaire général','Gestion nationale complète (validation nationale, rapports, utilisateurs) sauf modification des paramètres critiques','national',1),
(3,'admin_provincial','Administrateur provincial','Gestion des membres, validations provinciales et cartes pour sa province uniquement','provincial',1),
(4,'ops_provincial','Opérateur de saisie provincial (OPS)','Enregistrement et soumission des dossiers d adhésion de sa province, sans validation ni suppression','provincial',1);

-- ----------------------------------------------------------------------------
-- PERMISSIONS
-- ----------------------------------------------------------------------------
INSERT INTO `permissions` (`id`,`code`,`module`,`libelle`) VALUES
(1,'membres.voir','membres','Consulter les membres'),
(2,'membres.creer','membres','Enregistrer un membre'),
(3,'membres.modifier','membres','Modifier un membre'),
(4,'membres.supprimer','membres','Supprimer (logiquement) un membre'),
(5,'membres.valider','membres','Valider un dossier d adhésion'),
(6,'membres.rejeter','membres','Rejeter un dossier d adhésion'),
(7,'membres.suspendre','membres','Suspendre un membre'),
(8,'membres.exporter','membres','Exporter la liste des membres'),
(9,'cartes.generer','cartes','Générer des cartes de membre'),
(10,'cartes.imprimer','cartes','Imprimer des cartes'),
(11,'cartes.delivrer','cartes','Délivrer / remettre des cartes'),
(12,'cartes.annuler','cartes','Annuler des cartes'),
(13,'cartes.remplacer','cartes','Remplacer des cartes (duplicata)'),
(14,'utilisateurs.voir','utilisateurs','Consulter les utilisateurs'),
(15,'utilisateurs.creer','utilisateurs','Créer des utilisateurs'),
(16,'utilisateurs.modifier','utilisateurs','Modifier des utilisateurs'),
(17,'utilisateurs.bloquer','utilisateurs','Bloquer / débloquer des utilisateurs'),
(18,'rapports.voir','rapports','Consulter les rapports'),
(19,'rapports.exporter','rapports','Exporter les rapports'),
(20,'parametres.voir','parametres','Consulter les paramètres système'),
(21,'parametres.modifier','parametres','Modifier les paramètres système'),
(22,'structures.voir','structures','Consulter les structures du parti'),
(23,'structures.gerer','structures','Gérer les structures du parti'),
(24,'territoire.voir','territoire','Consulter le découpage territorial'),
(25,'territoire.gerer','territoire','Gérer le découpage territorial'),
(26,'audit.voir','audit','Consulter le journal d audit');

-- ----------------------------------------------------------------------------
-- ASSOCIATIONS RÔLES <-> PERMISSIONS
-- ----------------------------------------------------------------------------
-- Président-fondateur : toutes les permissions
INSERT INTO `role_permissions` (`role_id`,`permission_id`)
SELECT 1, `id` FROM `permissions`;

-- Secrétaire général : tout sauf la modification des paramètres système
INSERT INTO `role_permissions` (`role_id`,`permission_id`)
SELECT 2, `id` FROM `permissions` WHERE `code` <> 'parametres.modifier';

-- Administrateur provincial : gestion de sa province (pas de gestion des
-- structures nationales, du territoire ni des paramètres)
INSERT INTO `role_permissions` (`role_id`,`permission_id`) VALUES
(3,1),(3,2),(3,3),(3,5),(3,6),(3,7),(3,8),
(3,9),(3,10),(3,11),
(3,14),(3,18),(3,19),(3,20),(3,22),(3,24),(3,26);

-- OPS provincial : enregistrement et soumission uniquement
INSERT INTO `role_permissions` (`role_id`,`permission_id`) VALUES
(4,1),(4,2),(4,3),(4,22),(4,24);

-- ----------------------------------------------------------------------------
-- COMPTES DE DÉMONSTRATION (mot de passe : Acede@2026!)
-- ----------------------------------------------------------------------------
INSERT INTO `utilisateurs`
(`id`,`username`,`email`,`mot_de_passe`,`nom`,`postnom`,`prenom`,`telephone`,`province_id`,`actif`) VALUES
(1,'president','president@acede.cd','$2y$10$5eTeg5EAGPIS9Ikv2GQriuGisWmNtxE.BaCgxEgMIgj1F85U/hyDK','KABEYA','MUKENDI','Jean-Pierre','+243810000001',NULL,1),
(2,'sg','sg@acede.cd','$2y$10$Y0ZAC3wYUrHvIfrUES16vOOBuuyMmL9c4wa3DlxmaWTWwTLcCZ7x6','ILUNGA','KALALA','Marie-Claire','+243810000002',NULL,1),
(3,'admin.tshopo','admin.tshopo@acede.cd','$2y$10$qyc28Egml0Ey24avYmDete7aTX/Mj0CE.h2iVGpINOkfNKnWYo776','BOSENGE','LOKOMBE','Patrice','+243810000003',25,1),
(4,'ops.tshopo','ops.tshopo@acede.cd','$2y$10$nOzgotpw.8ARXKzWoepPEeJYFssgA0E4K/P.gWyb9A4k/czq1pF5K','LIFETA','BOLAMBA','Sylvie','+243810000004',25,1),
(5,'admin.kinshasa','admin.kinshasa@acede.cd','$2y$10$y8u9hDNLoNZGuuMEaRsEneqaDN0q8Leqqcso7l/mh.Uy1djeBMQwS','MATONDO','NZUZI','Christian','+243810000005',10,1),
(6,'ops.kinshasa','ops.kinshasa@acede.cd','$2y$10$LpZ.MVvwDQKAjjys/zsnfuE/PKUw3lgwmgPR27UsjTGHPDknXiGEi','MBUYI','TSHIBANGU','Grâce','+243810000006',10,1);

INSERT INTO `utilisateur_roles` (`utilisateur_id`,`role_id`) VALUES
(1,1),(2,2),(3,3),(4,4),(5,3),(6,4);

-- ----------------------------------------------------------------------------
-- STATUTS D'ADHÉSION (workflow complet)
-- ----------------------------------------------------------------------------
INSERT INTO `statuts_adhesion` (`id`,`code`,`libelle`,`couleur`,`ordre_affichage`,`est_initial`,`est_final`,`description`) VALUES
(1,'brouillon','Brouillon','#6c757d',1,1,0,'Dossier en cours de saisie, non soumis'),
(2,'incomplet','Incomplet','#fd7e14',2,0,0,'Dossier enregistré mais pièces ou informations manquantes'),
(3,'soumis','Soumis','#0d6efd',3,0,0,'Dossier soumis pour vérification provinciale'),
(4,'en_verification','En vérification','#0dcaf0',4,0,0,'Dossier en cours de vérification par la province'),
(5,'retourne_correction','Retourné pour correction','#ffc107',5,0,0,'Dossier renvoyé à l opérateur pour correction'),
(6,'corrige','Corrigé','#20c997',6,0,0,'Dossier corrigé et resoumis'),
(7,'valide_provincial','Validé au niveau provincial','#198754',7,0,0,'Dossier validé par l administration provinciale'),
(8,'attente_validation_nationale','En attente de validation nationale','#6610f2',8,0,0,'Dossier transmis au niveau national'),
(9,'valide_national','Validé au niveau national','#146c43',9,0,0,'Dossier validé définitivement, numéro national attribué'),
(10,'rejete','Rejeté','#dc3545',10,0,1,'Dossier rejeté avec motif'),
(11,'suspendu','Suspendu','#adb5bd',11,0,0,'Membre temporairement suspendu'),
(12,'radie','Radié','#842029',12,0,1,'Membre radié du parti'),
(13,'decede','Décédé','#343a40',13,0,1,'Membre décédé'),
(14,'archive','Archivé','#495057',14,0,1,'Dossier archivé');

-- ----------------------------------------------------------------------------
-- TYPES DE STRUCTURES ET STRUCTURES DU PARTI
-- ----------------------------------------------------------------------------
INSERT INTO `types_structures` (`id`,`code`,`nom`,`niveau_hierarchique`,`description`) VALUES
(1,'comite_national','Comité national',1,'Direction nationale du parti'),
(2,'federation_provinciale','Fédération provinciale',2,'Représentation du parti dans une province'),
(3,'coordination_urbaine','Coordination urbaine',3,'Coordination du parti dans une ville'),
(4,'section_communale','Section communale',4,'Section du parti dans une commune ou un territoire'),
(5,'cellule_locale','Cellule locale',5,'Cellule de base (quartier, village, avenue)');

INSERT INTO `structures_parti` (`id`,`type_structure_id`,`parent_id`,`code`,`nom`,`province_id`) VALUES
(1,1,NULL,'CN-ACEDE','Comité national ACEDE',NULL),
(2,2,1,'FED-TSH','Fédération provinciale de la Tshopo',25),
(3,2,1,'FED-KIN','Fédération provinciale de Kinshasa',10);

-- ----------------------------------------------------------------------------
-- FONCTIONS POLITIQUES
-- ----------------------------------------------------------------------------
INSERT INTO `fonctions_politiques` (`id`,`code`,`nom`,`niveau`,`rang`) VALUES
(1,'president_fondateur','Président-fondateur','national',1),
(2,'secretaire_general','Secrétaire général','national',2),
(3,'secretaire_general_adjoint','Secrétaire général adjoint','national',3),
(4,'tresorier_national','Trésorier national','national',4),
(5,'porte_parole','Porte-parole national','national',5),
(6,'president_federal','Président fédéral','provincial',10),
(7,'secretaire_federal','Secrétaire fédéral','provincial',11),
(8,'president_section','Président de section','local',20),
(9,'chef_cellule','Chef de cellule','local',30);

-- ----------------------------------------------------------------------------
-- MODÈLE DE CARTE PAR DÉFAUT
-- ----------------------------------------------------------------------------
INSERT INTO `modeles_cartes` (`id`,`nom`,`description`,`est_actif`) VALUES
(1,'Modèle standard CR80','Carte de membre officielle ACEDE au format CR80 (85,6 x 54 mm) avec QR Code de vérification',1);

-- ----------------------------------------------------------------------------
-- PARAMÈTRES SYSTÈME
-- ----------------------------------------------------------------------------
INSERT INTO `parametres_systeme` (`cle`,`valeur`,`type`,`groupe`,`libelle`) VALUES
('nom_parti','Alliance Congolaise pour l Émergence et le Développement','texte','identite','Nom complet du parti'),
('sigle_parti','ACEDE','texte','identite','Sigle du parti'),
('devise_parti','Unité - Travail - Progrès','texte','identite','Devise du parti'),
('pays_parti','République démocratique du Congo','texte','identite','Pays'),
('logo_parti',NULL,'texte','apparence','Logo du parti'),
('couleur_principale','#0033A0','couleur','apparence','Couleur principale (bleu)'),
('couleur_secondaire','#FFD100','couleur','apparence','Couleur secondaire (jaune)'),
('couleur_accent','#CE1126','couleur','apparence','Couleur d accentuation (rouge)'),
('format_numero_membre','ACEDE-{SEQUENCE}','texte','numerotation','Format du numéro national de membre (ex: ACEDE-00001)'),
('longueur_sequence_numero','5','nombre','numerotation','Longueur de la séquence numérique du numéro membre'),
('prefixe_numero_dossier','DOS','texte','numerotation','Préfixe des numéros de dossiers d adhésion'),
('annee_exercice','2026','nombre','numerotation','Année d exercice en cours'),
('validite_carte_annees','5','nombre','cartes','Durée de validité des cartes de membre (années)'),
('duree_session_minutes','30','nombre','securite','Durée d inactivité avant expiration de session (minutes)'),
('max_tentatives_connexion','5','nombre','securite','Nombre maximal de tentatives de connexion avant verrouillage'),
('duree_verrouillage_minutes','15','nombre','securite','Durée du verrouillage temporaire du compte (minutes)'),
('url_base','http://localhost/ACEDE','texte','general','URL de base de l application');

SET FOREIGN_KEY_CHECKS = 1;
