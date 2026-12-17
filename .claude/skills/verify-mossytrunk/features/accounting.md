# Accounting

URSSAF turnover declarations by month or quarter, and a CSV export of orders for the accountant.

## Sub-features

- `year`: select "Année".
- `periodicity`: toggle group (aria-label "Déclarer à l'URSSAF") in the page header next to "Année": "Chaque mois" and "Chaque trimestre" (toasts "Vous déclarez désormais chaque …").
- `pending`: under "Déclarations URSSAF", line "Encore N période à déclarer :" listing the pending periods other than the selected one as buttons that select them (hidden when none); below the ledger, the year total "{année} : CA, cotisations".
- `ledger`: grid "Périodes de l'année", each cell with the amount and a status: Déclarée, Montant modifié, En retard, À déclarer, En cours, À venir, Avant l'activité.
- `slip`: the selected period's declaration: dates, "Ventes de marchandises (BIC)", Commandes, "Cotisations estimées", "À déclarer avant le", "Répartition par moyen de paiement".
- `declare`: "Marquer comme déclarée (N commandes)" (toast "… marquée comme déclarée."); "Annuler la déclaration" with confirmation; "Montant modifié" when orders changed after declaring.
- `stock-potential`: card "Stock à vendre": "Articles en stock", "Chiffre d'affaires potentiel", "URSSAF estimée", "Coût du stock restant", "Revenu potentiel".
- `export`: card "Exporter les commandes": "Mois dernier", "Trimestre dernier", "Cette année", "Période personnalisée" (two dates), summary "Toutes les commandes du … au …", "Télécharger le CSV".

## How to get to it (user POV)

- Menu "Comptabilité" (`/accounting`); opens on the first pending period, else the current one; the ledger cells select a period.

## Driving it with verify

- Handles: heading "Comptabilité", combobox "Année", buttons "Chaque mois" / "Chaque trimestre", ledger cells named like "Octobre 2026 : 3 523 €, En retard", link "Télécharger le CSV" (download event; file `commandes-<from>-au-<to>.csv`).
- Tour: the page, "Chaque trimestre" then back to "Chaque mois", the October ledger cell, the default export (last month) downloaded.
- Stored: `verify sql "select declaration_periodicity from workspace where name = 'Atelier Mousse'"`.

## Gotchas

- The periodicity change is saved at once (toast, one `PUT` per click). A second click made while the first save is still running is dropped, yet the buttons show the second choice: wait for the toast before clicking again, and check `verify sql` afterwards. The tour sets it back to monthly.
- Not driven: declaring a period ("Marquer comme déclarée"), withdrawing it, the export presets other than the default, the custom range.
