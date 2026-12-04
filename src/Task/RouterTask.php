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

namespace CleverAge\ProcessBundle\Task;

use CleverAge\ProcessBundle\Exception\InvalidProcessConfigurationException;
use CleverAge\ProcessBundle\Model\AbstractConfigurableTask;
use CleverAge\ProcessBundle\Model\ProcessState;
use CleverAge\ProcessBundle\Transformer\ConditionTrait;
use Psr\Log\LoggerInterface;
use Symfony\Component\ExpressionLanguage\ExpressionLanguage;
use Symfony\Component\ExpressionLanguage\ParsedExpression;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;

/**
 * Sends each input to the branches (the "branches" of the task configuration) whose conditions it matches: the first
 * one, or all of them, else the "default" branch. Without a default branch, an input matching no branch is sent to the
 * error outputs, with a warning.
 */
final class RouterTask extends AbstractConfigurableTask
{
    use ConditionTrait;

    public const string MODE_FIRST = 'first';

    public const string MODE_ALL = 'all';

    public function __construct(
        private readonly LoggerInterface $logger,
        PropertyAccessorInterface $accessor,
        private readonly ExpressionLanguage $language,
    ) {
        $this->accessor = $accessor;
    }

    /**
     * The branches of the conditions and the default branch must be branches of the task, and each branch of the task
     * must be reachable: checked before any input.
     */
    #[\Override]
    public function initialize(ProcessState $state): void
    {
        parent::initialize($state);
        $taskConfiguration = $state->getTaskConfiguration();
        $branches = array_map(strval(...), array_keys($taskConfiguration->getBranches()));
        $routed = array_map(strval(...), array_keys($this->getOption($state, 'conditions')));
        $default = $this->getOption($state, 'default');
        if ([] === $routed && null === $default) {
            throw new InvalidProcessConfigurationException(\sprintf('The router task "%s" has no conditions and no default branch.', $taskConfiguration->getCode()));
        }
        if (null !== $default) {
            if (\in_array($default, $routed, true)) {
                throw new InvalidProcessConfigurationException(\sprintf('The default branch "%s" of the router task "%s" cannot have conditions.', $default, $taskConfiguration->getCode()));
            }
            $routed[] = $default;
        }
        $unknown = array_diff($routed, $branches);
        if ([] !== $unknown) {
            throw new InvalidProcessConfigurationException(\sprintf('The router task "%s" routes to the branches "%s" that are not in its "branches" (%s).', $taskConfiguration->getCode(), implode('", "', $unknown), [] === $branches ? 'none' : '"'.implode('", "', $branches).'"'));
        }
        $unreachable = array_diff($branches, $routed);
        if ([] !== $unreachable) {
            throw new InvalidProcessConfigurationException(\sprintf('The branches "%s" of the router task "%s" have no condition and are not its default branch.', implode('", "', $unreachable), $taskConfiguration->getCode()));
        }
    }

    public function execute(ProcessState $state): void
    {
        $input = $state->getInput();
        $options = $this->getOptions($state);

        $branches = [];
        foreach ($options['conditions'] as $branch => $condition) {
            if ($this->matches($input, $condition)) {
                $branches[] = (string) $branch;
                if (self::MODE_FIRST === $options['mode']) {
                    break;
                }
            }
        }
        if ([] === $branches && null !== $options['default']) {
            $branches[] = $options['default'];
        }

        if ([] === $branches) {
            $this->logger->warning(\sprintf('No branch of the router task "%s" matches the input: sent to its error outputs.', $state->getTaskConfiguration()->getCode()));
            $state->setErrorOutput($input);
            $state->setSkipped(true);

            return;
        }

        $state->setOutput($input);
        $state->setOutputBranch(...$branches);
    }

    protected function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('conditions');
        $resolver->setAllowedTypes('conditions', 'array');
        $resolver->setNormalizer('conditions', function (Options $options, array $conditions): array {
            $normalized = [];
            foreach ($conditions as $branch => $condition) {
                $conditionResolver = new OptionsResolver();
                $this->configureConditionOptions($conditionResolver);
                $conditionResolver->setDefault('expression', null);
                $conditionResolver->setAllowedTypes('expression', ['null', 'string']);
                $conditionResolver->setNormalizer(
                    'expression',
                    fn (Options $options, ?string $expression): ?ParsedExpression => null === $expression
                        ? null
                        : $this->language->parse($expression, ['data'])
                );
                // A branch without condition (~) matches every input; a string or a boolean is not a condition
                if (null !== $condition && !\is_array($condition)) {
                    throw new InvalidOptionsException(\sprintf('The conditions of the branch "%s" must be a mapping of conditions (match, expression...) or null, %s given.', $branch, get_debug_type($condition)));
                }
                $normalized[$branch] = $conditionResolver->resolve($condition ?? []);
            }

            return $normalized;
        });
        $resolver->setDefault('mode', self::MODE_FIRST);
        $resolver->setAllowedValues('mode', [self::MODE_FIRST, self::MODE_ALL]);
        $resolver->setDefault('default', null);
        $resolver->setAllowedTypes('default', ['null', 'string', 'int']);
        $resolver->setNormalizer('default', static fn (Options $options, string|int|null $default): ?string => null === $default ? null : (string) $default);
    }

    /**
     * All the conditions of a branch must hold, its expression included.
     *
     * @param array<string, mixed> $condition
     */
    private function matches(mixed $input, array $condition): bool
    {
        if (!$this->checkCondition($input, $condition)) {
            return false;
        }
        if (!$condition['expression'] instanceof ParsedExpression) {
            return true;
        }

        // A PHP warning (e.g. an undefined array key) is an error, not a null value: the input would go to the default
        // branch when the warnings are not converted to exceptions (e.g. in production)
        set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
            throw new \ErrorException($message, 0, $severity, $file, $line);
        });
        try {
            return (bool) $this->language->evaluate($condition['expression'], ['data' => $input]);
        } finally {
            restore_error_handler();
        }
    }
}
