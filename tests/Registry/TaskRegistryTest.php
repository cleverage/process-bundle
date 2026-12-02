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

namespace CleverAge\ProcessBundle\Tests\Registry;

use CleverAge\ProcessBundle\Configuration\TaskConfiguration;
use CleverAge\ProcessBundle\Registry\TaskRegistry;
use CleverAge\ProcessBundle\Task\DummyTask;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;

#[CoversClass(TaskRegistry::class)]
#[UsesClass(TaskConfiguration::class)]
class TaskRegistryTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function provideServiceReferences(): iterable
    {
        yield 'with @' => ['@app.task'];
        yield 'without @' => ['app.task'];
    }

    #[DataProvider('provideServiceReferences')]
    public function testTaskIsFetchedFromTheLocator(string $serviceReference): void
    {
        $registry = new TaskRegistry($this->createLocator());

        self::assertInstanceOf(DummyTask::class, $this->getTask($registry, $serviceReference));
    }

    public function testLocatorCreatesANewInstanceForEachTask(): void
    {
        $registry = new TaskRegistry($this->createLocator());

        self::assertNotSame($this->getTask($registry, '@app.task'), $this->getTask($registry, '@app.task'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideUnknownServiceReferences(): iterable
    {
        yield 'with @' => ['@app.unknown'];
        yield 'without @' => ['app.unknown'];
    }

    /**
     * A task that is not in the locator (e.g. of a process configuration added at runtime) is not fetched from the
     * service container.
     */
    #[DataProvider('provideUnknownServiceReferences')]
    public function testUnknownServiceThrows(string $serviceReference): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage("Unable to resolve service reference for Task 'task'");

        $this->getTask(new TaskRegistry(new ServiceLocator([])), $serviceReference);
    }

    public function testServiceThatIsNotATaskThrows(): void
    {
        $registry = new TaskRegistry(new ServiceLocator(['app.task' => static fn (): \stdClass => new \stdClass()]));

        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage("Service defined in Task 'task' is not a TaskInterface");

        $this->getTask($registry, '@app.task');
    }

    /**
     * @return ServiceLocator<DummyTask>
     */
    private function createLocator(): ServiceLocator
    {
        return new ServiceLocator(['app.task' => static fn (): DummyTask => new DummyTask()]);
    }

    private function getTask(TaskRegistry $registry, string $serviceReference): object
    {
        return $registry->getTask(new TaskConfiguration('task', $serviceReference, []));
    }
}
