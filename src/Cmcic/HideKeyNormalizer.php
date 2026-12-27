<?php

declare(strict_types=1);

namespace GoldenMarket\SyliusCmcicPlugin\Cmcic;

use Sylius\Component\Payment\Model\GatewayConfigInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/** The admin API serialises the gateway configuration: the MAC key is left out of it. */
#[AutoconfigureTag('serializer.normalizer', ['priority' => 128])]
final class HideKeyNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    private const DONE = 'golden_market_cmcic.key_hidden';

    /**
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>|string|int|float|bool|\ArrayObject<string, mixed>|null
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = $this->normalizer->normalize($object, $format, [self::DONE => true] + $context);
        if (is_array($data) && is_array($data['config'] ?? null)) {
            unset($data['config']['key']);
        }

        return $data;
    }

    /** @param array<string, mixed> $context */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return !isset($context[self::DONE]) && $data instanceof GatewayConfigInterface && CmcicConfig::GATEWAY === $data->getFactoryName();
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [GatewayConfigInterface::class => false];
    }
}
