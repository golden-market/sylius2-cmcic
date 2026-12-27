<?php

declare(strict_types=1);

namespace GoldenMarket\SyliusCmcicPlugin\Cmcic;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** The CM-CIC (Monetico) contract, from the environment: nothing of it is kept in the database. */
final class CmcicConfig
{
    public const GATEWAY = 'cmcic';

    private const TEST = 'test';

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

    /** A mistyped mode or key offers no card, rather than a test platform or an error page. */
    public function isConfigured(): bool
    {
        return '' !== $this->tpe && '' !== $this->company && null !== $this->binaryKey()
            && in_array($this->mode, [self::TEST, self::PRODUCTION], true);
    }

    /** The key given by the bank ends with two characters that are recoded before use. */
    public function binaryKey(): ?string
    {
        if (40 !== strlen($this->key)) {
            return null;
        }
        $start = substr($this->key, 0, 38);
        $end = substr($this->key, 38, 2) . '00';
        $first = ord($end);

        if ($first > 70 && $first < 97) {
            $start .= chr($first - 23) . $end[1];
        } elseif ('M' === $end[1]) {
            $start .= $end[0] . '0';
        } else {
            $start .= substr($end, 0, 2);
        }
        $binary = ctype_xdigit($start) ? hex2bin($start) : false;

        return false === $binary ? null : $binary;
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
