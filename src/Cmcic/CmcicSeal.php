<?php

declare(strict_types=1);

namespace GoldenMarket\SyliusCmcicPlugin\Cmcic;

/**
 * The MAC of the Monetico 3.0 protocol: HMAC-SHA1 of the fields sorted by name, "name=value"
 * joined by "*". Adapted from lake-dynamics/sylius-monetico-plugin (MIT).
 */
final class CmcicSeal
{
    public function __construct(private readonly CmcicConfig $config)
    {
    }

    /** @param array<string, string> $fields */
    public function seal(array $fields): string
    {
        ksort($fields, \SORT_STRING);
        $pairs = [];
        foreach ($fields as $name => $value) {
            $pairs[] = $name . '=' . $value;
        }

        return hash_hmac('sha1', implode('*', $pairs), $this->binaryKey());
    }

    /** @param array<string, string> $fields as received, with their MAC */
    public function isSealed(array $fields): bool
    {
        $seal = strtolower($fields['MAC'] ?? '');
        unset($fields['MAC']);

        return $this->config->isConfigured() && hash_equals($this->seal($fields), $seal);
    }

    /** The key given by the bank ends with two characters that are recoded before use. */
    private function binaryKey(): string
    {
        $key = $this->config->key;
        $start = substr($key, 0, 38);
        $end = substr($key, 38, 2) . '00';
        $first = ord($end);

        if ($first > 70 && $first < 97) {
            $start .= chr($first - 23) . $end[1];
        } elseif ('M' === $end[1]) {
            $start .= $end[0] . '0';
        } else {
            $start .= substr($end, 0, 2);
        }

        $binary = ctype_xdigit($start) ? hex2bin($start) : false;

        return false !== $binary ? $binary : throw new \RuntimeException('MONETICO_KEY is not a valid Monetico key.');
    }
}
