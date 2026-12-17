#import "common.typ": template
#import "@preview/payqr-swiss:0.6.0": swiss-qr-bill

// Données :
// - facture : la facture avec ses `lignes` (dans l'ordre d'impression) ; `numero` null = aperçu avant émission
// - rappel : null pour la facture, sinon son `numero` (1, 2...), sa `date`, sa `date_echeance`, les `frais`
//   dus (ceux de ce rappel et des précédents) et le `total` à payer, frais compris
// - intervention : l'intervention avec sa `localite`
// - sis : les paramètres du SIS avec sa `localite`
// - unites : abréviation par id d'unité
#let (facture, rappel, intervention, sis, unites) = json("facture.json")

#let filigrane = if facture.numero == none { "BROUILLON" } else if facture.statut == -1 { "ANNULÉE" }
#show: doc => template(
  background: if filigrane != none {
    rotate(-35deg, text(size: 90pt, weight: "bold", fill: luma(200), filigrane))
  },
  doc,
)

// Rien ne doit être imprimé sur le bulletin de versement : pas de numéro sur sa page
#set page(footer: context {
  let pagesBulletin = query(<bulletin>).map(bulletin => bulletin.location().page())
  if here().page() not in pagesBulletin {
    align(center)[#here().page() / #counter(page).final().first()]
  }
})

#let gris = luma(100)
#let dateEcheance = if rappel != none { rappel.date_echeance } else { facture.date_echeance }
#let totalAPayer = if rappel != none { rappel.total } else { facture.total }

#let formatDateFacture(date) = [#date.slice(8, 10).#date.slice(5, 7).#date.slice(0, 4)]

// "4169.75" -> "4'169.75"
#let formatMontant(montant) = {
  let (entier, decimales) = montant.split(".")
  let signe = if entier.starts-with("-") { "-" } else { "" }
  let chiffres = entier.trim("-").rev().clusters().chunks(3).map(c => c.join()).join("'").rev()
  signe + chiffres + "." + decimales
}

// "18.00" -> "18", "2.50" -> "2.5"
#let formatQuantite(quantite) = quantite.trim("0", at: end).trim(".", at: end)

// --- Expéditeur et débiteur ---

