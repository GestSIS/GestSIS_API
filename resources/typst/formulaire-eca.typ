#import "common.typ": template
#show: template

// Formulaire officiel : sans le logo du SIS
#set page(header: none, margin: (top: 2cm))

// Formulaire 103 de l'ECA Jura « Statistiques sapeurs-pompiers » : disposition et textes du document
// officiel (Form.103-2016.3)
#let (annee, sis, arrondissement, effectif, interventions, sauvetages) = json("formulaire-eca.json")

#set text(size: 10pt, lang: "fr")

#let note(numero) = super[#numero]
#let titre(contenu) = underline(strong(contenu))
#let formatHeures(heures) = str(calc.round(heures, digits: 2))
#let valeur(libelle, nombre) = grid(
  columns: (1fr, auto),
  align: (left + horizon, right + horizon),
  text(size: 8pt, libelle), strong[#nombre],
)

#grid(
  columns: (1fr, auto),
  align: (left, right + bottom),
  text(size: 11pt)[*Service de défense contre l'incendie et de secours \ du Canton du Jura*],
  text(size: 8pt)[Form.103-2016.3],
)
#v(0.1cm)
#grid(
  columns: (3fr, 2fr),
  row-gutter: 0.35cm,
  text(size: 11pt)[*Statistiques sapeurs-pompiers / Année #annee*], text(size: 11pt)[Arrondissement #arrondissement],
  grid.cell(colspan: 2)[SIS : #sis],
)
#v(0.1cm)
Le présent formulaire doit être envoyé à l'ECA Jura jusqu'au *15 janvier au plus tard.*

#table(
  columns: (1fr, 5.4cm),
  align: left + horizon,
  inset: (x: 0.15cm, y: 0.155cm),
  stroke: 0.5pt,
  fill: none,
  titre[Effectif], align(center, titre[Nombre]),
  [Effectif du SIS], align(right)[*#effectif.total*],
  table.cell(rowspan: 3, align: right + horizon)[dont],
  valeur([Hommes], effectif.hommes),
  valeur([Femmes], effectif.femmes),
  valeur([Queer], effectif.queer),
  table.cell(rowspan: 3, align: right + horizon)[dont],
  valeur([Officiers], effectif.officiers),
  valeur([Sous-officiers], effectif.sous_officiers),
  valeur([Instructeur], effectif.instructeurs),

  [#titre[Interventions]#note(1)], align(center, titre[Nombre]),
  // La note 1 est celle du titre
  ..interventions
    .enumerate(start: 2)
    .map(((numero, statistique)) => (
      table.cell(rowspan: 2)[#statistique.description#note(numero)],
      valeur([Nombre d'intervention], statistique.nb),
      valeur([Nombre d'heures \*\*\*], formatHeures(statistique.heures)),
    ))
    .flatten(),
  table.cell(rowspan: 2, titre[Sauvetages]),
  valeur([de personnes#note(13)], sauvetages.personnes),
  valeur([d'animaux#note(14)], sauvetages.animaux),
)

#v(0.3cm)
#grid(
  columns: (1fr, 1fr),
  [Lieu et date :], [Signature :],
)
