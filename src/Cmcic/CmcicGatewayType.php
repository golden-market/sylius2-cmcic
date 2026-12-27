<?php

declare(strict_types=1);

namespace GoldenMarket\SyliusCmcicPlugin\Cmcic;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/** The contract typed in the admin. Sylius stores the gateway configuration encrypted. */
#[AutoconfigureTag('sylius.gateway_configuration_type', ['type' => CmcicConfig::GATEWAY, 'label' => 'golden_market_cmcic.gateway'])]
final class CmcicGatewayType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $required = new NotBlank(groups: ['sylius']);

        $builder
            ->add('tpe', TextType::class, ['label' => 'golden_market_cmcic.tpe', 'constraints' => [$required]])
            ->add('company', TextType::class, ['label' => 'golden_market_cmcic.company', 'constraints' => [$required]])
            // Never sent back to the page.
            ->add('key', PasswordType::class, [
                'label' => 'golden_market_cmcic.key',
                'help' => 'golden_market_cmcic.key_help',
                'required' => false,
                'attr' => ['autocomplete' => 'new-password'],
                'constraints' => [$required, new Callback(self::checkKey(...), groups: ['sylius'])],
            ])
            ->add('mode', ChoiceType::class, [
                'label' => 'golden_market_cmcic.mode',
                'choices' => ['golden_market_cmcic.test' => CmcicConfig::TEST, 'golden_market_cmcic.production' => CmcicConfig::PRODUCTION],
            ])
            // A key left empty keeps the one already saved.
            ->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event): void {
                $data = $event->getData();
                $saved = $event->getForm()->getData();
                if (is_array($data) && '' === ($data['key'] ?? '') && is_array($saved) && is_string($saved['key'] ?? null)) {
                    $data['key'] = $saved['key'];
                    $event->setData($data);
                }
            })
        ;
    }

    public static function checkKey(mixed $key, ExecutionContextInterface $context): void
    {
        if (is_string($key) && '' !== $key && null === (new CmcicConfig(key: trim($key)))->binaryKey()) {
            $context->buildViolation('golden_market_cmcic.key_invalid')->addViolation();
        }
    }
}