// Le débiteur est à droite, à la hauteur de la fenêtre d'une enveloppe suisse
#v(0.5cm)
#grid(
  columns: (1fr, 8cm),
  [
    *#sis.nom* \
    #sis.rue #sis.numero \
    #sis.localite.npa #sis.localite.designation \
    #if sis.email != none [#sis.email]
  ],
  {
    v(1.2cm)
    set text(size: 10.5pt)
    facture.debiteur.split("\n").map(ligne => [#ligne]).join(linebreak())
  },
)

#v(0.8cm)

// --- En-tête ---

#text(size: 16pt, weight: "bold")[#if rappel != none [Rappel #rappel.numero -- ]Facture #facture.numero]

#v(0.2cm)

#grid(
  columns: (auto, 1fr, auto, auto),
  column-gutter: (0.4cm, 0.8cm, 0.4cm),
  row-gutter: 0.22cm,
  [*Intervention*], [#intervention.objet], [*Facturée le*], [#formatDateFacture(facture.date_emission)],
  [*Date*],
  [#formatDateFacture(intervention.date_debut)],
  ..if rappel != none {
    ([*Rappel du*], [#formatDateFacture(rappel.date)])
  } else {
    ([*Échéance*], [#formatDateFacture(dateEcheance)])
  },
  [*Lieu*],
  // La localité "-" n'est pas imprimée
  (
    if intervention.localite.designation != "-" [#intervention.localite.npa #intervention.localite.designation],
    if intervention.lieu != "" [#intervention.lieu],
  )
    .filter(partie => partie != none)
    .join(", "),
  ..if rappel != none { ([*Nouveau délai*], [#formatDateFacture(dateEcheance)]) },
  ..if facture.reference_debiteur != none { ([*Votre réf.*], [#facture.reference_debiteur]) },
)

#if rappel != none and filigrane == none {
  v(0.4cm)
  [Sauf erreur de notre part, cette facture n'a pas encore été payée. Nous vous remercions de la régler dans le
    nouveau délai. Si vous l'avez payée entre-temps, ne tenez pas compte de ce rappel.]
}

#v(0.6cm)

// --- Lignes ---

// `titre` : nom du véhicule, du matériel ou du tarif, au-dessus de sa première ligne. Il est dans
// la même cellule pour ne pas rester seul en bas de page.
#let ligneTableau(ligne, titre) = {
  let offert = ligne.facturation == 2

  let designation = {
    if titre != none [*#titre* \ ]
    if ligne.titre != none { h(0.4cm) }
    ligne.designation
    if offert [ #text(fill: gris)[(offert)]]
    if ligne.complement != none {
      linebreak()
      text(size: 8pt, fill: gris, ligne.complement)
    }
  }

  // Une information n'a pas de montant
  if ligne.facturation == none {
    return (table.cell(colspan: 5, breakable: false, designation),)
  }

  let montants = (
    if ligne.quantite != none { formatQuantite(ligne.quantite) },
    if ligne.type_unite_id != none { unites.at(str(ligne.type_unite_id)) },
    if ligne.prix != none { formatMontant(ligne.prix) } else { text(fill: gris)[coût effectif] },
    if offert { text(fill: gris, strike(formatMontant(ligne.total))) } else { formatMontant(ligne.total) },
  )

  (
    table.cell(breakable: false, designation),
    // Sous un titre, les montants sont à la hauteur de la désignation
    ..montants.map(montant => if titre != none [\ #montant] else [#montant]),
  )
}

#let lignesTableau = ()
#let groupePrecedent = none
#for ligne in facture.lignes {
  // Deux véhicules peuvent avoir le même nom, d'où les clés en plus du titre
  let groupe = (ligne.intervention_vehicule_id, ligne.intervention_materiel_id, ligne.titre)
  lignesTableau += ligneTableau(ligne, if groupe != groupePrecedent { ligne.titre })
  groupePrecedent = groupe
}

#table(
  stroke: none,
  fill: none,
  inset: (x: 5pt, y: 3.5pt),
  columns: (1fr, auto, auto, auto, 2.4cm),
  align: (start, end, start, end, end),
  table.header([Désignation], [Quantité], [Unité], [Prix], [Total CHF]),
  table.hline(),
  ..lignesTableau,
  table.hline(),
  ..if rappel != none and rappel.frais.len() > 0 {
    // Détail du total, séparé de lui par un filet
    (
      table.cell(colspan: 4, align: end, inset: (top: 8pt))[Total de la facture],
      table.cell(inset: (top: 8pt), formatMontant(facture.total)),
    )
    for rappelFacture in rappel.frais {
      (
        table.cell(colspan: 4, align: end)[
          Frais de rappel #text(fill: gris)[(#formatDateFacture(rappelFacture.date))]
        ],
        formatMontant(rappelFacture.frais),
      )
    }
    (table.cell(colspan: 5, inset: (y: 1.5pt))[], table.hline(stroke: 0.5pt))
  },
  table.cell(colspan: 4, align: end, inset: (y: 7pt), text(size: 11pt)[*Total à payer*]),
  table.cell(inset: (y: 7pt), text(size: 11pt)[*#formatMontant(totalAPayer)*]),
)

// --- Remarque et paiement ---

#if facture.remarque != none {
  v(0.2cm)
  facture.remarque
}

// --- Bulletin de versement ---

// Ni l'aperçu ni une facture annulée ne doivent pouvoir être payés
#if filigrane == none {
  [Payable jusqu'au *#formatDateFacture(dateEcheance)* avec le bulletin de versement ci-joint.]

  // Le bulletin occupe les 10.5 cm du bas de la page, marges comprises (2 cm en bas et à gauche) :
  // il passe au bas de la page suivante s'il n'a pas la place
  place(bottom + left, float: true, block(height: 8.5cm, width: 100%)[
    #place(top + left, dx: -2cm, swiss-qr-bill(
      language: "fr",
      font: "Liberation Sans", // Police admise par la norme
      account: sis.iban,
      creditor-name: sis.nom,
      creditor-street: sis.rue,
      creditor-building: sis.numero,
      creditor-postal-code: str(sis.localite.npa),
      creditor-city: sis.localite.designation,
      amount: float(totalAPayer),
      currency: "CHF",
      reference-type: "NON",
      additional-info: "Facture " + facture.numero + if rappel != none { ", rappel " + str(rappel.numero) },
    ))
    <bulletin>
  ])
}
