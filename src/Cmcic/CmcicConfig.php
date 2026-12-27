<?php

declare(strict_types=1);

namespace GoldenMarket\SyliusCmcicPlugin\Cmcic;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** The CM-CIC (Monetico) contract, from the environment: nothing of it is kept in the database. */
final class CmcicConfig
{
    public const GATEWAY = 'cmcic';

    private const PRODUCTION = 'production';

    public function __construct(
        #[Autowire('%env(string:MONETICO_TPE)%')]
        public readonly string $tpe,
        #[Autowire('%env(string:MONETICO_SOCIETE)%')]
        public readonly string $company,
        #[Autowire('%env(string:MONETICO_KEY)%')]
        #[\SensitiveParameter]
        public readonly string $key,
        #[Autowire('%env(string:MONETICO_MODE)%')]
        private readonly string $mode,
    ) {
    }

    public function isConfigured(): bool
    {
        return '' !== $this->tpe && '' !== $this->company && 40 === strlen($this->key);
    }

    public function isProduction(): bool
    {
        return self::PRODUCTION === $this->mode;
    }

    public function paymentUrl(): string
    {
        return $this->isProduction()
            ? 'https://p.monetico-services.com/paiement.cgi'
            : 'https://p.monetico-services.com/test/paiement.cgi';
    }
}
