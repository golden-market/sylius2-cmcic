# Installation

## 1. Paquet

```bash
composer config repositories.cmcic vcs https://github.com/golden-market/sylius2-cmcic.git
composer require golden-market/sylius2-cmcic:dev-main
```

## 2. Bundle et route

`config/bundles.php` :

```php
GoldenMarket\SyliusCmcicPlugin\GoldenMarketSyliusCmcicPlugin::class => ['all' => true],
```

`config/routes/golden_market_cmcic.yaml` (sans préfixe de langue) :

```yaml
golden_market_cmcic:
    resource: '@GoldenMarketSyliusCmcicPlugin/config/routes/shop.yaml'
```

Si la boutique ferme ses pages aux visiteurs, `/payment/cmcic/notify` doit rester ouverte.

## 3. Identifiants

Dans `.env.local` du serveur, jamais dans le dépôt :

| Variable | Valeur |
|---|---|
| `MONETICO_TPE` | numéro de TPE |
| `MONETICO_SOCIETE` | code société |
| `MONETICO_KEY` | clé de 40 caractères remise par la banque |
| `MONETICO_MODE` | `test` (défaut) ou `production`, écrit exactement ainsi (sinon la carte n'est pas proposée) ; **mettre `production` à la mise en ligne** |

Puis `php bin/console cache:clear`.

## 4. Moyen de paiement

```bash
php bin/console golden-market:cmcic:create-method <CODE_CANAL>... --apply
```

## 5. Chez la banque

Adresse de notification (« CGI2 ») : `https://<domaine>/payment/cmcic/notify`, une seule par TPE.

## 6. Essai

Faire un paiement avec les cartes de test de la banque, puis vérifier que la commande passe à « payée ».
Journal à surveiller : « CM-CIC took money that the order does not expect ».
Un remboursement se fait dans l'interface Monetico, puis se marque dans l'admin.
