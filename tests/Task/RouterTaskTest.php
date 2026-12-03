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

namespace CleverAge\ProcessBundle\Tests\Task;

use CleverAge\ProcessBundle\Configuration\ProcessConfiguration;
use CleverAge\ProcessBundle\Configuration\TaskConfiguration;
use CleverAge\ProcessBundle\Context\ContextualOptionResolver;
use CleverAge\ProcessBundle\Exception\InvalidProcessConfigurationException;
use CleverAge\ProcessBundle\Model\AbstractConfigurableTask;
use CleverAge\ProcessBundle\Model\ProcessHistory;
use CleverAge\ProcessBundle\Model\ProcessState;
use CleverAge\ProcessBundle\Task\RouterTask;
use CleverAge\ProcessBundle\Transformer\ConditionTrait;
use CleverAge\ProcessBundle\Transformer\Regex;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\ExpressionLanguage\ExpressionLanguage;
use Symfony\Component\ExpressionLanguage\SyntaxError;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Exception\MissingOptionsException;
use Symfony\Component\OptionsResolver\Exception\UndefinedOptionsException;
use Symfony\Component\PropertyAccess\PropertyAccess;

#[CoversClass(RouterTask::class)]
#[UsesTrait(ConditionTrait::class)]
#[UsesClass(AbstractConfigurableTask::class)]
#[UsesClass(ProcessConfiguration::class)]
#[UsesClass(TaskConfiguration::class)]
#[UsesClass(ContextualOptionResolver::class)]
#[UsesClass(ProcessHistory::class)]
#[UsesClass(ProcessState::class)]
#[UsesClass(Regex::class)]
class RouterTaskTest extends TestCase
{
    private const array BRANCHES = ['product' => ['write_product'], 'category' => ['write_category'], 'big' => ['notify'], 'other' => ['report']];

    /**
     * @var list<string>
     */
    private array $warnings = [];

    /**
     * @return iterable<string, array{array<string, mixed>, list<string>}>
     */
    public static function provideRoutes(): iterable
    {
        $options = [
            'conditions' => [
                'product' => ['match' => ['[type]' => 'product']],
                'category' => ['match' => ['[type]' => 'category']],
                'big' => ['expression' => 'data["total"] > 1000'],
            ],
            'default' => 'other',
        ];
        yield 'first matching branch' => [$options + ['input' => ['type' => 'product', 'total' => 10]], ['product']];
        yield 'first: only the first of several matching branches' => [$options + ['input' => ['type' => 'product', 'total' => 2000]], ['product']];
        yield 'expression' => [$options + ['input' => ['type' => 'promo', 'total' => 2000]], ['big']];
        yield 'all: every matching branch' => [['mode' => 'all'] + $options + ['input' => ['type' => 'product', 'total' => 2000]], ['product', 'big']];
        yield 'no branch matches: default branch' => [$options + ['input' => ['type' => 'promo', 'total' => 10]], ['other']];
        yield 'all, no branch matches: default branch' => [['mode' => 'all'] + $options + ['input' => ['type' => 'promo', 'total' => 10]], ['other']];
    }

    /**
     * #105 - The input goes unchanged to the output, with the branches it matches: the first one (mode "first"), all of
     * them (mode "all"), else the default branch.
     *
     * @param array<string, mixed> $options
     * @param list<string>         $expectedBranches
     */
    #[DataProvider('provideRoutes')]
    public function testRoutes(array $options, array $expectedBranches): void
    {
        $input = $options['input'];
        unset($options['input']);

        $state = $this->execute($options, $input);

        self::assertFalse($state->isSkipped());
        self::assertSame($input, $state->getOutput());
        self::assertSame($expectedBranches, $state->getOutputBranches());
        self::assertFalse($state->hasErrorOutput());
        self::assertSame([], $this->warnings);
    }

    /**
     * #105 - Without a default branch, an input matching no branch goes to the error outputs with a warning, never
     * silently lost.
     */
    public function testNoBranchMatchesWithoutDefault(): void
    {
        $input = ['type' => 'promo'];

        $state = $this->execute(['conditions' => ['product' => ['match' => ['[type]' => 'product']]]], $input, ['product' => ['write_product']]);

        self::assertTrue($state->isSkipped());
        self::assertSame([], $state->getOutputBranches());
        self::assertSame($input, $state->getErrorOutput());
        self::assertSame(['No branch of the router task "route" matches the input: sent to its error outputs.'], $this->warnings);
    }

    /**
     * A branch without condition matches every input; numeric branch names (e.g. HTTP status codes) are selected by
     * their name.
     */
    public function testBranchWithoutConditionAndNumericNames(): void
    {
        $branches = [200 => ['ok'], 404 => ['not_found'], 'log' => ['log']];
        $options = ['mode' => 'all', 'conditions' => [200 => ['match' => ['[status]' => 200]], 404 => ['match' => ['[status]' => 404]], 'log' => null]];

        self::assertSame(['404', 'log'], $this->execute($options, ['status' => 404], $branches)->getOutputBranches());
        self::assertSame(['log'], $this->execute($options, ['status' => 500], $branches)->getOutputBranches());
        self::assertSame(['200'], $this->execute(['conditions' => [404 => ['match' => ['[status]' => 404]]], 'default' => 200], ['status' => 500], [200 => ['ok'], 404 => ['not_found']])->getOutputBranches());
    }

