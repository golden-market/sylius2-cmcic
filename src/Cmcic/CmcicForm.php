<?php

declare(strict_types=1);

namespace GoldenMarket\SyliusCmcicPlugin\Cmcic;

use Sylius\Component\Core\Model\AddressInterface;
use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\Model\PaymentInterface;

/** The fields posted to the Monetico payment page. */
final class CmcicForm
{
    public function __construct(
        private readonly CmcicSeal $seal,
    ) {
    }

    /** One per payment: Monetico refuses to take the same reference twice. */
    public static function reference(PaymentInterface $payment): string
    {
        return 'P' . str_pad((string) $payment->getId(), 11, '0', \STR_PAD_LEFT);
    }

    public static function amount(PaymentInterface $payment): string
    {
        $cents = (int) $payment->getAmount();

        return sprintf('%d.%02d%s', intdiv($cents, 100), $cents % 100, $payment->getCurrencyCode());
    }

    /** @return array<string, string> */
    public function fields(PaymentInterface $payment, CmcicConfig $config, string $returnUrl, string $hash, \DateTimeInterface $now): array
    {
        $order = $payment->getOrder();
        if (!$order instanceof OrderInterface) {
            throw new \RuntimeException('Payment without an order.');
        }
        $billing = $order->getBillingAddress() ?? $order->getShippingAddress();
        $email = (string) $order->getCustomer()?->getEmail();
        if (null === $billing || '' === $email) {
            throw new \RuntimeException('Order without an address or an email.');
        }
        $shipping = $order->getShippingAddress();

        $fields = [
            'TPE' => $config->tpe,
            'societe' => $config->company,
            'version' => '3.0',
            // Only French and English are used by the shops.
            'lgue' => str_starts_with((string) $order->getLocaleCode(), 'en') ? 'EN' : 'FR',
            'date' => $now->format('d/m/Y:H:i:s'),
            'montant' => self::amount($payment),
            'reference' => self::reference($payment),
            'mail' => $email,
            'texte-libre' => $this->encode(['hash' => $hash]),
            'contexte_commande' => $this->encode(array_filter([
                'billing' => $this->address($billing),
                'shipping' => null === $shipping ? null : $this->address($shipping),
            ])),
            'url_retour_ok' => $returnUrl,
            // Says the customer came back without paying: the notification may not have arrived yet.
            'url_retour_err' => $returnUrl . (str_contains($returnUrl, '?') ? '&' : '?') . 'error=1',
        ];
        $fields['MAC'] = $this->seal->seal($fields, $config);

        return $fields;
    }

    /** @return array<string, string> */
    private function address(AddressInterface $address): array
    {
        $street = (string) $address->getStreet();

        return array_filter([
            'firstName' => mb_substr((string) $address->getFirstName(), 0, 45),
            'lastName' => mb_substr((string) $address->getLastName(), 0, 45),
            'addressLine1' => mb_substr($street, 0, 50),
            'addressLine2' => mb_substr($street, 50, 50),
            'city' => mb_substr((string) $address->getCity(), 0, 50),
            'postalCode' => mb_substr((string) $address->getPostcode(), 0, 10),
            'country' => strtoupper((string) $address->getCountryCode()),
        ], static fn (string $value): bool => '' !== $value);
    }

    /** @param array<string, mixed> $data */
    private function encode(array $data): string
    {
        return base64_encode(json_encode($data, \JSON_THROW_ON_ERROR));
    }
}
