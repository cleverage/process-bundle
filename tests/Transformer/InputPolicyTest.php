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

namespace CleverAge\ProcessBundle\Tests\Transformer;

use CleverAge\ProcessBundle\Exception\UnexpectedValueException;
use CleverAge\ProcessBundle\Transformer\InputPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(InputPolicy::class)]
class InputPolicyTest extends TestCase
{
    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function provideStrings(): iterable
    {
        yield 'string' => ['a', 'a'];
        yield 'empty string' => ['', ''];
        yield 'int' => [12, '12'];
        yield 'float' => [1.5, '1.5'];
        yield 'true' => [true, '1'];
        yield 'false' => [false, ''];
        yield 'stringable' => [new class implements \Stringable {
            public function __toString(): string
            {
                return 'b';
            }
        }, 'b'];
    }

    #[DataProvider('provideStrings')]
    public function testToString(mixed $value, string $expected): void
    {
        self::assertSame($expected, InputPolicy::toString($value, 'code'));
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function provideInvalidStrings(): iterable
    {
        yield 'null' => [null, 'null'];
        yield 'array' => [['a'], 'array'];
        yield 'object' => [new \stdClass(), 'stdClass'];
    }

    #[DataProvider('provideInvalidStrings')]
    public function testToStringRejects(mixed $value, string $type): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage("The code transformer expects a string, {$type} given.");

        InputPolicy::toString($value, 'code');
    }

    public function testToArray(): void
    {
        self::assertSame(['a' => 1], InputPolicy::toArray(['a' => 1], 'code'));
    }

    public function testToArrayRejects(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('The code transformer expects an array, null given.');

        InputPolicy::toArray(null, 'code');
    }
}
