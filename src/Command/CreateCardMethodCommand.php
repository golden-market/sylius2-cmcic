<?php

declare(strict_types=1);

namespace GoldenMarket\SyliusCmcicPlugin\Command;

use Doctrine\ORM\EntityManagerInterface;
use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicConfig;
use Sylius\Component\Channel\Repository\ChannelRepositoryInterface;
use Sylius\Component\Core\Model\PaymentMethodInterface;
use Sylius\Component\Payment\Repository\PaymentMethodRepositoryInterface;
use Sylius\Resource\Factory\FactoryInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(
    name: 'golden-market:cmcic:create-method',
    description: 'Creates the CM-CIC card payment method on the given channels',
)]
final class CreateCardMethodCommand extends Command
{
    /**
     * @param ChannelRepositoryInterface<\Sylius\Component\Channel\Model\ChannelInterface> $channels
     * @param PaymentMethodRepositoryInterface<PaymentMethodInterface> $methods
     * @param FactoryInterface<PaymentMethodInterface> $methodFactory
     * @param FactoryInterface<\Sylius\Component\Payment\Model\GatewayConfigInterface> $gatewayFactory
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        #[Autowire(service: 'sylius.repository.channel')]
        private readonly ChannelRepositoryInterface $channels,
        #[Autowire(service: 'sylius.repository.payment_method')]
        private readonly PaymentMethodRepositoryInterface $methods,
        #[Autowire(service: 'sylius.factory.payment_method')]
        private readonly FactoryInterface $methodFactory,
        #[Autowire(service: 'sylius.factory.gateway_config')]
        private readonly FactoryInterface $gatewayFactory,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        // Not in the attribute: its "help" argument needs Symfony 7.3.
        $this->setHelp(<<<'HELP'
  php bin/console golden-market:cmcic:create-method WEB CE           (dry run)
  php bin/console golden-market:cmcic:create-method WEB CE --apply

An existing method of the same code is left untouched. The card is offered once its contract is
typed on the method in the admin.
HELP);
        $this->addArgument('channels', InputArgument::REQUIRED | InputArgument::IS_ARRAY, 'Channel codes')
            ->addOption('code', null, InputOption::VALUE_REQUIRED, 'Code of the payment method', 'carte')
            ->addOption('apply', null, InputOption::VALUE_NONE, 'Write the changes');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        /** @var list<string> $codes */
        $codes = $input->getArgument('channels');
        /** @var string $code */
        $code = $input->getOption('code');

        $channels = [];
        foreach ($codes as $channelCode) {
            $channel = $this->channels->findOneByCode($channelCode);
            if (null === $channel) {
                $io->error(sprintf('Channel %s does not exist.', $channelCode));

                return Command::FAILURE;
            }
            $channels[] = $channel;
        }
        if (null !== $this->methods->findOneBy(['code' => $code])) {
            $io->success(sprintf('Payment method "%s" already exists: nothing to do.', $code));

            return Command::SUCCESS;
        }

        $gateway = $this->gatewayFactory->createNew();
        $gateway->setFactoryName(CmcicConfig::GATEWAY);
        $gateway->setGatewayName(CmcicConfig::GATEWAY);
        $gateway->setConfig([]);
        if (method_exists($gateway, 'setUsePayum')) {
            $gateway->setUsePayum(false);
        }

        $method = $this->methodFactory->createNew();
        $method->setCode($code);
        $method->setGatewayConfig($gateway);
        $method->setEnabled(true);
        foreach (['fr_FR' => 'Carte bancaire', 'en_US' => 'Bank card'] as $locale => $name) {
            $method->setCurrentLocale($locale);
            $method->setFallbackLocale($locale);
            $method->setName($name);
        }
        foreach ($channels as $channel) {
            $method->addChannel($channel);
        }

        if (!$input->getOption('apply')) {
            $io->note(sprintf('Dry run: would create "%s" on %s. Add --apply.', $code, implode(', ', $codes)));

            return Command::SUCCESS;
        }
        $this->entityManager->persist($method);
        $this->entityManager->flush();
        $io->success(sprintf('Payment method "%s" created on %s.', $code, implode(', ', $codes)));

        return Command::SUCCESS;
    }
}
