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

use CleverAge\ProcessBundle\Exception\MissingTransformerException;
use CleverAge\ProcessBundle\Registry\TransformerRegistry;
use CleverAge\ProcessBundle\Transformer\CastTransformer;
use CleverAge\ProcessBundle\Transformer\String\TrimTransformer;
use CleverAge\ProcessBundle\Transformer\TransformerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;

#[CoversClass(TransformerRegistry::class)]
#[UsesClass(MissingTransformerException::class)]
#[UsesClass(TrimTransformer::class)]
#[UsesClass(CastTransformer::class)]
#[UsesClass(\CleverAge\ProcessBundle\Configuration\DidYouMean::class)]
class TransformerRegistryTest extends TestCase
{
    private int $instantiations = 0;

    public function testTransformerIsInstantiatedOnlyWhenUsed(): void
    {
        $registry = $this->createRegistry();

        self::assertTrue($registry->hasTransformer('trim'));
        self::assertFalse($registry->hasTransformer('unknown'));
        self::assertSame(0, $this->instantiations);

        $transformer = $registry->getTransformer('trim');

        self::assertInstanceOf(TrimTransformer::class, $transformer);
        self::assertSame($transformer, $registry->getTransformer('trim'));
        self::assertSame(1, $this->instantiations);
    }

    public function testMissingTransformerThrows(): void
    {
        $this->expectException(MissingTransformerException::class);

        $this->createRegistry()->getTransformer('unknown');
    }

    /**
     * The code is the one of the locator: a transformer can be registered under several codes.
     */
    public function testTheCodeIsTheOneOfTheLocator(): void
    {
        $transformer = new TrimTransformer();
        $registry = new TransformerRegistry(new ServiceLocator([
            'trim' => static fn (): TrimTransformer => $transformer,
            'other' => static fn (): TrimTransformer => $transformer,
        ]));

        self::assertSame($transformer, $registry->getTransformer('other'));
        self::assertSame($transformer, $registry->getTransformer('trim'));
    }

    /**
     * A transformer added to the cache by a subclass, outside of the locator, is not given (as by hasTransformer()).
     */
    public function testOnlyTheTransformersOfTheLocatorAreGiven(): void
    {
        // @phpstan-ignore class.extendsFinalByPhpDoc (a subclass, deprecated since 5.4 but still possible, is the case tested)
        $registry = new class(new ServiceLocator([])) extends TransformerRegistry {
            public function addToCache(string $code, TransformerInterface $transformer): void
            {
                $this->transformers[$code] = $transformer;
            }
        };
        $registry->addToCache('trim', new TrimTransformer());

        self::assertFalse($registry->hasTransformer('trim'));
        $this->expectException(MissingTransformerException::class);

        $registry->getTransformer('trim');
    }

    public function testServiceMustBeATransformer(): void
    {
        $registry = new TransformerRegistry(new ServiceLocator(['trim' => static fn (): \stdClass => new \stdClass()]));

        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('The service of the transformer "trim" must implement');

        $registry->getTransformer('trim');
    }

    public function testGetTransformersReturnsEveryTransformer(): void
    {
        $registry = $this->createRegistry();
        // The order of the locator, whatever the transformers already fetched
        $registry->getTransformer('cast');

        self::assertSame(['trim', 'cast'], array_keys($registry->getTransformers()));
        self::assertSame(2, $this->instantiations);
    }

    public function testGetTransformerCodesDoesNotInstantiateTheTransformers(): void
    {
        $registry = $this->createRegistry();

        self::assertSame(['trim', 'cast'], $registry->getTransformerCodes());
        self::assertSame(0, $this->instantiations);
    }

    private function createRegistry(): TransformerRegistry
    {
        return new TransformerRegistry(new ServiceLocator([
            'trim' => function (): TrimTransformer {
                ++$this->instantiations;

                return new TrimTransformer();
            },
            'cast' => function (): CastTransformer {
                ++$this->instantiations;

                return new CastTransformer();
            },
        ]));
    }

    /**
     * @return list<string>
     */
    private function collectDeprecations(callable $callable): array
    {
        $deprecations = [];
        set_error_handler(static function (int $errno, string $errstr) use (&$deprecations): bool {
            $deprecations[] = $errstr;

            return true;
        }, \E_USER_DEPRECATED);
        try {
            $callable();
        } finally {
            restore_error_handler();
        }

        return $deprecations;
    }

    /**
     * The former name of a generic transformer whose code has a dash (dashes replaced by underscores before 5.7) still
     * works, with a deprecation.
     */
    public function testTheFormerNamesOfTheGenericTransformersAreDeprecated(): void
    {
        $transformer = new class implements TransformerInterface {
            public function transform(mixed $value, array $options = []): mixed
            {
                return $value;
            }
        };
        $registry = new TransformerRegistry(new ServiceLocator(['to-upper' => static fn (): TransformerInterface => $transformer]), ['to_upper' => 'to-upper']);

        self::assertTrue($registry->hasTransformer('to-upper'));
        self::assertTrue($registry->hasTransformer('to_upper'));
        self::assertSame([], $this->collectDeprecations(static fn () => self::assertSame($transformer, $registry->getTransformer('to-upper'))));
        self::assertSame(
            ['Since cleverage/process-bundle 5.7: Using the generic transformer "to-upper" by the name "to_upper", with underscores instead of dashes, is deprecated: use its code "to-upper". The dashes of the codes were replaced by underscores before 5.7, the former name will not be found in v6.0.'],
            $this->collectDeprecations(static fn () => self::assertSame($transformer, $registry->getTransformer('to_upper')))
        );
    }
}
