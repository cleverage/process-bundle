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

namespace CleverAge\ProcessBundle\Task\File\Csv;

use CleverAge\ProcessBundle\Exception\UnexpectedValueException;
use CleverAge\ProcessBundle\Filesystem\CsvFile;
use CleverAge\ProcessBundle\Model\BlockingTaskInterface;
use CleverAge\ProcessBundle\Model\ProcessState;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Reads the file path from configuration and iterates over it
 * Ignores any input.
 *
 * @property CsvFile $csv
 *
 * @final since 5.4
 */
class CsvWriterTask extends AbstractCsvTask implements BlockingTaskInterface
{
    /**
     * First characters of a value interpreted as a formula by a spreadsheet application (as the CsvEncoder of the
     * Symfony Serializer).
     */
    private const array FORMULAS_START_CHARACTERS = ['=', '-', '+', '@', "\t", "\r", "\n"];

    public function execute(ProcessState $state): void
    {
        if (!$this->csv instanceof CsvFile) {
            $this->initFile($state);
            if ($this->getOption($state, 'write_headers') && 0 === filesize($this->csv->getFilePath())) {
                if ($this->getOption($state, 'escape_formulas')) {
                    // The headers of the file stay the keys of the inputs
                    $this->csv->writeRaw(array_map($this->escapeFormula(...), $this->csv->getHeaders()));
                } else {
                    $this->csv->writeHeaders();
                }
            }
        }
        $this->csv->writeLine($this->getInput($state));
    }

    public function proceed(ProcessState $state): void
    {
        $state->setOutput($this->csv->getFilePath());
    }

    #[\Override]
    protected function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);
        $resolver->setDefaults([
            'mode' => 'wb',
            'split_character' => '|',
            'write_headers' => true,
            'escape_formulas' => false,
        ]);
        $resolver->setAllowedTypes('split_character', ['string']);
        $resolver->setAllowedTypes('escape_formulas', ['bool']);
        // Any value used to be evaluated as a boolean: cast it instead of rejecting it
        $resolver->setNormalizer('write_headers', static fn (Options $options, mixed $value): bool => (bool) $value);

        $resolver->setNormalizer(
            'file_path',
            static fn (Options $options, $value): string => strtr(
                $value,
                [
                    '{date}' => date('Ymd'),
                    '{date_time}' => date('Ymd_His'),
                    '{timestamp}' => time(),
                    '{unique_token}' => uniqid('', true),
                ]
            )
        );
    }

    /**
     * @return array<mixed>
     */
    protected function getInput(ProcessState $state): array
    {
        $input = $state->getInput();
        if (!\is_array($input)) {
            throw new UnexpectedValueException('Input value is not an array');
        }
        $splitCharacter = $this->getOption($state, 'split_character');

        $escapeFormulas = $this->getOption($state, 'escape_formulas');
        foreach ($input as &$item) {
            if (\is_array($item)) {
                $item = implode($splitCharacter, $item);
            }
            if ($escapeFormulas) {
                $item = $this->escapeFormula($item);
            }
        }

        return $input;
    }

    /**
     * A value starting with a character of a formula, prefixed with a single quote: written as text by a spreadsheet
     * application (CSV injection).
     */
    private function escapeFormula(mixed $value): mixed
    {
        if (!\is_string($value) && !\is_int($value) && !\is_float($value) && !$value instanceof \Stringable) {
            return $value;
        }
        $value = (string) $value;

        return \in_array(substr($value, 0, 1), self::FORMULAS_START_CHARACTERS, true) ? "'".$value : $value;
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return list<string>|null
     */
    protected function getHeaders(ProcessState $state, array $options): ?array
    {
        $headers = $options['headers'];
        if (null === $headers) {
            $input = $state->getInput();
            if (!\is_array($input)) {
                throw new UnexpectedValueException('Input value is not an array');
            }

            // Keys of a list are integers: the CSV output is the same with their string value
            return array_map(strval(...), array_keys($input));
        }

        return $headers;
    }
}