    /**
     * #105 - An error while evaluating a condition is thrown (the error strategy of the task applies): the input never
     * goes to the default branch.
     */
    public function testAnEvaluationErrorIsThrown(): void
    {
        $this->expectException(\RuntimeException::class);

        $this->execute(['conditions' => ['big' => ['expression' => 'data.total() > 1000']], 'default' => 'other'], ['total' => 10], ['big' => ['notify'], 'other' => ['report']]);
    }

    /**
     * #105 - A missing key in an expression is an error, whatever the PHP error handler: the input went to the default
     * branch when the warnings were not converted to exceptions (production).
     */
    public function testAMissingKeyInAnExpressionIsAnError(): void
    {
        set_error_handler(static fn (): bool => true);
        try {
            $this->execute(['conditions' => ['big' => ['expression' => 'data["total"] > 1000']], 'default' => 'other'], ['type' => 'promo'], ['big' => ['notify'], 'other' => ['report']]);
            self::fail('The missing key went unnoticed');
        } catch (\ErrorException $e) {
            self::assertStringContainsString('total', $e->getMessage());
        } finally {
            restore_error_handler();
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>, array<int|string, list<string>>, string}>
     */
    public static function provideInvalidRoutes(): iterable
    {
        yield 'condition of an unknown branch' => [
            ['conditions' => ['product' => [], 'promo' => []]],
            ['product' => ['write_product']],
            'The router task "route" routes to the branches "promo" that are not in its "branches" ("product").',
        ];
        yield 'unknown default branch' => [
            ['conditions' => ['product' => []], 'default' => 'other'],
            ['product' => ['write_product']],
            'The router task "route" routes to the branches "other" that are not in its "branches" ("product").',
        ];
        yield 'task without branches' => [
            ['conditions' => ['product' => []]],
            [],
            'The router task "route" routes to the branches "product" that are not in its "branches" (none).',
        ];
        yield 'default branch with conditions' => [
            ['conditions' => ['product' => [], 'other' => []], 'default' => 'other'],
            ['product' => ['write_product'], 'other' => ['report']],
            'The default branch "other" of the router task "route" cannot have conditions.',
        ];
        yield 'no conditions and no default branch' => [
            ['conditions' => []],
            [],
            'The router task "route" has no conditions and no default branch.',
        ];
        yield 'unreachable branch' => [
            ['conditions' => ['product' => []]],
            ['product' => ['write_product'], 'category' => ['write_category']],
            'The branches "category" of the router task "route" have no condition and are not its default branch.',
        ];
    }

    /**
     * #105 - The conditions and the default branch must match the "branches" of the task, checked before any input.
     *
     * @param array<string, mixed>            $options
     * @param array<int|string, list<string>> $branches
     */
    #[DataProvider('provideInvalidRoutes')]
    public function testInvalidRoutesAreRejectedAtInitialization(array $options, array $branches, string $message): void
    {
        $this->expectException(InvalidProcessConfigurationException::class);
        $this->expectExceptionMessage($message);

        $this->initialize($options, $branches);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, class-string<\Throwable>}>
     */
    public static function provideInvalidOptions(): iterable
    {
        yield 'missing conditions' => [[], MissingOptionsException::class];
        yield 'unknown mode' => [['conditions' => ['product' => []], 'mode' => 'any'], InvalidOptionsException::class];
        yield 'unknown condition' => [['conditions' => ['product' => ['equals' => []]]], UndefinedOptionsException::class];
        yield 'string condition' => [['conditions' => ['product' => 'data["type"] == "product"']], InvalidOptionsException::class];
        yield 'boolean condition' => [['conditions' => ['product' => false]], InvalidOptionsException::class];
        yield 'invalid expression' => [['conditions' => ['product' => ['expression' => 'data[']]], SyntaxError::class];
        yield 'unknown expression variable' => [['conditions' => ['product' => ['expression' => 'item["type"]']]], SyntaxError::class];
    }

    /**
     * @param array<string, mixed>     $options
     * @param class-string<\Throwable> $exception
     */
    #[DataProvider('provideInvalidOptions')]
    public function testInvalidOptionsAreRejected(array $options, string $exception): void
    {
        $this->expectException($exception);

        $this->initialize($options, ['product' => ['write_product']]);
    }

    /**
     * @param array<string, mixed>            $options
     * @param array<int|string, list<string>> $branches
     */
    private function execute(array $options, mixed $input, array $branches = self::BRANCHES): ProcessState
    {
        [$task, $state] = $this->initialize($options, $branches);
        $state->setInput($input);
        $state->reset(false);
        $task->execute($state);

        return $state;
    }

    /**
     * @param array<string, mixed>            $options
     * @param array<int|string, list<string>> $branches
     *
     * @return array{RouterTask, ProcessState}
     */
    private function initialize(array $options, array $branches): array
    {
        $processConfiguration = new ProcessConfiguration('test', []);
        $state = new ProcessState($processConfiguration, new ProcessHistory($processConfiguration));
        $state->setContextualOptionResolver(new ContextualOptionResolver());
        $state->setContext([]);
        $state->setTaskConfiguration(new TaskConfiguration('route', RouterTask::class, $options, branches: $branches));
        $state->reset(false);

        $logger = new class(fn (string $message) => $this->warnings[] = $message) extends AbstractLogger {
            public function __construct(private readonly \Closure $record)
            {
            }

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                ($this->record)((string) $message);
            }
        };
        $task = new RouterTask($logger, PropertyAccess::createPropertyAccessor(), new ExpressionLanguage());
        $task->initialize($state);

        return [$task, $state];
    }
}
