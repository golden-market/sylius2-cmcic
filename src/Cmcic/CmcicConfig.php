<?php

declare(strict_types=1);

namespace GoldenMarket\SyliusCmcicPlugin\Cmcic;

use Sylius\Component\Payment\Model\PaymentMethodInterface;

/** One CM-CIC (Monetico) contract, as typed on the payment method in the admin. */
final class CmcicConfig
{
    public const GATEWAY = 'cmcic';

    public const TEST = 'test';

    public const PRODUCTION = 'production';

    public function __construct(
        public readonly string $tpe = '',
        public readonly string $company = '',
        #[\SensitiveParameter]
        public readonly string $key = '',
        private readonly string $mode = self::TEST,
    ) {
    }

    /** Empty, so never configured, for a method that is not a CM-CIC one. */
    public static function fromMethod(?PaymentMethodInterface $method): self
    {
        $gateway = $method?->getGatewayConfig();
        if (null === $gateway || !self::isCard($method)) {
            return new self();
        }
        $config = array_map(static fn (mixed $value): string => is_string($value) ? trim($value) : '', $gateway->getConfig());

        return new self($config['tpe'] ?? '', $config['company'] ?? '', $config['key'] ?? '', $config['mode'] ?? self::TEST);
    }

    public static function isCard(?PaymentMethodInterface $method): bool
    {
        return self::GATEWAY === $method?->getGatewayConfig()?->getFactoryName();
    }

    public function isConfigured(): bool
    {
        return '' !== $this->tpe && '' !== $this->company && null !== $this->binaryKey() &&
            in_array($this->mode, [self::TEST, self::PRODUCTION], true);
    }

    /** The key given by the bank ends with two characters that are recoded before use. */
    public function binaryKey(): ?string
    {
        if (40 !== strlen($this->key)) {
            return null;
        }
        $start = substr($this->key, 0, 38);
        $end = substr($this->key, 38, 2) . '00';
        $first = ord($end[0]);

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
