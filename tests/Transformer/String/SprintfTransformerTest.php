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
use CleverAge\ProcessBundle\Transformer\String\SprintfTransformer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\OptionsResolver;

#[\PHPUnit\Framework\Attributes\CoversClass(SprintfTransformer::class)]
#[\PHPUnit\Framework\Attributes\CoversMethod(SprintfTransformer::class, 'transform')]
#[\PHPUnit\Framework\Attributes\CoversMethod(SprintfTransformer::class, 'configureOptions')]
class SprintfTransformerTest extends TestCase
{
    public function testTransform(): void
    {
        $sprintfTransformer = new SprintfTransformer();
        $result = $sprintfTransformer->transform(['bar'], ['format' => 'foo %s']);
        $this->assertEquals('foo bar', $result);

        $result = $sprintfTransformer->transform('bar', ['format' => 'foo %s']);
        $this->assertEquals('foo bar', $result);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideValidFormats(): iterable
    {
        yield 'default' => ['%s'];
        yield 'several' => ['%s-%d-%.2f %%'];
        yield 'positional' => ['%3$s %1$s'];
        yield 'no specification' => ['text'];
        // Width and precision given as an argument (PHP 8): they were rejected, tested with string arguments
        yield 'width argument' => ['%*d'];
        yield 'precision argument' => ['%.*f'];
        yield 'positional width argument' => ['%1$*2$d'];
    }

    #[DataProvider('provideValidFormats')]
    public function testValidFormats(string $format): void
    {
        $resolver = new OptionsResolver();
        (new SprintfTransformer())->configureOptions($resolver);

        $this->assertSame($format, $resolver->resolve(['format' => $format])['format']);
    }

    /**
     * An invalid format was only detected with the first value.
     */
    public function testAnInvalidFormatIsRejected(): void
    {
        $resolver = new OptionsResolver();
        (new SprintfTransformer())->configureOptions($resolver);

        $this->expectException(InvalidOptionsException::class);
        $this->expectExceptionMessage('Invalid "format" option "50%": Missing format specifier at end of string');
        $resolver->resolve(['format' => '50%']);
    }

    /**
     * The transformation of a format with a width given as an argument.
     */
    public function testWidthArgument(): void
    {
        $resolver = new OptionsResolver();
        $transformer = new SprintfTransformer();
        $transformer->configureOptions($resolver);

        $this->assertSame('   42', $transformer->transform([5, 42], $resolver->resolve(['format' => '%*d'])));
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function provideInvalidArguments(): iterable
    {
        yield 'array argument' => [[['a']], 'array'];
        yield 'object argument' => [[new \stdClass()], 'stdClass'];
        yield 'object' => [new \stdClass(), 'stdClass'];
        yield 'enum' => [InputPolicyEnum::A, InputPolicyEnum::class];
    }

    /**
     * An array was formatted as "Array" with a warning, an object without __toString() threw an Error (#405).
     */
    #[DataProvider('provideInvalidArguments')]
    public function testInvalidArgumentIsRejected(mixed $value, string $type): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage("The sprintf transformer expects strings, {$type} given.");

        (new SprintfTransformer())->transform($value, ['format' => '%s']);
    }
}
