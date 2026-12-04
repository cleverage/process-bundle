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

namespace CleverAge\ProcessBundle\Transformer;

use CleverAge\ProcessBundle\Context\ContextualOptionResolver;
use CleverAge\ProcessBundle\Exception\InvalidArgumentException;
use CleverAge\ProcessBundle\Exception\LogicException;
use CleverAge\ProcessBundle\Registry\TransformerRegistryInterface;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A generic class that can be used to create configuration-driven transformer instances.
 */
final class GenericTransformer implements ConfigurableTransformerInterface
{
    use TransformerTrait;

    protected ?string $transformerCode = null;

    /**
     * @var array<string, mixed>|null
     */
    protected ?array $preconfiguredTransformerOptions = null;

    /**
     * @var array<string, mixed>|null
     */
    protected ?array $contextualOptions = null;

    public function __construct(
        protected ContextualOptionResolver $contextualOptionResolver,
        TransformerRegistryInterface $transformerRegistry,
    ) {
        $this->transformerRegistry = $transformerRegistry;
    }

    /**
     * Register the generic options, and load the transformer list.
     *
     * @param array<string, mixed> $options
     */
    public function initialize(string $code, array $options = []): void
    {
        $this->transformerCode = $code;
        $resolver = new OptionsResolver();
        $this->configureInitialOptions($resolver);

        $initialOptions = $resolver->resolve($options);
        $this->contextualOptions = $initialOptions['contextual_options'];
        $this->preconfiguredTransformerOptions = $initialOptions['transformers'];
    }

    /**
     * Called on instance creation.
     */
    public function configureInitialOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefault('contextual_options', []);
        $resolver->setAllowedTypes('contextual_options', 'array');
        $resolver->setNormalizer('contextual_options', function (Options $options, $value): array {
            $configuration = [];
            foreach ($value as $optionCode => $optionConfig) {
                $resolver = new OptionsResolver();
                $this->configureContextualOptions($resolver);
                $configuration[$optionCode] = $resolver->resolve($optionConfig ?? []);
            }

            return $configuration;
        });

        $resolver->setDefault('transformers', []);
    }

    /**
     * Called on process startup, prepare the real transformers.
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        foreach ($this->contextualOptions ?? [] as $option => $optionConfig) {
            $resolver->setDefined($option);
            if (null !== $optionConfig['default'] || $optionConfig['default_is_null']) {
                $resolver->setDefault($option, $optionConfig['default']);
            }

            if ($optionConfig['required']) {
                $resolver->setRequired($option);
            }
        }

        // Get the transformer list + apply transformer option resolution by context
        $this->configureTransformersOptions($resolver);
        $resolver->setNormalizer('transformers', function (Options $options, $transformerOptions): array {
            if ([] !== $transformerOptions) {
                throw new InvalidArgumentException('Transformers option should not be used at this point');
            }

            $transformerOptions = $this->normalizeTransformerOptions($options, $this->preconfiguredTransformerOptions ?? []);

            return $this->normalizeTransformers($options, $transformerOptions);
        });
    }

    /**
     * @param array<string, mixed> $options
     */
    public function transform(mixed $value, array $options = []): mixed
    {
        return $this->applyTransformers($options['transformers'], $value);
    }

    /**
     * The code of the generic transformer (not part of TransformerInterface, the registry uses the code of the tag).
     */
    public function getCode(): string
    {
        if (null === $this->transformerCode) {
            throw new LogicException('The generic transformer is not initialized');
        }

        return $this->transformerCode;
    }

    /**
     * Get the real transformer from contextual options + generic definitions.
     *
     * @param Options<array<string, mixed>> $options
     * @param array<string, mixed>          $transformerOptions
     *
     * @return array<string, mixed>
     */
    public function normalizeTransformerOptions(Options $options, array $transformerOptions): array
    {
        $contextualizedOptionValues = [];
        foreach ($this->contextualOptions ?? [] as $contextualOption => $contextualOptionConfig) {
            // An optional contextual option without default value is replaced by null when not provided
            $contextualizedOptionValues[$contextualOption] = $options->offsetExists($contextualOption)
                ? $options[$contextualOption]
                : null;
        }

        return $this->contextualOptionResolver->contextualizeOptions($transformerOptions, $contextualizedOptionValues);
    }

    /**
     * Available options for contextual_options.
     */
    public function configureContextualOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefault('required', true);
        $resolver->setAllowedTypes('required', 'bool');

        $resolver->setDefault('default', null);

        $resolver->setDefault('default_is_null', false);
        $resolver->setAllowedTypes('default_is_null', 'bool');
    }
}
