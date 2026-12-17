# Product report (Bilan produits)

Which products earn, which to restock, reprice or drop, read over a period, in six views of the same data. A side sheet explains each product's verdict.

## Sub-features

- `period`: select "Période": "12 derniers mois", "Depuis le début", "Année {n}"; summary line "{n} encaissés pour {m} articles vendus…"; empty "Aucune vente sur cette période."
- `views`: switch "Vue": Palmarès, Décisions, Concentration, Matrice, Stock, Événements (choice kept in the address).
- `palmares`: ranked bars with "Classer par" (Encaissé, Articles vendus, Remises, Marge), "Rechercher un produit", "Afficher les N produits" / "Afficher les 15 premiers", hover tooltip (Plein tarif, Remises, Encaissé, Marge, En stock); click a bar to open the sheet.
- `decisions`: verdict tiles "Tous", "À réassortir", "À arrêter", "Prix à revoir", "À surveiller", "À garder", "Trop tôt"; table Produit, Verdict, Classe, Quadrant, Vendus, Rythme, Marge, Stock, Tient, Par événement; search; text "Comment c'est calculé".
- `concentration`: curve "Marge cumulée" with the sentence "N produits sur M apportent X % de la marge", bars Marge and Produits.
- `matrix`: scatter per type: pace against margin per unit with the limit lines, quadrants Vedette, Cheval de trait, Énigme, Poids mort; "Hors matrice".
- `stock`: bars "Vendus sur la période" and "Encore en stock", "Classer par" (Stock le plus court, Stock le plus long, Unités en stock), "tient N commandes".
- `events`: heat table products by events with the legend "Teinte : unités vendues pour 100 commandes", "—" when the product was not on sale.
- `sheet`: side sheet "Pourquoi ce verdict" (Temps en vente, Rythme, Marge par unité, Part de la marge, Stock), "D'où vient la marge", "Où il s'est vendu", "Page du produit", "Fermer le détail".

## How to get to it (user POV)

- Menu "Bilan produits" (`/reports/products`); a product name in Palmarès, Décisions or Matrice opens the sheet; the sheet's "Page du produit" goes to the product.
- A past year is only readable in Palmarès and Événements; Décisions, Matrice and the product sheet say "Cette période est terminée : choisissez une période qui va jusqu'à aujourd'hui…", Stock says "Le stock se lit à aujourd'hui : choisissez une période qui va jusqu'à aujourd'hui…".

## Driving it with verify

- Handles: heading "Bilan produits", combobox "Période", view tabs by name, `Voir le détail de {produit}` buttons, dialog "Fermer le détail".
- Tour: each of the six views on the default period (screenshot each), then the sheet opened from a "Voir le détail de …" button ("Pourquoi ce verdict" or "D'où vient la marge").

## Gotchas

- Verdicts need enough orders: the fixture may show many "Trop tôt".
- Not driven: sorting options, search, tooltips contents, matrix hover.
- Fixture dates follow today, so `demo` and `volume` usually have sales in the current year only ("Période" offers "12 derniers mois", "Année {current}", "Depuis le début"): the past-period notices are reachable only once an earlier year has orders (in early January, or after adding an order dated last year).
