# Référentiel géographique RDC — groupements, quartiers et villages

Paquet d'import par province (`*.json.gz`) utilisé par la page
**Territoire › Importer le référentiel** (super administrateur national).

## Source et licence

> RDC Localités — 243Comunity (https://github.com/243Comunity/rdc-localites)
> Données sous licence Creative Commons Attribution 4.0 International (CC BY 4.0).

Assemblé dans le « Référentiel géographique RDC v1.0 » du 18 décembre 2026.
Base de travail ouverte, **non certifiée par l'administration congolaise**.

Adaptations faites pour ACEDE : noms passés en casse de titre, rapprochement
des communes / secteurs / chefferies avec le référentiel ACEDE par nom
normalisé (voir `rapport_rapprochement.json`), fusion des doublons de nom sous
un même parent, suffixe numérique sur 18 villages homonymes. Les exports
OpenStreetMap (ODbL), GRID3 et OCHA de l'archive ne sont pas repris.

## Ce que l'import fait

- Ajoute les groupements (sous secteur ou chefferie), quartiers (sous commune)
  et villages (sous groupement) avec leur code d'origine (`code_source`) et la
  position GPS des villages.
- Ne supprime rien et ne renomme rien. Une entité existante du même nom sous
  le même parent est reprise (son code d'origine est complété).
- Peut être relancé sans créer de doublon.

## Non repris

- Kinshasa : la source ne donne pas de quartiers pour ses communes.
- 35 secteurs / chefferies sans équivalent sûr dans ACEDE (liste dans
  `rapport_rapprochement.json`), soit environ 3 100 villages.
