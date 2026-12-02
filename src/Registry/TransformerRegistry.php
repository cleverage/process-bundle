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

namespace CleverAge\ProcessBundle\Registry;

use CleverAge\ProcessBundle\Exception\MissingTransformerException;
use CleverAge\ProcessBundle\Exception\UnexpectedValueException;
use CleverAge\ProcessBundle\Transformer\TransformerInterface;
use Symfony\Contracts\Service\ServiceProviderInterface;

/**
 * Holds the transformers, indexed by code.
 *
 * The transformer services are fetched lazily from a service locator indexed by code (`code` attribute of the
 * `cleverage.transformer` tag, or `#[AsTransformer]`, see TransformerLocatorCompilerPass): a transformer is only
 * instantiated when it is used.
 *
 * @final since 5.4
 */
class TransformerRegistry implements TransformerRegistryInterface
{
    /**
     * Transformers already fetched from the locator.
     *
     * @var array<string, TransformerInterface>
     */
    protected array $transformers = [];

    /**
     * @param ServiceProviderInterface<TransformerInterface> $locator
     * @param array<string, string>                          $deprecatedCodes former name of the generic transformers
     *                                                                        whose code has a dash => code (internal)
     */
    public function __construct(
        protected ServiceProviderInterface $locator,
        private readonly array $deprecatedCodes = [],
    ) {
    }

    /**
     * Instantiates every transformer of the locator.
     *
     * @return array<string, TransformerInterface>
     */
    public function getTransformers(): array
    {
        $transformers = [];
        foreach ($this->getTransformerCodes() as $code) {
            $transformers[$code] = $this->getTransformer($code);
        }

        return $transformers;
    }

    public function getTransformerCodes(): array
    {
        return array_map(strval(...), array_keys($this->locator->getProvidedServices()));
    }

    public function getTransformer(string $code): TransformerInterface
    {
        if (!$this->locator->has($code) && isset($this->deprecatedCodes[$code])) {
            // @deprecated since 5.7, the former name will not be found in v6.0
            trigger_deprecation(
                'cleverage/process-bundle',
                '5.7',
                'Using the generic transformer "%s" by the name "%s", with underscores instead of dashes, is deprecated: use its code "%s". The dashes of the codes were replaced by underscores before 5.7, the former name will not be found in v6.0.',
                $this->deprecatedCodes[$code],
                $code,
                $this->deprecatedCodes[$code],
            );
            $code = $this->deprecatedCodes[$code];
        }
        if (!$this->locator->has($code)) {
            throw MissingTransformerException::create($code, $this->getTransformerCodes());
        }
        if (isset($this->transformers[$code])) {
            return $this->transformers[$code];
        }

        $transformer = $this->locator->get($code);
        if (!$transformer instanceof TransformerInterface) {
            throw new UnexpectedValueException(\sprintf('The service of the transformer "%s" must implement "%s".', $code, TransformerInterface::class));
        }

        return $this->transformers[$code] = $transformer;
    }

    public function hasTransformer(string $code): bool
    {
        return $this->locator->has($code) || isset($this->deprecatedCodes[$code]);
    }
}
