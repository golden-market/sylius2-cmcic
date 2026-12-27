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

## 3. Clé de chiffrement

Sylius chiffre en base la configuration des moyens de paiement. Chaque serveur a sa propre clé,
hors dépôt :

```bash
php bin/console sylius:payment:generate-key
```

La commande écrit la clé à l'emplacement donné par `SYLIUS_PAYMENT_ENCRYPTION_KEY_PATH` : vérifier
qu'il ne désigne pas une clé de test versionnée. Sauvegarder ce fichier : sans lui, la
configuration enregistrée est illisible. **Changer de clé après coup rend aussi illisible ce qui
est déjà enregistré** : la générer avant de saisir le contrat, sinon ressaisir ensuite tous les
moyens de paiement.

L'API d'administration ne renvoie pas la clé ; une mise à jour du moyen de paiement par l'API qui
remplace sa configuration doit donc la fournir de nouveau.

## 4. Moyen de paiement

```bash
php bin/console golden-market:cmcic:create-method <CODE_CANAL>... --apply
```

Puis, dans l'admin, **Configuration > Moyens de paiement > Carte bancaire** : numéro de TPE, code
société, clé de 40 caractères remise par la banque, plateforme (test ou production). La clé n'est
jamais réaffichée. La carte n'est proposée nulle part tant que ces champs ne sont pas remplis.
**Choisir « Production » à la mise en ligne.**

## 5. Chez la banque

Adresse de notification (« CGI2 ») : `https://<domaine>/payment/cmcic/notify`, une seule par TPE.

## 6. Essai

Faire un paiement avec les cartes de test de la banque, puis vérifier que la commande passe à « payée ».
Journal à surveiller : « CM-CIC took money that the order does not expect ».
Un remboursement se fait dans l'interface Monetico, puis se marque dans l'admin.
