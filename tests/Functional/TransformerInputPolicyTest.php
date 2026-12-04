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

use CleverAge\ProcessBundle\Exception\UnexpectedValueException;
use CleverAge\ProcessBundle\Registry\TransformerRegistry;
use CleverAge\ProcessBundle\Tests\App\TestKernel;
use CleverAge\ProcessBundle\Tests\Fixtures\InputPolicyEnum;
use CleverAge\ProcessBundle\Transformer\ConfigurableTransformerInterface;
use CleverAge\ProcessBundle\Transformer\TransformerInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The common policy of the transformers for the inputs they do not expect (#405), over every transformer of the
 * registry: a transformer added without a row here fails testEveryTransformerHasAPolicy().
 */
#[CoversNothing]
class TransformerInputPolicyTest extends KernelTestCase
{
    /**
     * String transformers: null gives null, a scalar or a \Stringable is cast to a string, an array or another object
     * throws an UnexpectedValueException. Options, then a numeric string input (also given as an int).
     *
     * @var array<string, array{array<string, mixed>, string}>
     */
    private const array STRING_TRANSFORMERS = [
        'convert_value' => [['map' => ['12' => 'twelve'], 'auto_cast' => true], '12'],
        'date_parser' => [['format' => '!Y'], '2024'],
        'explode' => [['delimiter' => '1'], '213'],
        'hash' => [['algo' => 'md5'], '12'],
        'multi_replace' => [['replace_mapping' => ['1' => 'one']], '12'],
        'preg_filter' => [['pattern' => '/1/', 'replacement' => 'one'], '12'],
        'preg_match' => [['pattern' => '/(\d)/'], '12'],
        'slugify' => [[], '12'],
        'trim' => [['charlist' => '1'], '12'],
    ];

    /**
     * Array transformers: anything but an array, null included, throws an UnexpectedValueException.
     *
     * @var array<string, array{array<string, mixed>, array<mixed>}>
     */
    private const array ARRAY_TRANSFORMERS = [
        'array_element' => [['index' => 0], ['a']],
        'array_last' => [[], ['a']],
        'array_unset' => [['key' => 'a'], ['a' => 1]],
        'implode' => [[], ['a', 'b']],
        'instantiate' => [['class' => \ArrayObject::class], []],
        'unset' => [['property' => 'a'], ['a' => 1]],
    ];

    /**
     * Transformers with their own contract, out of the policy: any input (callback, cast, default, mapping, rules...),
     * an array of arguments (sprintf, evaluator), an iterable (array_filter, array_first, array_map), a date
     * (date_format), a DOM node (xpath_evaluator), an array or an object (property_accessor, serializer).
     */
    private const array OWN_CONTRACT = [
        'array_filter', 'array_first', 'array_map', 'cached', 'callback', 'cast', 'constant', 'date_format', 'default',
        'denormalize', 'dump', 'evaluator', 'expression_language_map', 'mapping', 'normalize', 'property_accessor',
        'recursive_property_setter', 'rules', 'sprintf', 'type_setter', 'wrapper', 'xpath_evaluator',
    ];

    public function testEveryTransformerHasAPolicy(): void
    {
        $codes = $this->getRegistry()->getTransformerCodes();
        $listed = [...array_keys(self::STRING_TRANSFORMERS), ...array_keys(self::ARRAY_TRANSFORMERS), ...self::OWN_CONTRACT];
        sort($codes);
        sort($listed);

        self::assertSame($codes, $listed);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideStringTransformers(): iterable
    {
        foreach (array_keys(self::STRING_TRANSFORMERS) as $code) {
            yield $code => [$code];
        }
    }

    #[DataProvider('provideStringTransformers')]
    public function testStringTransformerGivesNullForNull(string $code): void
    {
        self::assertNull($this->transform($code, self::STRING_TRANSFORMERS[$code][0], null));
    }

    #[DataProvider('provideStringTransformers')]
    public function testStringTransformerCastsScalarsAndStringables(string $code): void
    {
        [$options, $string] = self::STRING_TRANSFORMERS[$code];
        $expected = $this->transform($code, $options, $string);
        $stringable = new readonly class($string) implements \Stringable {
            public function __construct(private string $value)
            {
            }

            public function __toString(): string
            {
                return $this->value;
            }
        };

        self::assertNotNull($expected);
        self::assertEquals($expected, $this->transform($code, $options, (int) $string));
        self::assertEquals($expected, $this->transform($code, $options, (float) $string));
        self::assertEquals($expected, $this->transform($code, $options, $stringable));
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function provideStringTransformersAndInvalidValues(): iterable
    {
        foreach (array_keys(self::STRING_TRANSFORMERS) as $code) {
            yield "{$code}, array" => [$code, ['a']];
            yield "{$code}, empty array" => [$code, []];
            yield "{$code}, object" => [$code, new \stdClass()];
            yield "{$code}, enum" => [$code, InputPolicyEnum::A];
        }
    }

    /**
     * No raw TypeError or Error, no "Array to string conversion" warning ("Array" when the PHP errors are not thrown).
     */
    #[DataProvider('provideStringTransformersAndInvalidValues')]
    public function testStringTransformerRejectsArraysAndObjects(string $code, mixed $value): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage(\sprintf('The %s transformer expects a string, %s given.', $code, get_debug_type($value)));

        $this->transform($code, self::STRING_TRANSFORMERS[$code][0], $value);
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function provideArrayTransformersAndInvalidValues(): iterable
    {
        foreach (array_keys(self::ARRAY_TRANSFORMERS) as $code) {
            yield "{$code}, null" => [$code, null];
            yield "{$code}, string" => [$code, 'a'];
            yield "{$code}, int" => [$code, 1];
            yield "{$code}, object" => [$code, new \ArrayObject(['a' => 1])];
        }
    }

    #[DataProvider('provideArrayTransformersAndInvalidValues')]
    public function testArrayTransformerRejectsAnythingButAnArray(string $code, mixed $value): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage(\sprintf('The %s transformer expects an array, %s given.', $code, get_debug_type($value)));

        $this->transform($code, self::ARRAY_TRANSFORMERS[$code][0], $value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideArrayTransformers(): iterable
    {
        foreach (array_keys(self::ARRAY_TRANSFORMERS) as $code) {
            yield $code => [$code];
        }
    }

    #[DataProvider('provideArrayTransformers')]
    public function testArrayTransformerAcceptsAnArray(string $code): void
    {
        [$options, $value] = self::ARRAY_TRANSFORMERS[$code];

        self::assertNotNull($this->transform($code, $options, $value));
    }

    /**
     * @param array<string, mixed> $options
     */
    private function transform(string $code, array $options, mixed $value): mixed
    {
        $transformer = $this->getRegistry()->getTransformer($code);
        if ($transformer instanceof ConfigurableTransformerInterface) {
            $resolver = new OptionsResolver();
            $transformer->configureOptions($resolver);
            $options = $resolver->resolve($options);
        }
        self::assertInstanceOf(TransformerInterface::class, $transformer);

        return $transformer->transform($value, $options);
    }

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    private function getRegistry(): TransformerRegistry
    {
        $registry = self::getContainer()->get('test.transformer_registry');
        self::assertInstanceOf(TransformerRegistry::class, $registry);

        return $registry;
    }
}
