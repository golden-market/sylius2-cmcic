<?php

declare(strict_types=1);

namespace GoldenMarket\SyliusCmcicPlugin\Cmcic;

/**
 * The MAC of the Monetico 3.0 protocol: HMAC-SHA1 of the fields sorted by name, "name=value"
 * joined by "*". Adapted from lake-dynamics/sylius-monetico-plugin (MIT).
 */
final class CmcicSeal
{
    /** @param array<string, string> $fields */
    public function seal(array $fields, CmcicConfig $config): string
    {
        ksort($fields, \SORT_STRING);
        $pairs = [];
        foreach ($fields as $name => $value) {
            $pairs[] = $name . '=' . $value;
        }

        $key = $config->binaryKey() ?? throw new \RuntimeException('Invalid Monetico key.');

        return hash_hmac('sha1', implode('*', $pairs), $key);
    }

    /** @param array<string, string> $fields as received, with their MAC */
    public function isSealed(array $fields, CmcicConfig $config): bool
    {
        $seal = strtolower($fields['MAC'] ?? '');
        unset($fields['MAC']);

        return $config->isConfigured() && hash_equals($this->seal($fields, $config), $seal);
    }
}
