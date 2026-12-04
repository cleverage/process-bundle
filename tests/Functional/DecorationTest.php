<?php

declare(strict_types=1);

/*
 * This file is part of the CleverAge/ProcessBundle package.
 *
 * Copyright (c) Clever-Age
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace CleverAge\ProcessBundle\Tests\Functional;

use CleverAge\ProcessBundle\Tests\App\DecoratingProcessConfigurationRegistry;
use CleverAge\ProcessBundle\Tests\App\DecoratingProcessManager;
use CleverAge\ProcessBundle\Tests\App\DecoratingTransformerRegistry;
use CleverAge\ProcessBundle\Tests\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The process manager and the registries decorated by an application (see TestKernel, environment "decorated"): the
 * services of the bundle are typed on the interfaces, so they get the decorators, and the reset of the services goes
 * through the decorators to the services of the bundle.
 */
#[CoversNothing]
class DecorationTest extends KernelTestCase
{
    public function testTheDecoratorsAreUsed(): void
    {
        $command = (new Application(self::bootKernel(['environment' => 'decorated'])))->find('cleverage:process:execute');
        $tester = new CommandTester($command);

        self::assertSame(0, $tester->execute(['processCodes' => ['test.run']]));

        // The command, the process manager and the transformer task use the decorators
        self::assertGreaterThanOrEqual(1, $this->getProcessManager()->calls['execute'] ?? 0);
        self::assertGreaterThanOrEqual(1, $this->getProcessConfigurationRegistry()->calls['getProcessConfiguration'] ?? 0);
        self::assertGreaterThanOrEqual(1, $this->getTransformerRegistry()->calls['getTransformer'] ?? 0);
    }

    /**
     * Every service of the bundle receiving the process manager or a registry (commands, tasks, transformers, Monolog
     * processors) accepts the decorators: the types of the arguments are checked against the decorators.
     */
    public function testEveryServiceAcceptsTheDecorators(): void
    {
        $command = (new Application(self::bootKernel(['environment' => 'decorated'])))->find('lint:container');
        $tester = new CommandTester($command);

        self::assertSame(0, $tester->execute([]), $tester->getDisplay());
    }

    public function testTheResetGoesThroughTheDecorators(): void
    {
        self::bootKernel(['environment' => 'decorated']);
        $processManager = $this->getProcessManager();
        self::assertSame('Hello world', $processManager->execute('test.run'));

        // As between two messages of a worker
        $resetter = self::getContainer()->get('services_resetter');
        self::assertInstanceOf(ResetInterface::class, $resetter);
        $resetter->reset();

        self::assertSame(1, $processManager->calls['reset'] ?? 0);
        self::assertSame(1, $this->getProcessConfigurationRegistry()->calls['reset'] ?? 0);
        // The services of the bundle are still usable after their reset
        self::assertSame('Hello world', $processManager->execute('test.run'));
    }

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    private function getProcessManager(): DecoratingProcessManager
    {
        $service = self::getContainer()->get(DecoratingProcessManager::class);
        self::assertInstanceOf(DecoratingProcessManager::class, $service);

        return $service;
    }

    private function getProcessConfigurationRegistry(): DecoratingProcessConfigurationRegistry
    {
        $service = self::getContainer()->get(DecoratingProcessConfigurationRegistry::class);
        self::assertInstanceOf(DecoratingProcessConfigurationRegistry::class, $service);

        return $service;
    }

    private function getTransformerRegistry(): DecoratingTransformerRegistry
    {
        $service = self::getContainer()->get(DecoratingTransformerRegistry::class);
        self::assertInstanceOf(DecoratingTransformerRegistry::class, $service);

        return $service;
    }
}
