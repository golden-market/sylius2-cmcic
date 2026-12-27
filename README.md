# golden-market/sylius2-cmcic

Paiement par carte CM-CIC (Monetico, API classique TPE + clé MAC) pour Sylius 2.

> Premier jet, à valider. Aucun paiement n'a encore été fait avec un contrat réel : le format des
> échanges est repris d'un module tiers et vérifié seulement contre lui-même. À essayer avec les clés
> de test de la banque avant tout usage.

Installation : [docs/INSTALLATION.md](docs/INSTALLATION.md).

Ce que fait le plugin :

- passerelle `cmcic` (Payment Request, sans Payum) ; les identifiants sont des variables d'environnement, rien en base ;
- carte proposée nulle part tant que les identifiants manquent ;
- notification serveur : signature, TPE et montant vérifiés, `payetest` ignoré en production, traitement unique ;
- un refus ne clôt pas le paiement (le client peut réessayer).

Non couvert : remboursement automatique, paiement fractionné.
