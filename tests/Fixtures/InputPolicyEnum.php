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

namespace CleverAge\ProcessBundle\Tests\Fixtures;

/**
 * A \BackedEnum is not a \Stringable: rejected by the string transformers (#405).
 */
enum InputPolicyEnum: string
{
    case A = 'a';
}
