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

namespace CleverAge\ProcessBundle\Tests\Transformer\String;

use CleverAge\ProcessBundle\Exception\UnexpectedValueException;
use CleverAge\ProcessBundle\Tests\Fixtures\InputPolicyEnum;
use CleverAge\ProcessBundle\Transformer\String\ImplodeTransformer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\OptionsResolver\OptionsResolver;

#[\PHPUnit\Framework\Attributes\CoversClass(ImplodeTransformer::class)]
#[\PHPUnit\Framework\Attributes\CoversMethod(ImplodeTransformer::class, 'transform')]
#[\PHPUnit\Framework\Attributes\CoversMethod(ImplodeTransformer::class, 'configureOptions')]
#[\PHPUnit\Framework\Attributes\UsesClass(\CleverAge\ProcessBundle\Transformer\InputPolicy::class)]
class ImplodeTransformerTest extends TestCase
{
    public function testTransform(): void
    {
        $transformer = new ImplodeTransformer();

        $result = $transformer->transform(['1', '2', '3'], ['separator' => ',']);

        $this->assertEquals('1,2,3', $result);
    }

    public function testTransformWithInvalidValue(): void
    {
        $this->expectException(\UnexpectedValueException::class);

        $transformer = new ImplodeTransformer();

        $transformer->transform('invalid_value', ['separator' => ',']);
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function provideInvalidItems(): iterable
    {
        yield 'array item' => [['a'], 'array'];
        yield 'object item' => [new \stdClass(), 'stdClass'];
        yield 'enum item' => [InputPolicyEnum::A, InputPolicyEnum::class];
    }

    /**
     * An array item was imploded as "Array" with a warning, an object without __toString() threw an Error (#405).
     */
    #[DataProvider('provideInvalidItems')]
    public function testInvalidItemIsRejected(mixed $item, string $type): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage("The implode transformer expects an array of strings, {$type} item given.");

        (new ImplodeTransformer())->transform(['a', $item], ['separator' => ',']);
    }

    public function testTransformWithDefaultSeparator(): void
    {
        $transformer = new ImplodeTransformer();

        $result = $transformer->transform(['1', '2', '3'], ['separator' => '|']);

        $this->assertEquals('1|2|3', $result);
    }

    public function testConfigureOptions(): void
    {
        $transformer = new ImplodeTransformer();
        $resolver = new OptionsResolver();

        $transformer->configureOptions($resolver);

        $this->assertFalse($resolver->isRequired('separator'));

        $resolvedOptions = $resolver->resolve();
        $this->assertEquals(['separator'], array_keys($resolvedOptions));
    }
}
